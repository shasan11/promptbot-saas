<?php

namespace App\Services\Connections\Connectors;

use App\Enums\Connections\ActionRiskLevel;
use App\Enums\Connections\AuthenticationType;
use App\Models\Connections\Connection;
use App\Models\Connections\ConnectionResource;
use App\Services\Connections\ConnectorRequestException;
use Illuminate\Http\Client\PendingRequest;

/**
 * GitHub over the REST API, with an OAuth token or a personal access token
 * (stored as the API key and sent as a bearer token).
 *
 * Repositories are the resources. Syncing a repository reads the
 * documentation files (Markdown, text, reStructuredText, AsciiDoc) on its
 * default branch, optionally under one folder, into the data source's
 * knowledge base. A file is only downloaded again when its Git blob changes.
 */
class GitHubConnector extends AbstractHttpConnector
{
    private const BASE_URL = 'https://api.github.com';

    private const DOC_EXTENSIONS = ['md', 'mdx', 'markdown', 'txt', 'rst', 'adoc'];

    private const MAX_DISCOVERY_PAGES = 5;

    private const REPO_PATTERN = '/^[A-Za-z0-9_.-]{1,100}\/[A-Za-z0-9_.-]{1,100}$/';

    public function testConnection(Connection $connection): array
    {
        return $this->testResult(function () use ($connection) {
            $user = $this->get($connection, '/user');
            $this->rememberAccount($connection, $user['login'] ?? null, isset($user['id']) ? (string) $user['id'] : null);

            return 'Connected to GitHub'.(isset($user['login']) ? " as {$user['login']}." : '.');
        });
    }

    public function discoverResources(Connection $connection): array
    {
        $repoProperty = ['type' => 'string', 'pattern' => '^[A-Za-z0-9_.-]+/[A-Za-z0-9_.-]+$', 'maxLength' => 201];

        $this->registerActions($connection, [
            [
                'key' => 'search_issues',
                'name' => 'Search issues',
                'description' => 'Search issues and pull requests in one discovered repository.',
                'risk' => ActionRiskLevel::Low,
                'input_schema' => [
                    'type' => 'object',
                    'additionalProperties' => false,
                    'required' => ['repository', 'query'],
                    'properties' => [
                        'repository' => $repoProperty,
                        'query' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 200],
                        'state' => ['type' => 'string', 'enum' => ['open', 'closed', 'all']],
                        'limit' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 50],
                    ],
                ],
            ],
            [
                'key' => 'create_issue',
                'name' => 'Create issue',
                'description' => 'Open an issue in one discovered repository.',
                'risk' => ActionRiskLevel::Medium,
                'approval' => true,
                'input_schema' => [
                    'type' => 'object',
                    'additionalProperties' => false,
                    'required' => ['repository', 'title'],
                    'properties' => [
                        'repository' => $repoProperty,
                        'title' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 256],
                        'body' => ['type' => 'string', 'maxLength' => 8000],
                        'labels' => ['type' => 'array', 'items' => ['type' => 'string', 'maxLength' => 50], 'maxItems' => 10],
                    ],
                ],
            ],
        ]);

        $resources = [];

        for ($page = 1; $page <= self::MAX_DISCOVERY_PAGES; $page++) {
            $repos = $this->get($connection, '/user/repos', ['per_page' => 100, 'page' => $page, 'sort' => 'updated']);

            foreach ($repos as $repo) {
                $resources[] = [
                    'external_id' => (string) $repo['full_name'],
                    'name' => (string) $repo['full_name'],
                    'resource_type' => 'repository',
                    'path' => $repo['html_url'] ?? null,
                    'metadata' => array_filter([
                        'default_branch' => $repo['default_branch'] ?? null,
                        'private' => (bool) ($repo['private'] ?? false),
                        'description' => isset($repo['description']) ? mb_substr((string) $repo['description'], 0, 300) : null,
                        'url' => $repo['html_url'] ?? null,
                    ], fn ($value) => $value !== null),
                    'capabilities' => ['resource.read', 'sync.full', 'actions.execute'],
                ];
            }

            if (count($repos) < 100) {
                break;
            }
        }

        return $resources;
    }

    /**
     * Data source configuration: `path` limits the sync to one folder, for
     * example "docs".
     */
    public function sync(Connection $connection, ?int $dataSourceId = null): array
    {
        $resource = $this->dataSourceResource($connection, $dataSourceId);
        $repository = $resource?->external_id;

        if (! is_string($repository) || ! preg_match(self::REPO_PATTERN, $repository)) {
            throw new ConnectorRequestException('Choose a GitHub repository for this data source.', 'INVALID_CONFIGURATION');
        }

        $requests = 0;
        $branch = $resource->metadata['default_branch'] ?? null;

        if (! is_string($branch) || $branch === '') {
            $branch = (string) ($this->get($connection, "/repos/{$repository}")['default_branch'] ?? 'main');
            $requests++;
        }

        $tree = $this->get($connection, "/repos/{$repository}/git/trees/".rawurlencode($branch), ['recursive' => 1]);
        $requests++;
        $folder = trim((string) ($resource->dataSources()->find($dataSourceId)?->configuration['path'] ?? ''), '/');

        $files = array_values(array_filter($tree['tree'] ?? [], function ($entry) use ($folder) {
            $path = (string) ($entry['path'] ?? '');

            return ($entry['type'] ?? null) === 'blob'
                && in_array(strtolower(pathinfo($path, PATHINFO_EXTENSION)), self::DOC_EXTENSIONS, true)
                && (int) ($entry['size'] ?? 0) <= self::MAX_DOCUMENT_BYTES
                && ($folder === '' || str_starts_with($path, $folder.'/'));
        }));
        $complete = ! ($tree['truncated'] ?? false) && count($files) <= self::MAX_SYNC_DOCUMENTS;
        $files = array_slice($files, 0, self::MAX_SYNC_DOCUMENTS);

        $previous = $this->previousHashes($dataSourceId);
        $items = [];
        $documents = [];
        $bytes = 0;

        foreach ($files as $file) {
            $path = (string) $file['path'];
            $sha = (string) $file['sha'];
            $items[] = ['external_id' => $path, 'hash' => $sha, 'metadata' => ['path' => $path, 'size' => (int) ($file['size'] ?? 0)]];

            if (($previous[$path] ?? null) === $sha) {
                continue;
            }

            $encodedPath = implode('/', array_map('rawurlencode', explode('/', $path)));
            $text = $this->request($connection, 'GET', self::BASE_URL."/repos/{$repository}/contents/{$encodedPath}", [
                'query' => ['ref' => $branch],
                'headers' => ['Accept' => 'application/vnd.github.raw+json'],
                'max_bytes' => self::MAX_DOCUMENT_BYTES,
            ])->body();
            $requests++;
            $bytes += strlen($text);
            $documents[] = [
                'external_id' => $path,
                'title' => "{$repository}: {$path}",
                'text' => $text,
                'url' => "https://github.com/{$repository}/blob/".rawurlencode($branch)."/{$encodedPath}",
            ];
        }

        return $this->syncResult($dataSourceId, $items, $documents, null, $requests, $bytes, $complete);
    }

    public function executeAction(Connection $connection, string $actionKey, array $input = []): array
    {
        if (! in_array($actionKey, ['search_issues', 'create_issue'], true)) {
            $this->unknownAction($actionKey);
        }

        $repository = $this->discoveredRepository($connection, (string) ($input['repository'] ?? ''));

        return match ($actionKey) {
            'search_issues' => $this->searchIssues($connection, $repository, $input),
            'create_issue' => $this->createIssue($connection, $repository, $input),
            default => $this->unknownAction($actionKey),
        };
    }

    public function capabilities(): array
    {
        return ['connection.test', 'resource.list', 'resource.read', 'resource.search', 'sync.full', 'actions.execute'];
    }

    protected function providerName(Connection $connection): string
    {
        return 'GitHub';
    }

    protected function authenticate(PendingRequest $request, Connection $connection): PendingRequest
    {
        $request = $request->withHeaders(['Accept' => 'application/vnd.github+json', 'X-GitHub-Api-Version' => '2022-11-28']);

        // A personal access token is entered as the API key.
        if ($connection->auth_type === AuthenticationType::ApiKey) {
            return $request->withToken((string) ($this->credentials($connection)['api_key'] ?? ''));
        }

        return parent::authenticate($request, $connection);
    }

    private function searchIssues(Connection $connection, string $repository, array $input): array
    {
        $state = $input['state'] ?? 'open';
        $query = trim((string) $input['query'])." repo:{$repository}".($state === 'all' ? '' : " state:{$state}");
        $json = $this->get($connection, '/search/issues', ['q' => $query, 'per_page' => (int) ($input['limit'] ?? 10)]);

        return [
            'ok' => true,
            'data' => [
                'total' => $json['total_count'] ?? 0,
                'issues' => array_map(fn (array $issue) => [
                    'number' => $issue['number'] ?? null,
                    'title' => $issue['title'] ?? null,
                    'state' => $issue['state'] ?? null,
                    'pull_request' => isset($issue['pull_request']),
                    'url' => $issue['html_url'] ?? null,
                    'updated_at' => $issue['updated_at'] ?? null,
                ], $json['items'] ?? []),
            ],
        ];
    }

    private function createIssue(Connection $connection, string $repository, array $input): array
    {
        $response = $this->request($connection, 'POST', self::BASE_URL."/repos/{$repository}/issues", [
            'json' => array_filter([
                'title' => (string) $input['title'],
                'body' => $input['body'] ?? null,
                'labels' => $input['labels'] ?? null,
            ], fn ($value) => $value !== null),
        ]);
        $issue = (array) $response->json();

        return [
            'ok' => true,
            'http_status' => $response->status(),
            'data' => ['number' => $issue['number'] ?? null, 'url' => $issue['html_url'] ?? null],
        ];
    }

    /**
     * Actions only reach repositories discovered on this connection.
     */
    private function discoveredRepository(Connection $connection, string $repository): string
    {
        $known = preg_match(self::REPO_PATTERN, $repository)
            && ConnectionResource::query()->where('connection_id', $connection->id)->where('resource_type', 'repository')->where('external_id', $repository)->exists();

        if (! $known) {
            throw new ConnectorRequestException("The repository {$repository} has not been discovered on this connection. Run discovery, then try again.", 'VALIDATION_ERROR');
        }

        return $repository;
    }

    /**
     * @return array<int|string, mixed>
     */
    private function get(Connection $connection, string $path, array $query = []): array
    {
        $json = $this->request($connection, 'GET', self::BASE_URL.$path, ['query' => $query])->json();

        if (! is_array($json)) {
            throw new ConnectorRequestException('GitHub sent a response PromptBot could not read.', 'SCHEMA_CHANGED');
        }

        return $json;
    }
}
