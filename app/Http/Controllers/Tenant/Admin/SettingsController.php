<?php

namespace App\Http\Controllers\Tenant\Admin;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The Settings home: one page the sidebar's Settings entry opens, with every
 * settings area as a tab. The pages behind each tab keep their own routes and
 * permission checks; this page only needs the user to be able to reach one.
 */
class SettingsController extends Controller
{
    /** Any one of these makes at least one Settings tab visible. */
    public const PERMISSIONS = [
        'workspace.view', 'users.view', 'invitations.view', 'teams.view', 'departments.view', 'roles.view',
        'operations.view', 'governance.view', 'connections.view', 'connections.catalog.view',
        'connections.data_sources.view', 'connections.api.view', 'connections.databases.view',
        'connections.mcp.view', 'connections.webhooks.view', 'connections.sync.view', 'connections.logs.view',
        'connections.credentials.view', 'connections.permissions.manage', 'connections.settings.manage',
    ];

    public function index(Request $request): Response
    {
        abort_unless($request->user('tenant')->canAny(self::PERMISSIONS), 403);

        return Inertia::render('Tenant/Admin/Settings/Index');
    }
}
