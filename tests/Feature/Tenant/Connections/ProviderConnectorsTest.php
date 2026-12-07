<?php

namespace Tests\Feature\Tenant\Connections;

use App\Enums\Connections\AuthenticationType;
use App\Enums\Connections\ConnectionHealth;
use App\Enums\Connections\ConnectionStatus;
use App\Enums\Connections\ConnectionType;
use App\Enums\Connections\CredentialStatus;
use App\Enums\Connections\Environment;
use App\Enums\Knowledge\DocumentStatus;
use App\Enums\Knowledge\KnowledgeBaseStatus;
use App\Enums\Knowledge\KnowledgeVisibility;
use App\Jobs\Knowledge\ProcessKnowledgeDocumentJob;
use App\Models\Connections\Connection;
use App\Models\Connections\ConnectionAction;
use App\Models\Connections\ConnectionIntegration;
use App\Models\Connections\ConnectionResource;
use App\Models\Connections\DataSource;
use App\Models\Knowledge\KnowledgeBase;
use App\Models\Knowledge\KnowledgeDocument;
use App\Models\User;
use App\Services\Connections\ConnectionActionExecutionService;
use App\Services\Connections\ConnectionHealthService;
use App\Services\Connections\ConnectionKnowledgeIngestionService;
use App\Services\Connections\CredentialVault;
use App\Services\Connections\CustomApiSafetyService;
use App\Services\Connections\ResourceDiscoveryService;
use App\Services\Connections\SyncService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Tests\Concerns\InteractsWithTenancy;
use Tests\TestCase;

/**
 * Google Drive, Notion, GitHub, HubSpot and Slack against faked APIs: test,
 * discover, sync (into a knowledge base where the provider has content) and
 * one or more actions each. One tenant for all five, as each takes a while
 * to provision.
 */
class ProviderConnectorsTest extends TestCase
{
    use InteractsWithTenancy, RefreshDatabase;

    private const PAGE = '11111111-1111-1111-1111-111111111111';

    private const CHILD = '22222222-2222-2222-2222-222222222222';

    private const TOGGLE = '33333333-3333-3333-3333-333333333333';

    /** Faked provider state the tests change between syncs. */
    private array $drive = [];

    protected function setUp(): void
    {
        parent::setUp();

        config(['connections.fake_connector' => 'off']);
        CustomApiSafetyService::resolveHostsUsing(fn (string $host) => ['93.184.216.34']);
    }

    protected function tearDown(): void
    {
        CustomApiSafetyService::resolveHostsUsing(null);
        $this->cleanUpTenants();
        parent::tearDown();
    }

    public function test_provider_connectors_test_discover_sync_and_run_actions(): void
    {
        [$tenant, $domain] = $this->createTenantWithDomain();
        $admin = $this->createTenantUser($tenant, ['name' => 'Provider Admin'], 'Tenant Administrator');
        Queue::fake([ProcessKnowledgeDocumentJob::class]);
        $this->fakeProviders();

        $knowledgeBaseId = $this->inTenant($tenant, fn () => $this->knowledgeBase($admin)->id);

        $this->googleDrive($tenant, $domain, $admin, $knowledgeBaseId);
        $this->inTenant($tenant, function () use ($admin, $knowledgeBaseId) {
            $this->notion($admin, $knowledgeBaseId);
            $this->gitHub($admin, $knowledgeBaseId);
            $this->hubSpot($admin);
            $this->slack($admin, $knowledgeBaseId);
        });
    }

    private function googleDrive($tenant, string $domain, User $admin, int $knowledgeBaseId): void
    {
        $connection = $this->inTenant($tenant, function () use ($admin) {
            $connection = $this->connection('google-drive', AuthenticationType::OAuth2, ['access_token' => 'drive-token'], $admin);

            $result = app(ConnectionHealthService::class)->test($connection, $admin);
            $this->assertTrue($result['ok'], $result['message'] ?? '');
            $this->assertSame('Dana', $connection->fresh()->provider_account_name);
            Http::assertSent(fn (Request $request) => str_starts_with($request->url(), 'https://www.googleapis.com/drive/v3/about') && $request->hasHeader('Authorization', 'Bearer drive-token'));

            // "My Drive" plus one folder; the search action starts switched off.
            $this->assertSame(2, app(ResourceDiscoveryService::class)->discover($connection, $admin));
            $search = ConnectionAction::query()->where('connection_id', $connection->id)->where('key', 'search_files')->sole();
            $this->assertFalse($search->enabled_for_ai);

            return $connection;
        });

        $folder = $this->inTenant($tenant, fn () => ConnectionResource::query()->where('connection_id', $connection->id)->where('external_id', 'F1')->sole());

        // Using a folder as a data source: knowledge base usage needs a knowledge base.
        $url = "http://{$domain}/connections/resources/{$folder->id}/data-sources";
        $this->actingAs($admin, 'tenant')->post($url, ['name' => 'Handbook', 'usage' => ['knowledge_base'], 'sync_schedule' => 'manual'])
            ->assertSessionHasErrors('knowledge_base_id');
        $this->actingAs($admin, 'tenant')->post($url, ['name' => 'Handbook', 'usage' => ['knowledge_base'], 'sync_schedule' => 'manual', 'knowledge_base_id' => $knowledgeBaseId])
            ->assertRedirect()->assertSessionHasNoErrors();

        $this->inTenant($tenant, function () use ($connection, $folder, $admin) {
            $folder->refresh();
            $this->assertNotNull($folder->selected_at);
            $this->assertTrue($folder->permissions()->where('subject_type', 'workspace')->exists());
            $dataSource = DataSource::query()->where('connection_resource_id', $folder->id)->sole();

            // First sync: the Doc is exported, the text file downloaded, the image only listed.
            $first = app(SyncService::class)->run($connection->fresh(), $dataSource, $admin);
            $this->assertSame([3, 3, 0, 0], [$first->items_discovered, $first->items_created, $first->items_updated, $first->items_deleted], (string) $first->error_summary);
            $documents = KnowledgeDocument::query()->where('kind', 'connection_item')->get()->keyBy(fn ($document) => $document->structure['connection_item']['external_id']);
            $this->assertSame(['doc1', 'txt1'], $documents->keys()->sort()->values()->all());
            $this->assertStringContainsString('Refunds within 30 days', $documents['doc1']->extracted_text);
            $this->assertSame('https://docs.google.com/doc1', $documents['doc1']->structure['connection_item']['url']);
            Queue::assertPushed(ProcessKnowledgeDocumentJob::class, 2);

            // Second sync: the Doc changed, the text file was removed.
            $this->drive['doc1_modified'] = '2026-02-01T00:00:00.000Z';
            $this->drive['doc1_text'] = 'Refunds within 60 days.';
            $this->drive['with_txt'] = false;
            $second = app(SyncService::class)->run($connection->fresh(), $dataSource->fresh(), $admin);
            $this->assertSame([2, 0, 1, 1, 1], [$second->items_discovered, $second->items_created, $second->items_updated, $second->items_skipped, $second->items_deleted]);
            $this->assertStringContainsString('60 days', $documents['doc1']->fresh()->extracted_text);
            // The unchanged text file was not downloaded again.
            $this->assertCount(1, Http::recorded(fn (Request $request) => str_contains($request->url(), '/files/txt1')));

            $search = ConnectionAction::query()->where('connection_id', $connection->id)->where('key', 'search_files')->sole();
            $execution = app(ConnectionActionExecutionService::class)->execute($connection->fresh(), $search, ['query' => "Owner's guide"], $admin, idempotencyKey: 'drive-search');
            $this->assertSame('completed', $execution->status, (string) $execution->error_message);
            $this->assertSame('Refund policy', $execution->output['data']['files'][0]['name']);
            Http::assertSent(fn (Request $request) => str_contains(urldecode($request->url()), "name contains 'Owner\\'s guide'"));
        });
    }

    private function notion(User $admin, int $knowledgeBaseId): void
    {
        $connection = $this->connection('notion', AuthenticationType::OAuth2, ['access_token' => 'notion-token'], $admin);

        $this->assertTrue(app(ConnectionHealthService::class)->test($connection, $admin)['ok']);
        $this->assertSame('Acme Wiki', $connection->fresh()->provider_account_name);
        Http::assertSent(fn (Request $request) => str_starts_with($request->url(), 'https://api.notion.com/') && $request->hasHeader('Notion-Version', '2022-06-28'));

        $this->assertSame(2, app(ResourceDiscoveryService::class)->discover($connection, $admin));
        $page = ConnectionResource::query()->where('connection_id', $connection->id)->where('external_id', self::PAGE)->sole();
        $this->assertSame('Guide', $page->name);
        $dataSource = $this->dataSource($connection, $page, $knowledgeBaseId);

        // The page and its child page; nested toggle content is read one level deep.
        $first = app(SyncService::class)->run($connection->fresh(), $dataSource, $admin);
        $this->assertSame([2, 2], [$first->items_discovered, $first->items_created], (string) $first->error_summary);
        $text = $this->documentText($dataSource, self::PAGE);
        $this->assertStringContainsString("# Guide\n\n# Intro\nHello team\n## Sub page\n- Details\nHidden detail", $text);
        $this->assertStringContainsString('Sub content', $this->documentText($dataSource, self::CHILD));

        $document = KnowledgeDocument::query()->where('structure->connection_item->external_id', self::PAGE)->sole();
        app()->call([new ProcessKnowledgeDocumentJob($document->id), 'handle']);
        $document->refresh();
        $this->assertSame(DocumentStatus::Ready, $document->status);
        $this->assertSame(self::PAGE, $document->structure['connection_item']['external_id']);
        $this->assertSame('https://www.notion.so/'.self::PAGE, $document->chunks()->firstOrFail()->citation()['url']);

        $item = [
            'external_id' => self::PAGE,
            'title' => $document->title,
            'text' => $text,
            'url' => $document->structure['connection_item']['url'],
        ];
        $ingestion = app(ConnectionKnowledgeIngestionService::class);
        $this->assertSame(1, $ingestion->ingest($dataSource, [$item])['unchanged']);
        $this->assertSame(1, $ingestion->ingest($dataSource, [], [self::PAGE])['withdrawn']);
        $this->assertSame(DocumentStatus::Archived, $document->fresh()->status);
        $this->assertFalse($document->chunks()->where('is_retrievable', true)->exists());
        $this->assertSame(1, $ingestion->ingest($dataSource, [$item])['updated']);
        app()->call([new ProcessKnowledgeDocumentJob($document->id), 'handle']);
        $this->assertSame(DocumentStatus::Ready, $document->fresh()->status);
        $this->assertTrue($document->chunks()->where('is_retrievable', true)->exists());

        $second = app(SyncService::class)->run($connection->fresh(), $dataSource->fresh(), $admin);
        $this->assertSame([2, 0, 2], [$second->items_discovered, $second->items_created, $second->items_skipped]);

        $search = ConnectionAction::query()->where('connection_id', $connection->id)->where('key', 'search_pages')->sole();
        $execution = app(ConnectionActionExecutionService::class)->execute($connection->fresh(), $search, ['query' => 'guide'], $admin, idempotencyKey: 'notion-search');
        $this->assertSame('completed', $execution->status, (string) $execution->error_message);
        $this->assertSame('Guide', $execution->output['data']['pages'][0]['title']);
    }

    private function gitHub(User $admin, int $knowledgeBaseId): void
    {
        // A personal access token, entered as the API key, is sent as a bearer token.
        $connection = $this->connection('github', AuthenticationType::ApiKey, ['api_key' => 'ghp_test'], $admin);

        $this->assertTrue(app(ConnectionHealthService::class)->test($connection, $admin)['ok']);
        $this->assertSame('octo', $connection->fresh()->provider_account_name);
        Http::assertSent(fn (Request $request) => $request->url() === 'https://api.github.com/user' && $request->hasHeader('Authorization', 'Bearer ghp_test') && $request->hasHeader('X-GitHub-Api-Version', '2022-11-28'));

        $this->assertSame(1, app(ResourceDiscoveryService::class)->discover($connection, $admin));
        $repository = ConnectionResource::query()->where('connection_id', $connection->id)->sole();
        $dataSource = $this->dataSource($connection, $repository, $knowledgeBaseId);

        // Only documentation files under the size limit.
        $sync = app(SyncService::class)->run($connection->fresh(), $dataSource, $admin);
        $this->assertSame([2, 2], [$sync->items_discovered, $sync->items_created], (string) $sync->error_summary);
        $this->assertSame('# Readme', $this->documentText($dataSource, 'README.md'));
        $this->assertSame('Guide text', $this->documentText($dataSource, 'docs/guide.md'));
        Http::assertSent(fn (Request $request) => str_contains($request->url(), '/contents/docs/guide.md') && $request->hasHeader('Accept', 'application/vnd.github.raw+json'));

        $service = app(ConnectionActionExecutionService::class);
        $search = ConnectionAction::query()->where('connection_id', $connection->id)->where('key', 'search_issues')->sole();
        $found = $service->execute($connection->fresh(), $search, ['repository' => 'acme/docs', 'query' => 'login bug'], $admin, idempotencyKey: 'gh-search');
        $this->assertSame(5, $found->output['data']['issues'][0]['number'], (string) $found->error_message);
        Http::assertSent(fn (Request $request) => str_contains(urldecode($request->url()), 'q=login bug repo:acme/docs state:open') || str_contains(urldecode($request->url()), 'q=login+bug+repo:acme/docs+state:open'));

        $create = ConnectionAction::query()->where('connection_id', $connection->id)->where('key', 'create_issue')->sole();
        $this->assertTrue($create->requires_approval);
        $created = $service->execute($connection->fresh(), $create, ['repository' => 'acme/docs', 'title' => 'Docs typo'], $admin, idempotencyKey: 'gh-create', approved: true);
        $this->assertSame(6, $created->output['data']['number'], (string) $created->error_message);

        // Only repositories discovered on the connection.
        $refused = $service->execute($connection->fresh(), $create, ['repository' => 'someone/else', 'title' => 'Spam'], $admin, idempotencyKey: 'gh-other', approved: true);
        $this->assertSame('failed', $refused->status);
        Http::assertNotSent(fn (Request $request) => str_contains($request->url(), 'someone/else'));
    }

    private function hubSpot(User $admin): void
    {
        $connection = $this->connection('hubspot', AuthenticationType::OAuth2, ['access_token' => 'hs-token'], $admin);

        $this->assertTrue(app(ConnectionHealthService::class)->test($connection, $admin)['ok']);
        $this->assertSame(4, app(ResourceDiscoveryService::class)->discover($connection, $admin));
        $contacts = ConnectionResource::query()->where('connection_id', $connection->id)->where('external_id', 'contacts')->sole();
        $dataSource = $this->dataSource($connection, $contacts, null);

        // Incremental: the cursor is the newest last-modified time read.
        $first = app(SyncService::class)->run($connection->fresh(), $dataSource, $admin);
        $this->assertSame([2, 2], [$first->items_discovered, $first->items_created], (string) $first->error_summary);
        $cursor = (string) Carbon::parse('2026-01-02T03:04:05.678Z')->getTimestampMs();
        $this->assertSame($cursor, $first->cursor_after);

        app(SyncService::class)->run($connection->fresh(), $dataSource->fresh(), $admin);
        Http::assertSent(fn (Request $request) => str_ends_with($request->url(), '/crm/v3/objects/contacts/search')
            && ($request['filterGroups'][0]['filters'][0]['value'] ?? null) === $cursor
            && $request['filterGroups'][0]['filters'][0]['propertyName'] === 'lastmodifieddate');

        $service = app(ConnectionActionExecutionService::class);
        $note = ConnectionAction::query()->where('connection_id', $connection->id)->where('key', 'create_note')->sole();
        $created = $service->execute($connection->fresh(), $note, ['body' => 'Called back.', 'contact_id' => '101'], $admin, idempotencyKey: 'hs-note');
        $this->assertSame('completed', $created->status, (string) $created->error_message);
        Http::assertSent(fn (Request $request) => str_ends_with($request->url(), '/crm/v3/objects/notes')
            && $request['associations'][0]['types'][0]['associationTypeId'] === 202
            && $request['properties']['hs_note_body'] === 'Called back.');

        $orphan = $service->execute($connection->fresh(), $note, ['body' => 'No record.'], $admin, idempotencyKey: 'hs-note-2');
        $this->assertSame('failed', $orphan->status);

        $update = ConnectionAction::query()->where('connection_id', $connection->id)->where('key', 'update_contact')->sole();
        $this->assertTrue($update->requires_approval);
        $updated = $service->execute($connection->fresh(), $update, ['contact_id' => '101', 'properties' => ['jobtitle' => 'CTO', 'Bad Name' => 'x']], $admin, idempotencyKey: 'hs-update', approved: true);
        $this->assertSame(['jobtitle'], $updated->output['data']['updated'], (string) $updated->error_message);
        Http::assertSent(fn (Request $request) => $request->method() === 'PATCH' && $request['properties'] === ['jobtitle' => 'CTO']);
    }

    private function slack(User $admin, int $knowledgeBaseId): void
    {
        $connection = $this->connection('slack', AuthenticationType::OAuth2, ['access_token' => 'xoxb-test'], $admin, ['oauth' => ['granted_scopes' => ['channels:read', 'channels:history', 'chat:write']]]);

        $this->assertTrue(app(ConnectionHealthService::class)->test($connection, $admin)['ok']);
        $this->assertSame('Acme', $connection->fresh()->provider_account_name);

        // Without groups:read only public channels are listed.
        $this->assertSame(1, app(ResourceDiscoveryService::class)->discover($connection, $admin));
        Http::assertSent(fn (Request $request) => str_contains($request->url(), 'conversations.list') && str_contains($request->url(), 'types=public_channel&'));
        $channel = ConnectionResource::query()->where('connection_id', $connection->id)->sole();
        $dataSource = $this->dataSource($connection, $channel, $knowledgeBaseId);

        // One document per day; joins are left out.
        $first = app(SyncService::class)->run($connection->fresh(), $dataSource, $admin);
        $this->assertSame([2, 2], [$first->items_discovered, $first->items_created], (string) $first->error_summary);
        $this->assertSame('1767315600.000200', $first->cursor_after);
        $this->assertStringContainsString("[00:00] <@U1>: Hello\n[01:00] <@U2>: Second", $this->documentText($dataSource, 'C0123456:2026-01-02'));
        $this->assertStringNotContainsString('joined', $this->documentText($dataSource, 'C0123456:2026-01-01'));

        // The next sync re-reads from the start of the newest message's day.
        app(SyncService::class)->run($connection->fresh(), $dataSource->fresh(), $admin);
        Http::assertSent(fn (Request $request) => str_contains($request->url(), 'conversations.history') && str_contains($request->url(), 'oldest=1767312000'));

        $service = app(ConnectionActionExecutionService::class);
        $send = ConnectionAction::query()->where('connection_id', $connection->id)->where('key', 'send_message')->sole();
        $this->assertTrue($send->requires_approval);
        $sent = $service->execute($connection->fresh(), $send, ['channel' => 'C0123456', 'text' => 'Deploy done'], $admin, idempotencyKey: 'slack-send', approved: true);
        $this->assertSame('1767400000.000100', $sent->output['data']['ts'], (string) $sent->error_message);

        $elsewhere = $service->execute($connection->fresh(), $send, ['channel' => 'C9999999', 'text' => 'Hi'], $admin, idempotencyKey: 'slack-other', approved: true);
        $this->assertSame('failed', $elsewhere->status);

        // ok:false with a dead token means the account must be reconnected.
        $this->drive['slack_auth'] = false;
        $result = app(ConnectionHealthService::class)->test($connection->fresh(), $admin);
        $this->assertFalse($result['ok']);
        $this->assertSame('AUTHENTICATION_REQUIRED', $result['code']);
    }

    private function fakeProviders(): void
    {
        $this->drive = ['doc1_modified' => '2026-01-01T00:00:00.000Z', 'doc1_text' => 'Refunds within 30 days.', 'with_txt' => true, 'slack_auth' => true];

        Http::fake(function (Request $request) {
            $host = parse_url($request->url(), PHP_URL_HOST);
            $path = (string) parse_url($request->url(), PHP_URL_PATH);
            parse_str((string) parse_url($request->url(), PHP_URL_QUERY), $query);

            return match ($host) {
                'www.googleapis.com' => $this->driveResponse($path, $query),
                'api.notion.com' => $this->notionResponse($request, $path),
                'api.github.com' => $this->gitHubResponse($request, $path),
                'api.hubapi.com' => $this->hubSpotResponse($request, $path),
                'slack.com' => $this->slackResponse($path),
                default => Http::response(['error' => 'unexpected host'], 500),
            };
        });
    }

    private function driveResponse(string $path, array $query)
    {
        $q = (string) ($query['q'] ?? '');

        return match (true) {
            $path === '/drive/v3/about' => Http::response(['user' => ['displayName' => 'Dana', 'permissionId' => 'perm-1']]),
            $path === '/drive/v3/files' && str_contains($q, "mimeType = 'application/vnd.google-apps.folder'") => Http::response(['files' => [['id' => 'F1', 'name' => 'Handbook']]]),
            $path === '/drive/v3/files' && str_contains($q, "'F1' in parents") => Http::response(['files' => array_values(array_filter([
                ['id' => 'doc1', 'name' => 'Refund policy', 'mimeType' => 'application/vnd.google-apps.document', 'modifiedTime' => $this->drive['doc1_modified'], 'webViewLink' => 'https://docs.google.com/doc1'],
                $this->drive['with_txt'] ? ['id' => 'txt1', 'name' => 'notes.txt', 'mimeType' => 'text/plain', 'modifiedTime' => '2026-01-01T00:00:00.000Z', 'md5Checksum' => 'abc', 'size' => '20'] : null,
                ['id' => 'img1', 'name' => 'logo.png', 'mimeType' => 'image/png', 'modifiedTime' => '2026-01-01T00:00:00.000Z', 'size' => '2048'],
            ]))]),
            $path === '/drive/v3/files' && str_contains($q, 'name contains') => Http::response(['files' => [['id' => 'doc1', 'name' => 'Refund policy', 'mimeType' => 'application/vnd.google-apps.document']]]),
            $path === '/drive/v3/files/doc1/export' && ($query['mimeType'] ?? null) === 'text/plain' => Http::response($this->drive['doc1_text']),
            $path === '/drive/v3/files/txt1' && ($query['alt'] ?? null) === 'media' => Http::response('Shipping notes'),
            default => Http::response(['error' => 'not found'], 404),
        };
    }

    private function notionResponse(Request $request, string $path)
    {
        $page = fn (string $id, string $title) => [
            'object' => 'page',
            'id' => $id,
            'url' => "https://www.notion.so/{$id}",
            'last_edited_time' => '2026-01-01T00:00:00.000Z',
            'properties' => ['Name' => ['type' => 'title', 'title' => [['plain_text' => $title]]]],
        ];
        $text = fn (string $type, string $content, array $extra = []) => ['object' => 'block', 'id' => (string) Str::uuid(), 'type' => $type, 'has_children' => false, $type => ['rich_text' => [['plain_text' => $content]]], ...$extra];

        return match (true) {
            $path === '/v1/users/me' => Http::response(['object' => 'user', 'id' => 'bot-1', 'name' => 'PromptBot', 'bot' => ['workspace_name' => 'Acme Wiki']]),
            $path === '/v1/search' && isset($request['query']) => Http::response(['results' => [$page(self::PAGE, 'Guide')], 'has_more' => false]),
            $path === '/v1/search' => Http::response(['results' => [
                $page(self::PAGE, 'Guide'),
                ['object' => 'database', 'id' => '44444444-4444-4444-4444-444444444444', 'title' => [['plain_text' => 'Tasks']], 'url' => 'https://www.notion.so/tasks'],
            ], 'has_more' => false]),
            $path === '/v1/pages/'.self::PAGE => Http::response($page(self::PAGE, 'Guide')),
            $path === '/v1/pages/'.self::CHILD => Http::response($page(self::CHILD, 'Sub page')),
            $path === '/v1/blocks/'.self::PAGE.'/children' => Http::response(['results' => [
                $text('heading_1', 'Intro'),
                $text('paragraph', 'Hello team'),
                ['object' => 'block', 'id' => self::CHILD, 'type' => 'child_page', 'has_children' => true, 'child_page' => ['title' => 'Sub page']],
                $text('toggle', 'Details', ['id' => self::TOGGLE, 'has_children' => true]),
            ], 'has_more' => false]),
            $path === '/v1/blocks/'.self::TOGGLE.'/children' => Http::response(['results' => [$text('paragraph', 'Hidden detail')], 'has_more' => false]),
            $path === '/v1/blocks/'.self::CHILD.'/children' => Http::response(['results' => [$text('paragraph', 'Sub content')], 'has_more' => false]),
            default => Http::response(['object' => 'error', 'code' => 'object_not_found'], 404),
        };
    }

    private function gitHubResponse(Request $request, string $path)
    {
        return match (true) {
            $path === '/user' => Http::response(['login' => 'octo', 'id' => 1]),
            $path === '/user/repos' => Http::response([['full_name' => 'acme/docs', 'default_branch' => 'main', 'private' => false, 'html_url' => 'https://github.com/acme/docs']]),
            $path === '/repos/acme/docs/git/trees/main' => Http::response(['truncated' => false, 'tree' => [
                ['path' => 'README.md', 'type' => 'blob', 'sha' => 'a1', 'size' => 8],
                ['path' => 'docs', 'type' => 'tree', 'sha' => 't1'],
                ['path' => 'docs/guide.md', 'type' => 'blob', 'sha' => 'b1', 'size' => 10],
                ['path' => 'src/app.php', 'type' => 'blob', 'sha' => 'c1', 'size' => 100],
                ['path' => 'docs/huge.md', 'type' => 'blob', 'sha' => 'd1', 'size' => 3_000_000],
            ]]),
            $path === '/repos/acme/docs/contents/README.md' => Http::response('# Readme'),
            $path === '/repos/acme/docs/contents/docs/guide.md' => Http::response('Guide text'),
            $path === '/search/issues' => Http::response(['total_count' => 1, 'items' => [['number' => 5, 'title' => 'Login bug', 'state' => 'open', 'html_url' => 'https://github.com/acme/docs/issues/5']]]),
            $path === '/repos/acme/docs/issues' && $request->method() === 'POST' => Http::response(['number' => 6, 'html_url' => 'https://github.com/acme/docs/issues/6'], 201),
            default => Http::response(['message' => 'Not Found'], 404),
        };
    }

    private function hubSpotResponse(Request $request, string $path)
    {
        return match (true) {
            $path === '/crm/v3/objects/contacts' => Http::response(['results' => []]),
            $path === '/crm/v3/objects/contacts/search' && isset($request['query']) => Http::response(['total' => 1, 'results' => [['id' => '101', 'properties' => ['email' => 'ann@example.test']]]]),
            $path === '/crm/v3/objects/contacts/search' => Http::response(['results' => [
                ['id' => '102', 'properties' => ['email' => 'bo@example.test', 'lastmodifieddate' => '2026-01-01T00:00:00.000Z']],
                ['id' => '101', 'properties' => ['email' => 'ann@example.test', 'lastmodifieddate' => '2026-01-02T03:04:05.678Z']],
            ]]),
            $path === '/crm/v3/objects/notes' => Http::response(['id' => '900'], 201),
            $path === '/crm/v3/objects/contacts/101' && $request->method() === 'PATCH' => Http::response(['id' => '101']),
            default => Http::response(['status' => 'error'], 404),
        };
    }

    private function slackResponse(string $path)
    {
        return match ($path) {
            '/api/auth.test' => Http::response($this->drive['slack_auth'] ? ['ok' => true, 'team' => 'Acme', 'team_id' => 'T1'] : ['ok' => false, 'error' => 'invalid_auth']),
            '/api/conversations.list' => Http::response(['ok' => true, 'channels' => [['id' => 'C0123456', 'name' => 'general', 'is_member' => true, 'num_members' => 4]], 'response_metadata' => ['next_cursor' => '']]),
            '/api/conversations.history' => Http::response(['ok' => true, 'has_more' => false, 'messages' => [
                ['ts' => '1767315600.000200', 'user' => 'U2', 'text' => 'Second'],
                ['ts' => '1767312000.000100', 'user' => 'U1', 'text' => 'Hello'],
                ['ts' => '1767230000.000400', 'subtype' => 'channel_join', 'user' => 'U3', 'text' => '<@U3> has joined the channel'],
                ['ts' => '1767225600.000300', 'user' => 'U1', 'text' => 'Yesterday'],
            ]]),
            '/api/chat.postMessage' => Http::response(['ok' => true, 'channel' => 'C0123456', 'ts' => '1767400000.000100']),
            default => Http::response(['ok' => false, 'error' => 'unknown_method']),
        };
    }

    private function connection(string $integration, AuthenticationType $authType, array $credential, User $owner, array $configuration = []): Connection
    {
        $connection = Connection::create([
            'tenant_id' => tenant('id'),
            'connection_integration_id' => ConnectionIntegration::query()->where('key', $integration)->value('id'),
            'name' => Str::headline($integration),
            'status' => ConnectionStatus::Active,
            'health_status' => ConnectionHealth::Unknown,
            'connection_type' => ConnectionType::Application,
            'auth_type' => $authType,
            'environment' => Environment::Production,
            'credential_status' => CredentialStatus::Missing,
            'configuration' => $configuration,
            'owner_user_id' => $owner->id,
        ]);
        app(CredentialVault::class)->store($connection, $authType, $credential);

        return $connection;
    }

    private function dataSource(Connection $connection, ConnectionResource $resource, ?int $knowledgeBaseId): DataSource
    {
        $resource->forceFill(['selected_at' => now()])->save();
        $resource->permissions()->create(['tenant_id' => tenant('id'), 'subject_type' => 'workspace', 'subject_id' => null, 'capabilities' => ['resources.view', 'resources.sync']]);

        return DataSource::create([
            'tenant_id' => tenant('id'),
            'connection_id' => $connection->id,
            'connection_resource_id' => $resource->id,
            'name' => $resource->name,
            'resource_type' => $resource->resource_type,
            'usage' => [$knowledgeBaseId ? 'knowledge_base' : 'search'],
            'configuration' => array_filter(['knowledge_base_id' => $knowledgeBaseId]),
            'status' => 'active',
            'sync_mode' => 'manual',
            'sync_schedule' => 'manual',
        ]);
    }

    private function inTenant($tenant, callable $callback): mixed
    {
        tenancy()->initialize($tenant);

        try {
            return $callback();
        } finally {
            tenancy()->end();
        }
    }

    private function documentText(DataSource $dataSource, string $externalId): string
    {
        return (string) KnowledgeDocument::query()
            ->where('kind', 'connection_item')
            ->where('structure->connection_item->data_source_id', $dataSource->id)
            ->where('structure->connection_item->external_id', $externalId)
            ->value('extracted_text');
    }

    private function knowledgeBase(User $admin): KnowledgeBase
    {
        return KnowledgeBase::create([
            'name' => 'Synced Knowledge',
            'slug' => 'synced-knowledge-'.Str::lower(Str::random(6)),
            'description' => 'Content from connections.',
            'status' => KnowledgeBaseStatus::Active->value,
            'visibility' => KnowledgeVisibility::Workspace->value,
            'default_language' => 'en',
            'supported_languages' => ['en'],
            'embedding_provider' => 'local',
            'embedding_model' => 'local-hash-embedding',
            'embedding_dimensions' => 256,
            'embedding_version' => 1,
            'chunking_strategy' => 'paragraph',
            'chunk_size' => 800,
            'chunk_overlap' => 80,
            'retrieval_mode' => 'hybrid',
            'top_k' => 5,
            'candidate_pool' => 20,
            'similarity_threshold' => 0,
            'reranking_enabled' => true,
            'max_context_tokens' => 4000,
            'allow_cross_source_retrieval' => true,
            'prefer_recent_content' => false,
            'require_citations' => true,
            'exclude_expired_content' => true,
            'created_by' => $admin->id,
        ]);
    }
}
