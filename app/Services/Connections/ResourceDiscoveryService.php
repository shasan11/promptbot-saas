<?php

namespace App\Services\Connections;

use App\Enums\Connections\DataClassification;
use App\Models\Connections\Connection;
use App\Models\User;
use Throwable;

class ResourceDiscoveryService
{
    public function __construct(
        private readonly ConnectorManager $connectors,
        private readonly ConnectionAuditService $audit,
    ) {}

    /**
     * Runs in a queued job, so a failure is recorded on the connection and in
     * its log, where the user can see it. A missing connector is not retried.
     */
    public function discover(Connection $connection, ?User $actor = null): int
    {
        try {
            $resources = $this->connectors->for($connection)->discoverResources($connection);
        } catch (Throwable $exception) {
            $unavailable = $exception instanceof ConnectorUnavailableException;

            $connection->forceFill([
                'last_error_at' => now(),
                'last_error_code' => $unavailable ? ConnectorUnavailableException::CODE : 'DISCOVERY_FAILED',
                'last_error_message' => $exception->getMessage(),
            ])->save();
            $this->audit->record('resources.discovery_failed', $connection, $actor, 'failed', $exception->getMessage(), level: 'warning');

            if ($unavailable) {
                return 0;
            }

            throw $exception;
        }

        foreach ($resources as $resource) {
            $connection->resources()->updateOrCreate(
                ['external_id' => $resource['external_id']],
                [
                    'tenant_id' => tenant('id'),
                    'name' => $resource['name'],
                    'resource_type' => $resource['resource_type'],
                    'parent_external_id' => $resource['parent_external_id'] ?? null,
                    'path' => $resource['path'] ?? null,
                    'metadata' => $resource['metadata'] ?? [],
                    'capabilities' => $resource['capabilities'] ?? [],
                    'data_classification' => $resource['data_classification'] ?? DataClassification::Internal,
                    'status' => 'available',
                    'discovered_at' => now(),
                ]
            );
        }

        $this->audit->record('resources.discovered', $connection, $actor, message: count($resources).' resources discovered.');

        return count($resources);
    }
}
