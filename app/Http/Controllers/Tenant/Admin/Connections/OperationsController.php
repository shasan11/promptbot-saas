<?php

namespace App\Http\Controllers\Tenant\Admin\Connections;

use App\Http\Controllers\Controller;
use App\Enums\Connections\ConnectionHealth;
use App\Http\Requests\Tenant\Connections\ConnectionSettingsRequest;
use App\Enums\Connections\SyncStatus;
use App\Models\Connections\Connection;
use App\Models\Connections\ConnectionCredential;
use App\Models\Connections\ConnectionLog;
use App\Models\Connections\SyncRun;
use App\Models\Connections\WebhookEndpoint;
use App\Models\Connections\WebhookEvent;
use App\Services\Connections\ConnectionResourcePermissionService;
use App\Services\Connections\ConnectionSettingsService;
use App\Services\Connections\ConnectionVisibilityService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class OperationsController extends Controller
{
    public function api(Request $request): Response
    {
        abort_unless($request->user('tenant')?->can('connections.api.view'), 403);

        return Inertia::render('Tenant/Admin/Connections/API/Index', [
            'connections' => $this->visibleConnections($request)
                ->with([
                    'integration:id,name,key,provider,capabilities',
                    'apiOperations' => fn ($query) => $query->latest(),
                ])
                ->where('connection_type', 'api')
                ->latest()
                ->paginate(15),
            'riskLevels' => ['low', 'medium', 'high', 'critical'],
            'methods' => ['GET', 'POST', 'PUT', 'PATCH', 'DELETE'],
        ]);
    }

    public function databases(Request $request, ConnectionResourcePermissionService $resourcePermissions, ConnectionSettingsService $settings): Response
    {
        abort_unless($request->user('tenant')?->can('connections.databases.view'), 403);

        return Inertia::render('Tenant/Admin/Connections/Databases/Index', [
            'readOnlyDefault' => (bool) $settings->value('database_read_only_default'),
            'connections' => $this->visibleConnections($request)
                ->with([
                    'integration:id,name,key,provider,capabilities',
                    // Eager-load closures receive the relation, so pass its Eloquent builder.
                    'dataSources' => fn ($relation) => $resourcePermissions
                        ->applyDataSourceViewScope(
                            $relation->getQuery()
                                ->with('databaseConfig')
                                ->whereIn('resource_type', ['database_table', 'database_view'])
                                ->latest(),
                            $request->user('tenant'),
                        ),
                ])
                ->where('connection_type', 'database')
                ->latest()
                ->paginate(15),
        ]);
    }

    public function webhooks(Request $request): Response
    {
        abort_unless($request->user('tenant')?->can('connections.webhooks.view'), 403);

        return Inertia::render('Tenant/Admin/Connections/Webhooks/Index', [
            'endpoints' => $this->visibleRelated(WebhookEndpoint::query(), $request)->withCount('events')->latest()->paginate(15),
            'events' => $this->visibleRelated(WebhookEvent::query(), $request)->with(['endpoint:id,name,provider', 'attempts' => fn ($query) => $query->latest('attempted_at')->limit(3)])->latest('received_at')->limit(10)->get(),
        ]);
    }

    public function mcp(Request $request): Response
    {
        abort_unless($request->user('tenant')?->can('connections.mcp.view'), 403);

        return Inertia::render('Tenant/Admin/Connections/MCP/Index', [
            'connections' => $this->visibleConnections($request)
                ->with([
                    'integration:id,name,key,provider,capabilities',
                    'mcpTools' => fn ($query) => $query->orderByDesc('enabled_for_ai')->orderBy('risk_level')->orderBy('name'),
                    'resources' => fn ($query) => $query->latest('discovered_at')->limit(8),
                ])
                ->withCount([
                    'mcpTools',
                    'mcpTools as enabled_mcp_tools_count' => fn ($query) => $query->where(function ($query): void {
                        $query->where('enabled_for_ai', true)->orWhere('enabled_for_workflows', true);
                    }),
                    'resources',
                ])
                ->where('connection_type', 'mcp_server')
                ->latest()
                ->paginate(15),
            'riskLevels' => ['low', 'medium', 'high', 'critical'],
        ]);
    }

    public function syncJobs(Request $request): Response
    {
        abort_unless($request->user('tenant')?->can('connections.sync.view'), 403);

        return Inertia::render('Tenant/Admin/Connections/SyncJobs/Index', [
            'syncRuns' => $this->visibleRelated(SyncRun::query(), $request)->with(['connection.integration:id,name,key', 'dataSource:id,name'])->latest()->paginate(15),
        ]);
    }

    public function logs(Request $request): Response
    {
        abort_unless($request->user('tenant')?->can('connections.logs.view'), 403);

        $query = $this->visibleRelated(ConnectionLog::query(), $request)
            ->with('connection.integration:id,name,key')
            ->when($request->integer('connection'), fn ($query, int $connectionId) => $query->where('connection_id', $connectionId))
            ->latest('created_at');

        return Inertia::render('Tenant/Admin/Connections/Logs/Index', [
            'logs' => $query->paginate(20)->withQueryString(),
            'filters' => $request->only('connection'),
        ]);
    }

    public function failed(Request $request): Response
    {
        abort_unless($request->user('tenant')?->can('connections.view'), 403);

        $failedSyncStatuses = [
            SyncStatus::Failed->value,
            SyncStatus::CompletedWithErrors->value,
            SyncStatus::RateLimited->value,
            SyncStatus::WaitingForAuth->value,
        ];

        return Inertia::render('Tenant/Admin/Connections/Failed/Index', [
            'connections' => $this->visibleConnections($request)
                ->with([
                    'integration:id,name,key,provider',
                    'latestFailedSyncRun',
                    'latestSuccessfulSyncRun',
                ])
                ->withCount([
                    'syncRuns as failed_sync_runs_count' => fn ($query) => $query->whereIn('status', $failedSyncStatuses),
                ])
                ->whereIn('health_status', [
                    ConnectionHealth::NeedsAttention->value,
                    ConnectionHealth::AuthenticationExpired->value,
                    ConnectionHealth::RateLimited->value,
                    ConnectionHealth::Error->value,
                ])
                ->latest('last_error_at')
                ->paginate(15),
        ]);
    }

    public function credentials(Request $request): Response
    {
        abort_unless($request->user('tenant')?->can('connections.credentials.view'), 403);

        return Inertia::render('Tenant/Admin/Connections/Credentials/Index', [
            'credentials' => $this->visibleRelated(ConnectionCredential::query(), $request)->with('connection.integration:id,name,key,provider')->latest()->paginate(15),
        ]);
    }

    public function settings(Request $request, ConnectionSettingsService $settings): Response
    {
        abort_unless($request->user('tenant')?->can('connections.settings.manage'), 403);

        return Inertia::render('Tenant/Admin/Connections/Settings/Index', [
            'settings' => $settings->current(),
            'pendingLiveConnectors' => ConnectionSettingsService::PENDING_LIVE_CONNECTORS,
            'lockedOn' => ConnectionSettingsService::LOCKED_ON,
            'options' => [
                'syncIntervals' => ['manual', 'hourly', 'every_6_hours', 'daily', 'weekly'],
                'visibility' => ['workspace', 'owner_only'],
                'aiToolModes' => ['disabled', 'read_only', 'approval_required'],
                'loggingLevels' => ['minimal', 'standard', 'verbose'],
            ],
        ]);
    }

    public function updateSettings(ConnectionSettingsRequest $request, ConnectionSettingsService $settings): RedirectResponse
    {
        $settings->update($request->validated(), $request->user('tenant'));

        return back()->with('status', 'Connection settings saved.');
    }

    private function visibleConnections(Request $request): Builder
    {
        return app(ConnectionVisibilityService::class)->applyScope(Connection::query(), $request->user('tenant'));
    }

    private function visibleRelated(Builder $query, Request $request): Builder
    {
        return app(ConnectionVisibilityService::class)->applyRelatedScope($query, $request->user('tenant'));
    }

    private function connectionsByType(Request $request, string $permission, string $type, string $component): Response
    {
        abort_unless($request->user('tenant')?->can($permission), 403);

        return Inertia::render($component, [
            'connections' => $this->visibleConnections($request)->with('integration:id,name,key,provider,capabilities')->where('connection_type', $type)->latest()->paginate(15),
        ]);
    }
}
