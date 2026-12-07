<?php

namespace App\Services\Connections\Connectors;

use App\Enums\Connections\ActionRiskLevel;
use App\Models\Connections\Connection;
use App\Services\Connections\ConnectorRequestException;

/**
 * Google Drive over the Drive v3 API with an OAuth access token.
 *
 * Folders are the resources. Syncing a folder reads the files directly in
 * it: Google Docs and Slides are exported as plain text, Sheets as CSV (the
 * first sheet), and plain-text files are downloaded. Each file's text goes
 * to the data source's knowledge base. A file is only downloaded again when
 * its modified time or checksum changes. Other file types (PDF, images,
 * Office files) are listed but not read yet.
 */
class GoogleDriveConnector extends AbstractHttpConnector
{
    private const BASE_URL = 'https://www.googleapis.com/drive/v3';

    private const FOLDER_MIME = 'application/vnd.google-apps.folder';

    /** Google file types and the format they are exported in. */
    private const EXPORTS = [
        'application/vnd.google-apps.document' => 'text/plain',
        'application/vnd.google-apps.presentation' => 'text/plain',
        'application/vnd.google-apps.spreadsheet' => 'text/csv',
    ];

    /** Uploaded files read as they are. */
    private const TEXT_MIMES = ['text/plain', 'text/markdown', 'text/csv', 'text/html', 'application/json', 'text/x-markdown'];

    private const MAX_DISCOVERY_PAGES = 5;

    public function testConnection(Connection $connection): array
    {
        return $this->testResult(function () use ($connection) {
            $about = $this->get($connection, '/about', ['fields' => 'user(displayName,emailAddress,permissionId)'])['user'] ?? [];
            $this->rememberAccount($connection, $about['displayName'] ?? $about['emailAddress'] ?? null, $about['permissionId'] ?? null);

            return 'Connected to Google Drive'.(isset($about['displayName']) ? " as {$about['displayName']}." : '.');
        });
    }

    /**
     * "My Drive" plus every folder the account can see, up to 1,000.
     */
    public function discoverResources(Connection $connection): array
    {
        $this->registerActions($connection, [[
            'key' => 'search_files',
            'name' => 'Search files',
            'description' => 'Find Google Drive files by name or content. Returns names, types and links, not file contents.',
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

        $resources = [[
            'external_id' => 'root',
            'name' => 'My Drive',
            'resource_type' => 'folder',
            'path' => '/',
            'metadata' => ['mime_type' => self::FOLDER_MIME],
            'capabilities' => ['resource.read', 'sync.full'],
        ]];
        $pageToken = null;

        for ($page = 0; $page < self::MAX_DISCOVERY_PAGES; $page++) {
            $json = $this->get($connection, '/files', array_filter([
                'q' => "mimeType = '".self::FOLDER_MIME."' and trashed = false",
                'fields' => 'nextPageToken,files(id,name,modifiedTime,webViewLink,driveId)',
                'pageSize' => 200,
                'orderBy' => 'name',
                'supportsAllDrives' => 'true',
                'includeItemsFromAllDrives' => 'true',
                'pageToken' => $pageToken,
            ]));

            foreach ($json['files'] ?? [] as $folder) {
                $resources[] = [
                    'external_id' => (string) $folder['id'],
                    'name' => (string) ($folder['name'] ?? $folder['id']),
                    'resource_type' => 'folder',
                    'path' => $folder['webViewLink'] ?? null,
                    'metadata' => array_filter(['modified_time' => $folder['modifiedTime'] ?? null, 'drive_id' => $folder['driveId'] ?? null, 'url' => $folder['webViewLink'] ?? null]),
                    'capabilities' => ['resource.read', 'sync.full'],
                ];
            }

            $pageToken = $json['nextPageToken'] ?? null;

            if (! $pageToken) {
                break;
            }
        }

        return $resources;
    }

    public function sync(Connection $connection, ?int $dataSourceId = null): array
    {
        $resource = $this->dataSourceResource($connection, $dataSourceId);
        $folderId = $resource?->external_id;

        if (! is_string($folderId) || ! preg_match('/^[A-Za-z0-9_-]{1,200}$/', $folderId)) {
            throw new ConnectorRequestException('Choose a Google Drive folder for this data source.', 'INVALID_CONFIGURATION');
        }

        $files = [];
        $pageToken = null;
        $requests = 0;
        $complete = true;

        do {
            $json = $this->get($connection, '/files', array_filter([
                'q' => "'{$folderId}' in parents and trashed = false and mimeType != '".self::FOLDER_MIME."'",
                'fields' => 'nextPageToken,files(id,name,mimeType,modifiedTime,md5Checksum,size,webViewLink)',
                'pageSize' => 200,
                'supportsAllDrives' => 'true',
                'includeItemsFromAllDrives' => 'true',
                'pageToken' => $pageToken,
            ]));
            $requests++;
            array_push($files, ...($json['files'] ?? []));
            $pageToken = $json['nextPageToken'] ?? null;

            if (count($files) >= self::MAX_SYNC_DOCUMENTS) {
                $complete = $pageToken === null && count($files) === self::MAX_SYNC_DOCUMENTS;
                $files = array_slice($files, 0, self::MAX_SYNC_DOCUMENTS);
                break;
            }
        } while ($pageToken);

        $previous = $this->previousHashes($dataSourceId);
        $items = [];
        $documents = [];
        $bytes = 0;

        foreach ($files as $file) {
            $id = (string) $file['id'];
            $mime = (string) ($file['mimeType'] ?? '');
            $hash = hash('sha256', $id.'|'.($file['modifiedTime'] ?? '').'|'.($file['md5Checksum'] ?? ''));
            $readable = $this->isReadable($mime, $file);
            $items[] = [
                'external_id' => $id,
                'hash' => $hash,
                'metadata' => array_filter(['name' => $file['name'] ?? null, 'mime_type' => $mime, 'modified_time' => $file['modifiedTime'] ?? null, 'read' => $readable]),
            ];

            if (! $readable || ($previous[$id] ?? null) === $hash) {
                continue;
            }

            $text = $this->fileText($connection, $id, $mime);
            $requests++;
            $bytes += strlen($text);
            $documents[] = [
                'external_id' => $id,
                'title' => (string) ($file['name'] ?? $id),
                'text' => $text,
                'url' => $file['webViewLink'] ?? null,
            ];
        }

        return $this->syncResult($dataSourceId, $items, $documents, null, $requests, $bytes, $complete);
    }

    public function executeAction(Connection $connection, string $actionKey, array $input = []): array
    {
        if ($actionKey !== 'search_files') {
            $this->unknownAction($actionKey);
        }

        $term = str_replace(['\\', "'"], ['\\\\', "\\'"], (string) ($input['query'] ?? ''));
        $json = $this->get($connection, '/files', [
            'q' => "(name contains '{$term}' or fullText contains '{$term}') and trashed = false",
            'fields' => 'files(id,name,mimeType,modifiedTime,webViewLink)',
            'pageSize' => (int) ($input['limit'] ?? 10),
            'supportsAllDrives' => 'true',
            'includeItemsFromAllDrives' => 'true',
        ]);

        return [
            'ok' => true,
            'data' => [
                'files' => array_map(fn (array $file) => [
                    'id' => $file['id'],
                    'name' => $file['name'] ?? null,
                    'type' => $file['mimeType'] ?? null,
                    'modified_at' => $file['modifiedTime'] ?? null,
                    'url' => $file['webViewLink'] ?? null,
                ], $json['files'] ?? []),
            ],
        ];
    }

    public function capabilities(): array
    {
        return ['connection.test', 'resource.list', 'resource.read', 'resource.search', 'sync.full', 'files.download', 'actions.execute'];
    }

    protected function providerName(Connection $connection): string
    {
        return 'Google Drive';
    }

    private function isReadable(string $mime, array $file): bool
    {
        if (isset(self::EXPORTS[$mime])) {
            return true;
        }

        return in_array($mime, self::TEXT_MIMES, true) && (int) ($file['size'] ?? 0) <= self::MAX_DOCUMENT_BYTES;
    }

    private function fileText(Connection $connection, string $id, string $mime): string
    {
        $path = '/files/'.rawurlencode($id);
        $query = isset(self::EXPORTS[$mime])
            ? ['mimeType' => self::EXPORTS[$mime]]
            : ['alt' => 'media', 'supportsAllDrives' => 'true'];

        if (isset(self::EXPORTS[$mime])) {
            $path .= '/export';
        }

        // Exports can be larger than the file; Google caps them at 10 MB.
        $response = $this->request($connection, 'GET', self::BASE_URL.$path, ['query' => $query, 'max_bytes' => 10 * 1024 * 1024]);

        return mb_strcut($response->body(), 0, self::MAX_DOCUMENT_BYTES);
    }

    /**
     * @return array<string, mixed>
     */
    private function get(Connection $connection, string $path, array $query = []): array
    {
        $json = $this->request($connection, 'GET', self::BASE_URL.$path, ['query' => $query])->json();

        if (! is_array($json)) {
            throw new ConnectorRequestException('Google Drive sent a response PromptBot could not read.', 'SCHEMA_CHANGED');
        }

        return $json;
    }
}
