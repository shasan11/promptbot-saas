<?php

namespace App\Services\Connections\Connectors;

use App\Enums\Connections\ActionRiskLevel;
use App\Models\Connections\Connection;
use App\Models\Connections\ConnectionResource;
use App\Models\Connections\DataSource;
use App\Services\Connections\ConnectorRequestException;
use Illuminate\Support\Carbon;

/**
 * Slack over the Web API with the bot token from OAuth.
 *
 * Channels are the resources. Syncing a channel reads its messages (not
 * thread replies) and makes one knowledge document per channel per day
 * (UTC), so answers can cite the day a thing was said. The first sync reads
 * the last 30 days (the data source's `history_days` changes that); later
 * syncs re-read from the start of the day of the newest message seen, so
 * that day's document stays complete. The app must be invited to a channel
 * before it can read it.
 */
class SlackConnector extends AbstractHttpConnector
{
    private const BASE_URL = 'https://slack.com/api';

    private const DEFAULT_HISTORY_DAYS = 30;

    private const MAX_MESSAGES = 2000;

    private const MAX_DISCOVERY_PAGES = 5;

    /** Slack errors that mean the token no longer works. */
    private const AUTH_ERRORS = ['invalid_auth', 'not_authed', 'token_revoked', 'token_expired', 'account_inactive'];

    /** Message subtypes that are not conversation. */
    private const SKIPPED_SUBTYPES = ['channel_join', 'channel_leave', 'channel_topic', 'channel_purpose', 'channel_name', 'bot_add', 'bot_remove'];

    public function testConnection(Connection $connection): array
    {
        return $this->testResult(function () use ($connection) {
            $auth = $this->call($connection, 'GET', 'auth.test');
            $this->rememberAccount($connection, $auth['team'] ?? null, $auth['team_id'] ?? null);

            return 'Connected to Slack'.(isset($auth['team']) ? " workspace {$auth['team']}." : '.');
        });
    }

    public function discoverResources(Connection $connection): array
    {
        $this->registerActions($connection, [[
            'key' => 'send_message',
            'name' => 'Send message',
            'description' => 'Post a message to one discovered Slack channel.',
            'risk' => ActionRiskLevel::Medium,
            'approval' => true,
            'input_schema' => [
                'type' => 'object',
                'additionalProperties' => false,
                'required' => ['channel', 'text'],
                'properties' => [
                    'channel' => ['type' => 'string', 'pattern' => '^[A-Z0-9]{6,20}$'],
                    'text' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 4000],
                    'thread_ts' => ['type' => 'string', 'pattern' => '^[0-9]+\\.[0-9]+$'],
                ],
            ],
        ]]);

        // Private channels need groups:read; ask for them only if granted.
        $granted = (array) ($connection->configuration['oauth']['granted_scopes'] ?? []);
        $types = in_array('groups:read', $granted, true) ? 'public_channel,private_channel' : 'public_channel';
        $resources = [];
        $cursor = null;

        for ($page = 0; $page < self::MAX_DISCOVERY_PAGES; $page++) {
            $json = $this->call($connection, 'GET', 'conversations.list', array_filter(['types' => $types, 'exclude_archived' => 'true', 'limit' => 200, 'cursor' => $cursor]));

            foreach ($json['channels'] ?? [] as $channel) {
                $resources[] = [
                    'external_id' => (string) $channel['id'],
                    'name' => '#'.($channel['name'] ?? $channel['id']),
                    'resource_type' => 'channel',
                    'path' => null,
                    'metadata' => [
                        'private' => (bool) ($channel['is_private'] ?? false),
                        'member' => (bool) ($channel['is_member'] ?? false),
                        'members' => (int) ($channel['num_members'] ?? 0),
                        'topic' => mb_substr((string) ($channel['topic']['value'] ?? ''), 0, 200),
                    ],
                    'capabilities' => ['resource.read', 'sync.incremental', 'messages.send'],
                ];
            }

            $cursor = $json['response_metadata']['next_cursor'] ?? null;

            if (blank($cursor)) {
                break;
            }
        }

        return $resources;
    }

    /**
     * The cursor is the timestamp of the newest message read so far.
     */
    public function sync(Connection $connection, ?int $dataSourceId = null): array
    {
        $resource = $this->dataSourceResource($connection, $dataSourceId);
        $channel = $resource?->external_id;

        if (! is_string($channel) || ! preg_match('/^[A-Z0-9]{6,20}$/', $channel)) {
            throw new ConnectorRequestException('Choose a Slack channel for this data source.', 'INVALID_CONFIGURATION');
        }

        $dataSource = DataSource::query()->find($dataSourceId);
        $cursor = is_numeric($dataSource?->last_cursor) ? (string) $dataSource->last_cursor : null;
        $oldest = $cursor
            ? Carbon::createFromTimestampUTC((int) $cursor)->startOfDay()
            : now('UTC')->subDays(max(1, min(365, (int) ($dataSource?->configuration['history_days'] ?? self::DEFAULT_HISTORY_DAYS))))->startOfDay();

        $messages = [];
        $pageCursor = null;
        $requests = 0;

        do {
            $json = $this->call($connection, 'GET', 'conversations.history', array_filter([
                'channel' => $channel,
                'oldest' => (string) $oldest->getTimestamp(),
                'limit' => 200,
                'cursor' => $pageCursor,
            ]), $resource->name);
            $requests++;
            array_push($messages, ...($json['messages'] ?? []));
            $pageCursor = ($json['has_more'] ?? false) ? ($json['response_metadata']['next_cursor'] ?? null) : null;
        } while (filled($pageCursor) && count($messages) < self::MAX_MESSAGES);

        $days = [];
        $newest = $cursor;

        foreach ($messages as $message) {
            $ts = (string) ($message['ts'] ?? '');

            if ($ts === '' || in_array($message['subtype'] ?? null, self::SKIPPED_SUBTYPES, true) || trim((string) ($message['text'] ?? '')) === '') {
                continue;
            }

            $time = Carbon::createFromTimestampUTC((int) $ts);
            $author = $message['user'] ?? $message['bot_profile']['name'] ?? $message['username'] ?? 'unknown';
            $days[$time->toDateString()][$ts] = sprintf('[%s] <@%s>: %s', $time->format('H:i'), $author, $message['text']);

            if ($newest === null || (float) $ts > (float) $newest) {
                $newest = $ts;
            }
        }

        $items = [];
        $documents = [];
        $bytes = 0;
        ksort($days);

        foreach ($days as $day => $lines) {
            ksort($lines, SORT_NUMERIC);
            $text = implode("\n", $lines);
            $externalId = "{$channel}:{$day}";
            $items[] = ['external_id' => $externalId, 'hash' => hash('sha256', $text), 'metadata' => ['day' => $day, 'messages' => count($lines)]];
            $bytes += strlen($text);
            $documents[] = [
                'external_id' => $externalId,
                'title' => "{$resource->name} on {$day}",
                'text' => "Slack {$resource->name}, {$day} (UTC)\n\n{$text}",
                'url' => null,
            ];
        }

        // Only recent days are re-read, so older days are never reported deleted.
        return $this->syncResult($dataSourceId, $items, $documents, $newest, $requests, $bytes, false);
    }

    public function executeAction(Connection $connection, string $actionKey, array $input = []): array
    {
        if ($actionKey !== 'send_message') {
            $this->unknownAction($actionKey);
        }

        $channel = (string) ($input['channel'] ?? '');

        if (! ConnectionResource::query()->where('connection_id', $connection->id)->where('resource_type', 'channel')->where('external_id', $channel)->exists()) {
            throw new ConnectorRequestException("The channel {$channel} has not been discovered on this connection. Run discovery, then try again.", 'VALIDATION_ERROR');
        }

        $json = $this->call($connection, 'POST', 'chat.postMessage', array_filter([
            'channel' => $channel,
            'text' => (string) $input['text'],
            'thread_ts' => $input['thread_ts'] ?? null,
        ]));

        return ['ok' => true, 'data' => ['channel' => $json['channel'] ?? $channel, 'ts' => $json['ts'] ?? null]];
    }

    public function capabilities(): array
    {
        return ['connection.test', 'resource.list', 'resource.read', 'sync.incremental', 'messages.send', 'actions.execute'];
    }

    protected function providerName(Connection $connection): string
    {
        return 'Slack';
    }

    /**
     * Slack answers most errors with HTTP 200 and `ok: false`.
     *
     * @return array<string, mixed>
     */
    private function call(Connection $connection, string $httpMethod, string $method, array $data = [], ?string $channelName = null): array
    {
        $options = $httpMethod === 'GET' ? ['query' => $data] : ['json' => $data];
        $json = $this->request($connection, $httpMethod, self::BASE_URL.'/'.$method, $options)->json();

        if (! is_array($json)) {
            throw new ConnectorRequestException('Slack sent a response PromptBot could not read.', 'SCHEMA_CHANGED');
        }

        if ($json['ok'] ?? false) {
            return $json;
        }

        $error = (string) ($json['error'] ?? 'unknown_error');

        throw match (true) {
            in_array($error, self::AUTH_ERRORS, true) => new ConnectorRequestException("Slack no longer accepts this connection's token ({$error}). Reconnect the account.", 'AUTHENTICATION_REQUIRED', 401),
            $error === 'ratelimited' => new ConnectorRequestException('Slack is rate limiting requests.', 'RATE_LIMITED', 429),
            $error === 'missing_scope' => new ConnectorRequestException('The Slack app is missing a permission for this ('.($json['needed'] ?? 'unknown scope').'). Reconnect and grant it.', 'PERMISSION_DENIED', 403),
            $error === 'not_in_channel' => new ConnectorRequestException('The Slack app is not in '.($channelName ?? 'this channel').'. Invite it to the channel in Slack, then sync again.', 'PERMISSION_DENIED', 403),
            in_array($error, ['channel_not_found', 'is_archived'], true) => new ConnectorRequestException('That Slack channel no longer exists or is archived.', 'RESOURCE_MISSING', 404),
            default => new ConnectorRequestException("Slack refused the request ({$error}).", 'PROVIDER_ERROR'),
        };
    }
}
