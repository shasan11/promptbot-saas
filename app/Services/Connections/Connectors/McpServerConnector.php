<?php

namespace App\Services\Connections\Connectors;

use App\Enums\Connections\ActionRiskLevel;
use App\Models\Connections\Connection;
use App\Services\Connections\ConnectorRequestException;
use App\Services\Connections\McpSafetyService;
use Illuminate\Http\Client\Response;
use InvalidArgumentException;

/**
 * A remote MCP server over the Streamable HTTP transport (JSON-RPC 2.0 sent
 * by POST; the answer comes back as JSON or as a short event stream).
 *
 * Calls go through AbstractHttpConnector::request() rather than an MCP SDK
 * transport, so the server URL gets the same SSRF, redirect, timeout,
 * rate-limit and logging rules as every other connector.
 *
 * Discovering resources registers the server's tools as actions through
 * McpSafetyService: new tools start switched off, and someone has to enable
 * each one for AI agents or workflows. The workspace "AI tool mode" and the
 * agent grants still decide whether an agent may call them.
 */
class McpServerConnector extends AbstractHttpConnector
{
    public const PROTOCOL_VERSION = '2025-03-26';

    private const MAX_TOOLS = 200;

    private const MAX_RESPONSE_BYTES = 2 * 1024 * 1024;

    private int $requestId = 0;

    public function testConnection(Connection $connection): array
    {
        try {
            $session = $this->initialize($connection);
            $tools = $this->listTools($connection, $session);
        } catch (ConnectorRequestException $exception) {
            return ['ok' => false, 'code' => $exception->errorCode, 'message' => $exception->getMessage()];
        }

        $server = $session['server']['name'] ?? 'The MCP server';

        return [
            'ok' => true,
            'code' => 'OK',
            'message' => sprintf('Connected to %s; %d tool%s available.', $server, count($tools), count($tools) === 1 ? '' : 's'),
            'server' => $session['server'],
            'protocol_version' => $session['protocol_version'],
            'tool_count' => count($tools),
        ];
    }

    public function discoverResources(Connection $connection): array
    {
        $session = $this->initialize($connection);
        $tools = $this->listTools($connection, $session);
        $safety = app(McpSafetyService::class);
        $resources = [];

        foreach ($tools as $tool) {
            $name = is_string($tool['name'] ?? null) ? $tool['name'] : '';

            try {
                $safety->registerTool($connection, [
                    'key' => $name,
                    'name' => mb_substr((string) ($tool['title'] ?? $tool['annotations']['title'] ?? $name), 0, 160),
                    'description' => is_string($tool['description'] ?? null) ? mb_substr($tool['description'], 0, 2000) : null,
                    'risk_level' => $this->riskLevel($tool)->value,
                    'input_schema' => is_array($tool['inputSchema'] ?? null) ? $tool['inputSchema'] : [],
                    'capabilities' => ['ai.tool'],
                    'discovery_source' => 'mcp_tools_list',
                ]);
            } catch (InvalidArgumentException) {
                // A tool name or schema PromptBot cannot use safely is skipped.
                continue;
            }

            $resources[] = [
                'external_id' => "tool:{$name}",
                'name' => $name,
                'resource_type' => 'remote_collection',
                'path' => "tools/{$name}",
                'metadata' => ['kind' => 'tool', 'description' => is_string($tool['description'] ?? null) ? mb_substr($tool['description'], 0, 500) : null],
                'capabilities' => ['ai.tool'],
            ];
        }

        return $resources;
    }

    public function sync(Connection $connection, ?int $dataSourceId = null): array
    {
        throw new ConnectorRequestException('MCP servers provide tools, not data to sync.', 'INVALID_CONFIGURATION');
    }

    /**
     * Calls the tool named $actionKey. The input was checked against the
     * tool's input schema by ConnectionActionExecutionService.
     */
    public function executeAction(Connection $connection, string $actionKey, array $input = []): array
    {
        $session = $this->initialize($connection);
        $result = $this->call($connection, $session, 'tools/call', [
            'name' => $actionKey,
            'arguments' => $input === [] ? new \stdClass : $input,
        ]);

        $text = collect($result['content'] ?? [])
            ->filter(fn ($part) => is_array($part) && ($part['type'] ?? null) === 'text')
            ->pluck('text')
            ->implode("\n");

        if ($result['isError'] ?? false) {
            throw new ConnectorRequestException('The tool reported an error: '.mb_substr($text !== '' ? $text : 'no details', 0, 500), 'TOOL_ERROR');
        }

        return array_filter([
            'ok' => true,
            'text' => mb_substr($text, 0, 65536),
            'structured' => $result['structuredContent'] ?? null,
            'content_types' => collect($result['content'] ?? [])->pluck('type')->unique()->values()->all(),
        ], fn ($value) => $value !== null);
    }

    public function capabilities(): array
    {
        return ['connection.test', 'resource.list', 'ai.tool', 'actions.execute'];
    }

    /**
     * Opens an MCP session: initialize, then the initialized notification.
     *
     * @return array{session_id: ?string, protocol_version: string, server: array<string, mixed>}
     */
    private function initialize(Connection $connection): array
    {
        $session = ['session_id' => null, 'protocol_version' => self::PROTOCOL_VERSION, 'server' => []];
        $result = $this->call($connection, $session, 'initialize', [
            'protocolVersion' => self::PROTOCOL_VERSION,
            'capabilities' => new \stdClass,
            'clientInfo' => ['name' => 'PromptBot', 'version' => '1.0.0'],
        ], function (Response $response) use (&$session) {
            $session['session_id'] = $response->header('Mcp-Session-Id') ?: null;
        });

        $session['protocol_version'] = is_string($result['protocolVersion'] ?? null) ? $result['protocolVersion'] : self::PROTOCOL_VERSION;
        $session['server'] = array_intersect_key((array) ($result['serverInfo'] ?? []), array_flip(['name', 'version']));

        $this->post($connection, $session, ['jsonrpc' => '2.0', 'method' => 'notifications/initialized']);

        return $session;
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function listTools(Connection $connection, array $session): array
    {
        $tools = [];
        $cursor = null;

        do {
            $result = $this->call($connection, $session, 'tools/list', $cursor ? ['cursor' => $cursor] : null);
            $tools = [...$tools, ...array_filter((array) ($result['tools'] ?? []), 'is_array')];
            $cursor = is_string($result['nextCursor'] ?? null) && $result['nextCursor'] !== '' ? $result['nextCursor'] : null;
        } while ($cursor && count($tools) < self::MAX_TOOLS);

        return array_slice($tools, 0, self::MAX_TOOLS);
    }

    /**
     * Sends one JSON-RPC request and returns its result.
     *
     * @param  array<string, mixed>|null  $params
     * @return array<string, mixed>
     */
    private function call(Connection $connection, array $session, string $method, ?array $params, ?callable $onResponse = null): array
    {
        $id = ++$this->requestId;
        $message = array_filter(['jsonrpc' => '2.0', 'id' => $id, 'method' => $method, 'params' => $params], fn ($value) => $value !== null);
        $response = $this->post($connection, $session, $message);

        if ($onResponse) {
            $onResponse($response);
        }

        $reply = $this->replyFor($response, $id);

        if (isset($reply['error'])) {
            $error = (array) $reply['error'];

            throw new ConnectorRequestException(
                'The MCP server refused '.$method.': '.mb_substr((string) ($error['message'] ?? 'unknown error'), 0, 300),
                ($error['code'] ?? null) === -32601 ? 'NOT_SUPPORTED' : 'MCP_ERROR',
            );
        }

        return (array) ($reply['result'] ?? []);
    }

    private function post(Connection $connection, array $session, array $message): Response
    {
        $headers = ['Accept' => 'application/json, text/event-stream'];

        if ($session['session_id']) {
            $headers['Mcp-Session-Id'] = $session['session_id'];
        }

        if (($message['method'] ?? null) !== 'initialize') {
            $headers['MCP-Protocol-Version'] = $session['protocol_version'];
        }

        return $this->request($connection, 'POST', $this->serverUrl($connection), [
            'json' => $message,
            'headers' => $headers,
            'max_bytes' => self::MAX_RESPONSE_BYTES,
        ]);
    }

    /**
     * The JSON-RPC reply with this id, from a JSON body or an event stream.
     *
     * @return array<string, mixed>
     */
    private function replyFor(Response $response, int $id): array
    {
        $body = $response->body();
        $messages = [];

        if (str_contains((string) $response->header('Content-Type'), 'text/event-stream')) {
            foreach (preg_split('/\r?\n\r?\n/', $body) as $event) {
                $data = collect(preg_split('/\r?\n/', $event))
                    ->filter(fn (string $line) => str_starts_with($line, 'data:'))
                    ->map(fn (string $line) => ltrim(substr($line, 5)))
                    ->implode("\n");

                if ($data !== '' && is_array($decoded = json_decode($data, true))) {
                    $messages[] = $decoded;
                }
            }
        } elseif (is_array($decoded = json_decode($body, true))) {
            $messages = array_is_list($decoded) ? $decoded : [$decoded];
        }

        foreach ($messages as $message) {
            if (is_array($message) && ($message['id'] ?? null) === $id) {
                return $message;
            }
        }

        throw new ConnectorRequestException('The MCP server sent no reply to the request.', 'MCP_ERROR');
    }

    private function serverUrl(Connection $connection): string
    {
        $url = (string) ($connection->configuration['server_url'] ?? '');

        if ($url === '') {
            throw new ConnectorRequestException('Set the MCP server URL for this connection.', 'INVALID_CONFIGURATION');
        }

        return $url;
    }

    /**
     * From the tool's annotations: read-only tools are low risk, tools that
     * may destroy data are high, everything else medium. People can review
     * each tool before enabling it.
     */
    private function riskLevel(array $tool): ActionRiskLevel
    {
        $annotations = (array) ($tool['annotations'] ?? []);

        return match (true) {
            ($annotations['readOnlyHint'] ?? false) === true => ActionRiskLevel::Low,
            ($annotations['destructiveHint'] ?? false) === true => ActionRiskLevel::High,
            default => ActionRiskLevel::Medium,
        };
    }
}
