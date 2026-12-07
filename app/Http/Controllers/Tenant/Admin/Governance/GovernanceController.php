<?php

namespace App\Http\Controllers\Tenant\Admin\Governance;

use App\Http\Controllers\Controller;
use App\Models\Customer\Contact;
use App\Models\Governance\PrivacyRequest;
use App\Services\Governance\DataRetentionService;
use App\Services\Governance\PrivacyRequestService;
use App\Services\Tenant\TenantAuditLogService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Inertia\Inertia;
use Inertia\Response;

class GovernanceController extends Controller
{
    public function index(Request $request): Response
    {
        $this->access($request);

        return Inertia::render('Tenant/Admin/Governance/Index', [
            'apiKeys' => DB::table('developer_api_keys')->latest()->get()->map(function ($row) {
                $row = (array) $row;
                $row['scopes'] = json_decode($row['scopes'] ?? '[]', true) ?: [];

                return $row;
            }),
            'apiLogs' => DB::table('api_request_logs')->latest()->limit(100)->get(),
            'webhooks' => DB::table('outbound_webhooks')->latest()->get(['public_uuid', 'name', 'url', 'events', 'active', 'created_at'])
                ->map(function ($row) {
                    $row = (array) $row;
                    $row['events'] = json_decode($row['events'] ?? '[]', true) ?: [];

                    return $row;
                }),
            'deliveries' => DB::table('outbound_webhook_deliveries')->latest()->limit(100)->get(),
            'retention' => DB::table('data_retention_policies')->orderBy('resource_type')->get(),
            'retentionPreview' => $request->session()->get('retention_preview'),
            'privacy' => PrivacyRequest::query()
                ->leftJoin('contacts', 'contacts.id', '=', 'privacy_requests.contact_id')
                ->select('privacy_requests.*', 'contacts.display_name')
                ->latest('requested_at')
                ->get()
                ->map(fn (PrivacyRequest $privacy) => [
                    ...$privacy->only(['public_uuid', 'contact_id', 'display_name', 'type', 'status', 'notes', 'requested_at', 'completed_at', 'result', 'failure_reason']),
                    'download_url' => $privacy->type === 'export' && $privacy->export_path && $privacy->export_expires_at?->isFuture() && $request->user('tenant')?->can('privacy.manage')
                        ? URL::temporarySignedRoute('tenant.admin.governance.privacy.download', now()->addMinutes(30), $privacy)
                        : null,
                    'export_expires_at' => $privacy->export_path ? $privacy->export_expires_at : null,
                ]),
            'usage' => [
                'contacts' => Contact::count(),
                'storage_bytes' => $this->directorySize(storage_path('app')),
                'api_calls_30d' => DB::table('api_request_logs')->where('created_at', '>=', now()->subDays(30))->count(),
                'webhook_deliveries_30d' => DB::table('outbound_webhook_deliveries')->where('created_at', '>=', now()->subDays(30))->count(),
            ],
            'audit' => DB::table('activity_logs')->latest()->limit(100)->get(),
        ]);
    }

    public function createKey(Request $request): RedirectResponse
    {
        $this->access($request, 'developer.manage');

        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'scopes' => ['required', 'array', 'min:1'],
            'scopes.*' => ['in:contacts.read,conversations.read,tickets.read,reports.read'],
        ]);

        $plain = 'pb_'.Str::random(48);

        DB::table('developer_api_keys')->insert([
            'public_uuid' => (string) Str::uuid(),
            'name' => $data['name'],
            'token_prefix' => substr($plain, 0, 11),
            'token_hash' => hash('sha256', $plain),
            'scopes' => json_encode($data['scopes']),
            'created_by' => $request->user('tenant')->id,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return back()->with('api_key', $plain)->with('status', 'API key created. Copy it now; it will not be shown again.');
    }

    public function revokeKey(Request $request, string $key): RedirectResponse
    {
        $this->access($request, 'developer.manage');

        DB::table('developer_api_keys')->where('public_uuid', $key)->update([
            'revoked_at' => now(),
            'updated_at' => now(),
        ]);

        return back()->with('status', 'API key revoked.');
    }

    public function createWebhook(Request $request): RedirectResponse
    {
        $this->access($request, 'developer.manage');

        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'url' => ['required', 'url', 'max:2048'],
            'events' => ['required', 'array', 'min:1'],
            'events.*' => ['in:conversation.created,message.received,message.sent,ticket.created,ticket.updated,csat.received'],
        ]);

        $secret = Str::random(48);

        DB::table('outbound_webhooks')->insert([
            'public_uuid' => (string) Str::uuid(),
            'name' => $data['name'],
            'url' => $data['url'],
            'events' => json_encode($data['events']),
            'secret_encrypted' => Crypt::encryptString($secret),
            'active' => true,
            'created_by' => $request->user('tenant')->id,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return back()->with('webhook_secret', $secret)->with('status', 'Webhook created. Copy its signing secret now.');
    }

    public function saveRetention(Request $request): RedirectResponse
    {
        $this->access($request, 'security.update');

        $data = $request->validate([
            'resource_type' => ['required', 'in:messages,attachments,api_logs,webhook_logs,audit_logs'],
            'retain_days' => ['required', 'integer', 'min:30', 'max:3650'],
            'action' => ['required', 'in:delete,anonymize'],
            'active' => ['required', 'boolean'],
        ]);

        DB::table('data_retention_policies')->updateOrInsert(
            ['resource_type' => $data['resource_type']],
            array_merge($data, [
                'updated_by' => $request->user('tenant')->id,
                'created_at' => now(),
                'updated_at' => now(),
            ]),
        );

        return back()->with('status', 'Retention policy saved.');
    }

    public function createPrivacy(Request $request, TenantAuditLogService $audit): RedirectResponse
    {
        $this->access($request, 'privacy.manage');

        $data = $request->validate([
            'contact_id' => ['required', 'exists:contacts,id'],
            'type' => ['required', 'in:export,anonymize,delete'],
            'notes' => ['nullable', 'string', 'max:5000'],
        ]);

        $privacy = PrivacyRequest::create([
            'public_uuid' => (string) Str::uuid(),
            'contact_id' => $data['contact_id'],
            'type' => $data['type'],
            'status' => 'pending',
            'notes' => $data['notes'] ?? null,
            'requested_at' => now(),
        ]);
        $audit->record('privacy.request_created', $request->user('tenant'), "Privacy request {$privacy->public_uuid} ({$privacy->type}).", $privacy, subjectLabel: "Privacy request {$privacy->public_uuid}");

        return back()->with('status', 'Privacy request created. Approve it to process it.');
    }

    /**
     * Approves a pending request; it is then processed in the background.
     * Anonymize and delete cannot be undone, so they need the word ERASE.
     */
    public function approvePrivacy(Request $request, PrivacyRequest $privacy, PrivacyRequestService $service): RedirectResponse
    {
        $this->access($request, 'privacy.manage');

        if ($privacy->isErasure()) {
            $request->validate(['confirmation' => ['required', 'in:ERASE']], ['confirmation.in' => 'Type ERASE to confirm. This cannot be undone.']);
        }

        try {
            $service->approve($privacy, $request->user('tenant'));
        } catch (\InvalidArgumentException $exception) {
            return back()->with('error', $exception->getMessage());
        }

        return back()->with('status', $privacy->type === 'export' ? 'Export started. The download appears here when it is ready.' : 'Erasure started.');
    }

    public function rejectPrivacy(Request $request, PrivacyRequest $privacy, PrivacyRequestService $service): RedirectResponse
    {
        $this->access($request, 'privacy.manage');
        $data = $request->validate(['reason' => ['nullable', 'string', 'max:2000']]);

        try {
            $service->reject($privacy, $request->user('tenant'), $data['reason'] ?? null);
        } catch (\InvalidArgumentException $exception) {
            return back()->with('error', $exception->getMessage());
        }

        return back()->with('status', 'Privacy request rejected.');
    }

    public function downloadPrivacy(Request $request, PrivacyRequest $privacy, TenantAuditLogService $audit): BinaryFileResponse
    {
        $this->access($request, 'privacy.manage');
        abort_unless($privacy->type === 'export' && $privacy->status === 'completed' && $privacy->export_path && $privacy->export_expires_at?->isFuture() && File::isFile($privacy->export_path), 404);
        $audit->record('privacy.export_downloaded', $request->user('tenant'), "Privacy export {$privacy->public_uuid} downloaded.", $privacy, subjectLabel: "Privacy request {$privacy->public_uuid}");

        return response()->download($privacy->export_path, "contact-data-{$privacy->public_uuid}.zip", ['Content-Type' => 'application/zip']);
    }

    /**
     * Shows how many records each active retention policy would change now.
     */
    public function previewRetention(Request $request, DataRetentionService $retention): RedirectResponse
    {
        $this->access($request, 'security.update');

        return back()->with('retention_preview', $retention->apply(dryRun: true));
    }

    private function access(Request $request, string $permission = 'governance.view'): void
    {
        abort_unless($request->user('tenant')?->can($permission), 403);
    }

    private function directorySize(string $path): int
    {
        $size = 0;

        try {
            $iterator = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($path, \FilesystemIterator::SKIP_DOTS));

            foreach ($iterator as $file) {
                if ($file->isFile()) {
                    $size += $file->getSize();
                }
            }
        } catch (\Throwable) {
            // Storage directory may be unreadable in some environments — usage falls back to 0.
        }

        return $size;
    }
}
