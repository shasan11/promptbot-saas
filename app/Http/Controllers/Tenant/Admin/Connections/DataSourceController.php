<?php

namespace App\Http\Controllers\Tenant\Admin\Connections;

use App\Http\Controllers\Controller;
use App\Enums\Connections\SyncMode;
use App\Jobs\Connections\RunConnectionSyncJob;
use App\Models\Connections\Connection;
use App\Models\Connections\ConnectionResource;
use App\Models\Connections\DataSource;
use App\Services\Connections\ConnectionAuditService;
use App\Services\Connections\ConnectionResourcePermissionService;
use App\Services\Connections\ConnectionVisibilityService;
use App\Services\Connections\DataSourceScheduleService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class DataSourceController extends Controller
{
    public function index(Request $request, ConnectionResourcePermissionService $resourcePermissions, ConnectionVisibilityService $visibility): Response
    {
        abort_unless($request->user('tenant')?->can('connections.data_sources.view'), 403);

        $query = $visibility->applyRelatedScope(DataSource::query(), $request->user('tenant'))
            ->with(['connection.integration:id,name,key,provider'])
            ->latest();

        $resourcePermissions->applyDataSourceViewScope($query, $request->user('tenant'));

        foreach (['status', 'resource_type', 'sync_mode'] as $filter) {
            if ($value = $request->string($filter)->toString()) {
                $query->where($filter, $value);
            }
        }

        return Inertia::render('Tenant/Admin/Connections/DataSources/Index', [
            'dataSources' => $query->paginate(15)->withQueryString(),
            'filters' => $request->only(['status', 'resource_type', 'sync_mode']),
        ]);
    }

    public function sync(Request $request, DataSource $dataSource): RedirectResponse
    {
        abort_unless($request->user('tenant')?->can('connections.data_sources.sync'), 403);

        RunConnectionSyncJob::dispatch($dataSource->connection_id, $dataSource->id, $request->user('tenant')?->id);

        return back()->with('status', 'Data source sync queued.');
    }

    /**
     * Turns a discovered resource (a Drive folder, a Notion page, a table...)
     * into a data source that can be synced. The resource is marked selected,
     * and if nobody has set its permissions yet the workspace may view and
     * sync it; the Permissions page can narrow that.
     */
    public function store(Request $request, ConnectionResource $resource, ConnectionVisibilityService $visibility, ConnectionAuditService $audit): RedirectResponse
    {
        $actor = $request->user('tenant');
        abort_unless($actor?->can('connections.data_sources.create'), 403);
        abort_unless($visibility->applyScope(Connection::query(), $actor)->whereKey($resource->connection_id)->exists(), 404);

        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'usage' => ['required', 'array', 'min:1'],
            'usage.*' => ['string', Rule::in(['knowledge_base', 'ai_agent_tool', 'workflow_automation', 'search', 'analytics'])],
            'sync_schedule' => ['required', Rule::in(['manual', ...array_keys(DataSourceScheduleService::INTERVALS)])],
            'knowledge_base_id' => [Rule::requiredIf(fn () => in_array('knowledge_base', (array) $request->input('usage'), true)), 'nullable', 'integer', 'exists:knowledge_bases,id'],
        ]);

        $dataSource = DB::transaction(function () use ($resource, $data, $actor) {
            $resource->forceFill(['selected_at' => $resource->selected_at ?? now()])->save();

            if (! $resource->permissions()->exists()) {
                $resource->permissions()->create([
                    'tenant_id' => tenant('id'),
                    'subject_type' => 'workspace',
                    'subject_id' => null,
                    'capabilities' => ['resources.view', 'resources.sync'],
                ]);
            }

            return DataSource::create([
                'tenant_id' => tenant('id'),
                'connection_id' => $resource->connection_id,
                'connection_resource_id' => $resource->id,
                'name' => $data['name'],
                'resource_type' => $resource->resource_type,
                'usage' => $data['usage'],
                'configuration' => array_filter(['knowledge_base_id' => $data['knowledge_base_id'] ?? null]),
                'status' => 'active',
                'sync_mode' => $data['sync_schedule'] === 'manual' ? SyncMode::Manual : SyncMode::Scheduled,
                'sync_schedule' => $data['sync_schedule'],
                'created_by' => $actor?->id,
            ]);
        });

        $audit->record('data_source.created', $resource->connection, $actor, message: 'Data source created.', context: [
            'resource' => $resource->external_id,
            'usage' => $data['usage'],
            'sync_schedule' => $data['sync_schedule'],
            'knowledge_base_id' => $data['knowledge_base_id'] ?? null,
        ], dataSource: $dataSource);

        return back()->with('status', 'Data source created.');
    }
}
