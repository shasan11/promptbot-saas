<?php

namespace App\Services\Connections\Connectors;

use App\Enums\Connections\ActionRiskLevel;
use App\Models\Connections\Connection;
use App\Services\Connections\ConnectorRequestException;

/**
 * Notion over its public API with an OAuth access token. The resources are
 * the pages and databases the workspace shared with the integration.
 *
 * Syncing a page reads it and its direct child pages; syncing a database
 * reads its entries. Each page's blocks become plain text (headings, lists,
 * to-dos, quotes, code, tables), which goes to the data source's knowledge
 * base. A page is only read again when its last-edited time changes.
 * Nested blocks (toggles, columns) are read one level deep.
 */
class NotionConnector extends AbstractHttpConnector
{
    private const BASE_URL = 'https://api.notion.com/v1';

    private const NOTION_VERSION = '2022-06-28';

    private const MAX_DISCOVERY_PAGES = 5;

    /** Block pages read for one Notion page (100 blocks each). */
    private const MAX_BLOCK_PAGES = 10;

    private const MAX_CHILD_PAGES = 100;

    public function testConnection(Connection $connection): array
    {
        return $this->testResult(function () use ($connection) {
            $me = $this->call($connection, 'GET', '/users/me');
            $workspace = $me['bot']['workspace_name'] ?? null;
            $this->rememberAccount($connection, $workspace ?? $me['name'] ?? null, $me['id'] ?? null);

            return 'Connected to Notion'.($workspace ? " workspace {$workspace}." : '.');
        });
    }

    public function discoverResources(Connection $connection): array
    {
        $this->registerActions($connection, [[
            'key' => 'search_pages',
            'name' => 'Search pages',
            'description' => 'Find Notion pages shared with PromptBot by title. Returns titles and links.',
            'risk' => ActionRiskLevel::Low,
            'input_schema' => [
                'type' => 'object',
                'additionalProperties' => false,
                'required' => ['query'],
                'properties' => [
                    'query' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 200],
                    'limit' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 50],
                ],
            ],
        ]]);

        $resources = [];
        $cursor = null;

        for ($page = 0; $page < self::MAX_DISCOVERY_PAGES; $page++) {
            $json = $this->call($connection, 'POST', '/search', array_filter(['page_size' => 100, 'start_cursor' => $cursor]));

            foreach ($json['results'] ?? [] as $object) {
                if (! in_array($object['object'] ?? null, ['page', 'database'], true)) {
                    continue;
                }

                $resources[] = [
                    'external_id' => (string) $object['id'],
                    'name' => $this->title($object) ?: 'Untitled',
                    'resource_type' => 'document_collection',
                    'path' => $object['url'] ?? null,
                    'metadata' => array_filter(['object' => $object['object'], 'url' => $object['url'] ?? null, 'last_edited_time' => $object['last_edited_time'] ?? null]),
                    'capabilities' => ['resource.read', 'sync.full'],
                ];
            }

            $cursor = ($json['has_more'] ?? false) ? ($json['next_cursor'] ?? null) : null;

            if (! $cursor) {
                break;
            }
        }

        return $resources;
    }

    public function sync(Connection $connection, ?int $dataSourceId = null): array
    {
        $resource = $this->dataSourceResource($connection, $dataSourceId);
        $id = $resource?->external_id;

        if (! is_string($id) || ! preg_match('/^[A-Za-z0-9-]{32,36}$/', $id)) {
            throw new ConnectorRequestException('Choose a Notion page or database for this data source.', 'INVALID_CONFIGURATION');
        }

        $requests = 0;
        [$pages, $complete] = ($resource->metadata['object'] ?? 'page') === 'database'
            ? $this->databasePages($connection, $id, $requests)
            : $this->pageAndChildren($connection, $id, $requests);

        $previous = $this->previousHashes($dataSourceId);
        $items = [];
        $documents = [];
        $bytes = 0;

        foreach ($pages as $page) {
            $pageId = (string) $page['id'];
            $hash = hash('sha256', $pageId.'|'.($page['last_edited_time'] ?? ''));
            $title = $this->title($page) ?: 'Untitled';
            $items[] = ['external_id' => $pageId, 'hash' => $hash, 'metadata' => ['title' => $title, 'last_edited_time' => $page['last_edited_time'] ?? null]];

            if (($previous[$pageId] ?? null) === $hash) {
                continue;
            }

            $text = $this->pageText($connection, $pageId, $requests);
            $bytes += strlen($text);
            $documents[] = ['external_id' => $pageId, 'title' => $title, 'text' => "# {$title}\n\n{$text}", 'url' => $page['url'] ?? null];
        }

        return $this->syncResult($dataSourceId, $items, $documents, null, $requests, $bytes, $complete);
    }

    public function executeAction(Connection $connection, string $actionKey, array $input = []): array
    {
        if ($actionKey !== 'search_pages') {
            $this->unknownAction($actionKey);
        }

        $json = $this->call($connection, 'POST', '/search', [
            'query' => (string) ($input['query'] ?? ''),
            'filter' => ['property' => 'object', 'value' => 'page'],
            'page_size' => (int) ($input['limit'] ?? 10),
        ]);

        return [
            'ok' => true,
            'data' => [
                'pages' => array_map(fn (array $page) => [
                    'id' => $page['id'],
                    'title' => $this->title($page) ?: 'Untitled',
                    'url' => $page['url'] ?? null,
                    'last_edited_at' => $page['last_edited_time'] ?? null,
                ], $json['results'] ?? []),
            ],
        ];
    }

    public function capabilities(): array
    {
        return ['connection.test', 'resource.list', 'resource.read', 'resource.search', 'sync.full', 'actions.execute'];
    }

    protected function providerName(Connection $connection): string
    {
        return 'Notion';
    }

    /**
     * The page and the pages directly under it.
     *
     * @return array{0: array<int, array>, 1: bool}
     */
    private function pageAndChildren(Connection $connection, string $id, int &$requests): array
    {
        $pages = [$this->call($connection, 'GET', '/pages/'.$id)];
        $requests++;
        $childIds = [];

        foreach ($this->blocks($connection, $id, $requests) as $block) {
            if (($block['type'] ?? null) === 'child_page') {
                $childIds[] = (string) $block['id'];
            }
        }

        foreach (array_slice($childIds, 0, self::MAX_CHILD_PAGES) as $childId) {
            $pages[] = $this->call($connection, 'GET', '/pages/'.$childId);
            $requests++;
        }

        return [$pages, count($childIds) <= self::MAX_CHILD_PAGES];
    }

    /**
     * @return array{0: array<int, array>, 1: bool}
     */
    private function databasePages(Connection $connection, string $id, int &$requests): array
    {
        $pages = [];
        $cursor = null;

        do {
            $json = $this->call($connection, 'POST', '/databases/'.$id.'/query', array_filter(['page_size' => 100, 'start_cursor' => $cursor]));
            $requests++;
            array_push($pages, ...($json['results'] ?? []));
            $cursor = ($json['has_more'] ?? false) ? ($json['next_cursor'] ?? null) : null;
        } while ($cursor && count($pages) < self::MAX_SYNC_DOCUMENTS);

        return [array_slice($pages, 0, self::MAX_SYNC_DOCUMENTS), $cursor === null && count($pages) <= self::MAX_SYNC_DOCUMENTS];
    }

    /**
     * @return array<int, array>
     */
    private function blocks(Connection $connection, string $blockId, int &$requests, int $maxPages = self::MAX_BLOCK_PAGES): array
    {
        $blocks = [];
        $cursor = null;

        for ($page = 0; $page < $maxPages; $page++) {
            $json = $this->call($connection, 'GET', '/blocks/'.$blockId.'/children', array_filter(['page_size' => 100, 'start_cursor' => $cursor]));
            $requests++;
            array_push($blocks, ...($json['results'] ?? []));
            $cursor = ($json['has_more'] ?? false) ? ($json['next_cursor'] ?? null) : null;

            if (! $cursor) {
                break;
            }
        }

        return $blocks;
    }

    private function pageText(Connection $connection, string $pageId, int &$requests): string
    {
        $lines = [];

        foreach ($this->blocks($connection, $pageId, $requests) as $block) {
            $line = $this->blockText($block);

            if ($line !== null) {
                $lines[] = $line;
            }

            // One level of nested content (toggles, columns, table rows),
            // but not child pages: those are their own documents.
            if (($block['has_children'] ?? false) && ! in_array($block['type'] ?? null, ['child_page', 'child_database'], true)) {
                foreach ($this->blocks($connection, (string) $block['id'], $requests, 1) as $child) {
                    $childLine = $this->blockText($child);

                    if ($childLine !== null) {
                        $lines[] = '  '.$childLine;
                    }
                }
            }
        }

        return trim(implode("\n", $lines));
    }

    private function blockText(array $block): ?string
    {
        $type = (string) ($block['type'] ?? '');
        $data = $block[$type] ?? [];

        if ($type === 'table_row') {
            return '| '.implode(' | ', array_map(fn ($cell) => $this->plain((array) $cell), $data['cells'] ?? [])).' |';
        }

        if ($type === 'child_page') {
            return '## '.($data['title'] ?? 'Untitled');
        }

        if (! isset($data['rich_text'])) {
            return null;
        }

        $text = $this->plain($data['rich_text']);

        return match ($type) {
            'heading_1' => "# {$text}",
            'heading_2' => "## {$text}",
            'heading_3' => "### {$text}",
            'bulleted_list_item', 'toggle' => "- {$text}",
            'numbered_list_item' => "1. {$text}",
            'to_do' => (($data['checked'] ?? false) ? '- [x] ' : '- [ ] ').$text,
            'quote', 'callout' => "> {$text}",
            'code' => "```\n{$text}\n```",
            default => $text,
        };
    }

    private function plain(array $richText): string
    {
        return implode('', array_map(fn ($part) => (string) ($part['plain_text'] ?? ''), $richText));
    }

    /**
     * A page's title (its title property) or a database's title.
     */
    private function title(array $object): string
    {
        if (isset($object['title']) && is_array($object['title'])) {
            return trim($this->plain($object['title']));
        }

        foreach ((array) ($object['properties'] ?? []) as $property) {
            if (($property['type'] ?? null) === 'title') {
                return trim($this->plain((array) ($property['title'] ?? [])));
            }
        }

        return '';
    }

    /**
     * @return array<string, mixed>
     */
    private function call(Connection $connection, string $method, string $path, array $data = []): array
    {
        $options = ['headers' => ['Notion-Version' => self::NOTION_VERSION]];

        if ($method === 'GET') {
            $options['query'] = $data;
        } else {
            $options['json'] = (object) $data;
        }

        $json = $this->request($connection, $method, self::BASE_URL.$path, $options)->json();

        if (! is_array($json)) {
            throw new ConnectorRequestException('Notion sent a response PromptBot could not read.', 'SCHEMA_CHANGED');
        }

        return $json;
    }
}
