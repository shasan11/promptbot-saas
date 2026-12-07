<?php

namespace App\Services\Connections\Connectors;

use App\Enums\Connections\ActionRiskLevel;
use App\Enums\Connections\AuthenticationType;
use App\Models\Connections\Connection;
use App\Models\Connections\DataSource;
use App\Services\Connections\ConnectorRequestException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Carbon;

/**
 * HubSpot CRM over the v3 API, with an OAuth token or a private app token
 * (stored as the API key and sent as a bearer token).
 *
 * The resources are the CRM object types (contacts, companies, deals,
 * tickets). A sync reads records changed since the previous sync, oldest
 * first, up to 500 at a time, so a large CRM catches up over several syncs.
 * Records are recorded on the sync for search and workflows; they are not
 * put into knowledge bases.
 */
class HubSpotConnector extends AbstractHttpConnector
{
    private const BASE_URL = 'https://api.hubapi.com';

    /** Properties read for each object type, and the property that holds the last change. */
    private const OBJECTS = [
        'contacts' => ['name' => 'Contacts', 'modified' => 'lastmodifieddate', 'properties' => ['firstname', 'lastname', 'email', 'phone', 'company', 'jobtitle', 'lifecyclestage']],
        'companies' => ['name' => 'Companies', 'modified' => 'hs_lastmodifieddate', 'properties' => ['name', 'domain', 'industry', 'city', 'country', 'numberofemployees']],
        'deals' => ['name' => 'Deals', 'modified' => 'hs_lastmodifieddate', 'properties' => ['dealname', 'amount', 'dealstage', 'pipeline', 'closedate']],
        'tickets' => ['name' => 'Tickets', 'modified' => 'hs_lastmodifieddate', 'properties' => ['subject', 'content', 'hs_pipeline_stage', 'hs_ticket_priority']],
    ];

    /** HubSpot's association type IDs from a note to each object. */
    private const NOTE_ASSOCIATIONS = ['contact_id' => 202, 'company_id' => 190, 'deal_id' => 214, 'ticket_id' => 228];

    private const SEARCH_PAGE_SIZE = 100;

    public function testConnection(Connection $connection): array
    {
        return $this->testResult(function () use ($connection) {
            $this->request($connection, 'GET', self::BASE_URL.'/crm/v3/objects/contacts', ['query' => ['limit' => 1]]);

            return 'Connected to HubSpot; contacts can be read.';
        });
    }

    public function discoverResources(Connection $connection): array
    {
        $idProperty = ['type' => 'string', 'pattern' => '^[0-9]{1,20}$'];

        $this->registerActions($connection, [
            [
                'key' => 'search_contacts',
                'name' => 'Search contacts',
                'description' => 'Find HubSpot contacts by name, email, phone or company.',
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
            ],
            [
                'key' => 'create_note',
                'name' => 'Create note',
                'description' => 'Add a note to a HubSpot contact, company, deal or ticket.',
                'risk' => ActionRiskLevel::Medium,
                'input_schema' => [
                    'type' => 'object',
                    'additionalProperties' => false,
                    'required' => ['body'],
                    'properties' => [
                        'body' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 8000],
                        'contact_id' => $idProperty,
                        'company_id' => $idProperty,
                        'deal_id' => $idProperty,
                        'ticket_id' => $idProperty,
                    ],
                ],
            ],
            [
                'key' => 'update_contact',
                'name' => 'Update contact',
                'description' => 'Change properties of one HubSpot contact.',
                'risk' => ActionRiskLevel::Medium,
                'approval' => true,
                'input_schema' => [
                    'type' => 'object',
                    'additionalProperties' => false,
                    'required' => ['contact_id', 'properties'],
                    'properties' => [
                        'contact_id' => $idProperty,
                        'properties' => ['type' => 'object', 'minProperties' => 1, 'maxProperties' => 20],
                    ],
                ],
            ],
        ]);

        return collect(self::OBJECTS)->map(fn (array $object, string $type) => [
            'external_id' => $type,
            'name' => $object['name'],
            'resource_type' => 'crm_object',
            'path' => "/crm/v3/objects/{$type}",
            'metadata' => ['object_type' => $type, 'properties' => $object['properties']],
            'capabilities' => ['resource.read', 'sync.incremental'],
        ])->values()->all();
    }

    /**
     * The cursor is the last-modified time (milliseconds) of the newest
     * record read so far.
     */
    public function sync(Connection $connection, ?int $dataSourceId = null): array
    {
        $type = $this->dataSourceResource($connection, $dataSourceId)?->external_id;

        if (! is_string($type) || ! isset(self::OBJECTS[$type])) {
            throw new ConnectorRequestException('Choose a HubSpot object type (contacts, companies, deals or tickets) for this data source.', 'INVALID_CONFIGURATION');
        }

        $object = self::OBJECTS[$type];
        $since = DataSource::query()->find($dataSourceId)?->last_cursor;
        $since = is_numeric($since) ? (string) $since : '0';
        $records = [];
        $after = null;
        $requests = 0;
        $bytes = 0;

        do {
            $response = $this->request($connection, 'POST', self::BASE_URL."/crm/v3/objects/{$type}/search", ['json' => array_filter([
                // GTE, not GT: records changed in the same millisecond as the
                // cursor are read again and skipped as unchanged.
                'filterGroups' => [['filters' => [['propertyName' => $object['modified'], 'operator' => 'GTE', 'value' => $since]]]],
                'sorts' => [['propertyName' => $object['modified'], 'direction' => 'ASCENDING']],
                'properties' => [...$object['properties'], $object['modified']],
                'limit' => self::SEARCH_PAGE_SIZE,
                'after' => $after,
            ])]);
            $requests++;
            $bytes += strlen($response->body());
            $json = (array) $response->json();
            array_push($records, ...($json['results'] ?? []));
            $after = $json['paging']['next']['after'] ?? null;
        } while ($after && count($records) < self::MAX_SYNC_DOCUMENTS);

        $cursor = $since;
        $items = [];

        foreach (array_slice($records, 0, self::MAX_SYNC_DOCUMENTS) as $record) {
            $properties = (array) ($record['properties'] ?? []);
            $modified = $properties[$object['modified']] ?? $record['updatedAt'] ?? null;
            $modifiedMs = match (true) {
                is_numeric($modified) => (string) $modified,
                is_string($modified) && $modified !== '' => (string) Carbon::parse($modified)->getTimestampMs(),
                default => null,
            };

            if ($modifiedMs !== null && (int) $modifiedMs > (int) $cursor) {
                $cursor = $modifiedMs;
            }

            $items[] = [
                'external_id' => (string) $record['id'],
                'hash' => hash('sha256', json_encode($properties)),
                'metadata' => array_filter($properties, fn ($value) => $value !== null),
            ];
        }

        // Incremental: unchanged records are not listed, so deletions cannot be seen.
        return $this->syncResult($dataSourceId, $items, [], $cursor, $requests, $bytes, false);
    }

    public function executeAction(Connection $connection, string $actionKey, array $input = []): array
    {
        return match ($actionKey) {
            'search_contacts' => $this->searchContacts($connection, $input),
            'create_note' => $this->createNote($connection, $input),
            'update_contact' => $this->updateContact($connection, $input),
            default => $this->unknownAction($actionKey),
        };
    }

    public function capabilities(): array
    {
        return ['connection.test', 'resource.list', 'resource.read', 'resource.search', 'resource.create', 'resource.update', 'sync.incremental', 'actions.execute'];
    }

    protected function providerName(Connection $connection): string
    {
        return 'HubSpot';
    }

    protected function authenticate(PendingRequest $request, Connection $connection): PendingRequest
    {
        // A private app token is entered as the API key.
        if ($connection->auth_type === AuthenticationType::ApiKey) {
            return $request->withToken((string) ($this->credentials($connection)['api_key'] ?? ''));
        }

        return parent::authenticate($request, $connection);
    }

    private function searchContacts(Connection $connection, array $input): array
    {
        $json = (array) $this->request($connection, 'POST', self::BASE_URL.'/crm/v3/objects/contacts/search', ['json' => [
            'query' => (string) $input['query'],
            'properties' => self::OBJECTS['contacts']['properties'],
            'limit' => (int) ($input['limit'] ?? 10),
        ]])->json();

        return [
            'ok' => true,
            'data' => [
                'total' => $json['total'] ?? 0,
                'contacts' => array_map(fn (array $contact) => ['id' => $contact['id'], ...((array) ($contact['properties'] ?? []))], $json['results'] ?? []),
            ],
        ];
    }

    private function createNote(Connection $connection, array $input): array
    {
        $associations = [];

        foreach (self::NOTE_ASSOCIATIONS as $field => $typeId) {
            if (filled($input[$field] ?? null)) {
                $associations[] = [
                    'to' => ['id' => (string) $input[$field]],
                    'types' => [['associationCategory' => 'HUBSPOT_DEFINED', 'associationTypeId' => $typeId]],
                ];
            }
        }

        if ($associations === []) {
            throw new ConnectorRequestException('Give the contact, company, deal or ticket the note belongs to.', 'VALIDATION_ERROR');
        }

        $response = $this->request($connection, 'POST', self::BASE_URL.'/crm/v3/objects/notes', ['json' => [
            'properties' => ['hs_note_body' => (string) $input['body'], 'hs_timestamp' => now()->toIso8601ZuluString('millisecond')],
            'associations' => $associations,
        ]]);

        return ['ok' => true, 'http_status' => $response->status(), 'data' => ['id' => $response->json('id')]];
    }

    private function updateContact(Connection $connection, array $input): array
    {
        $properties = collect((array) $input['properties'])
            ->filter(fn ($value, $name) => is_string($name) && preg_match('/^[a-z0-9_]{1,100}$/', $name) && (is_scalar($value) || $value === null))
            ->all();

        if ($properties === []) {
            throw new ConnectorRequestException('Give at least one contact property to change, by its HubSpot internal name.', 'VALIDATION_ERROR');
        }

        $response = $this->request($connection, 'PATCH', self::BASE_URL.'/crm/v3/objects/contacts/'.rawurlencode((string) $input['contact_id']), ['json' => ['properties' => $properties]]);

        return ['ok' => true, 'http_status' => $response->status(), 'data' => ['id' => $response->json('id'), 'updated' => array_keys($properties)]];
    }
}
