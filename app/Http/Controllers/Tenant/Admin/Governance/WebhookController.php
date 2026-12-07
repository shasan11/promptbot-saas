<?php

namespace App\Http\Controllers\Tenant\Admin\Governance;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Tenant\Admin\Concerns\ManagesModuleRecords;
use App\Http\Requests\Tenant\Developer\WebhookRequest;
use App\Models\Developer\OutboundWebhook;
use App\Services\Developer\OutboundWebhookService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class WebhookController extends Controller
{
    use ManagesModuleRecords;

    public function store(WebhookRequest $request): RedirectResponse
    {
        $secret = Str::random(48);
        DB::transaction(function () use ($request, $secret): void {
            $hook = OutboundWebhook::create($request->validated() + [
                'secret_encrypted' => Crypt::encryptString($secret), 'created_by' => $request->user('tenant')->id, 'active' => true,
            ]);
            $this->recordChange($hook, 'webhook.created', 'Outbound webhook created.', new: $this->auditValues($hook));
        });

        return back()->with('webhook_secret', $secret)->with('status', 'Webhook created. Copy its signing secret now.');
    }

    public function update(WebhookRequest $request, OutboundWebhook $webhook): RedirectResponse
    {
        DB::transaction(function () use ($request, $webhook): void {
            $hook = OutboundWebhook::lockForUpdate()->findOrFail($webhook->id);
            $old = $this->auditValues($hook);
            $hook->update($request->validated());
            $this->recordChange($hook, 'webhook.updated', 'Outbound webhook updated.', $old, $this->auditValues($hook));
        });

        return back()->with('status', 'Webhook saved.');
    }

    public function toggle(Request $request, OutboundWebhook $webhook): RedirectResponse
    {
        return $this->changeActive($request, $webhook, 'developer.manage', 'webhook.toggled');
    }

    public function destroy(Request $request, OutboundWebhook $webhook): RedirectResponse
    {
        return $this->removeRecord($request, $webhook, 'developer.manage', 'webhook.deleted', 'Webhook deleted.');
    }

    public function rotate(Request $request, OutboundWebhook $webhook): RedirectResponse
    {
        abort_unless($request->user('tenant')->can('developer.manage'), 403);
        $secret = Str::random(48);
        DB::transaction(function () use ($webhook, $secret): void {
            $hook = OutboundWebhook::lockForUpdate()->findOrFail($webhook->id);
            $hook->update(['secret_encrypted' => Crypt::encryptString($secret)]);
            $this->recordChange($hook, 'webhook.secret_rotated', 'Webhook signing secret rotated.');
        });

        return back()->with('webhook_secret', $secret)->with('status', 'Secret rotated. Copy the new signing secret now.');
    }

    public function testDelivery(Request $request, OutboundWebhook $webhook, OutboundWebhookService $webhooks): RedirectResponse
    {
        abort_unless($request->user('tenant')->can('developer.manage'), 403);
        DB::transaction(function () use ($webhook, $webhooks): void {
            $hook = OutboundWebhook::lockForUpdate()->findOrFail($webhook->id);
            if (! $hook->active) {
                throw ValidationException::withMessages(['resource' => 'Resume this webhook before sending a test event.']);
            }
            $webhooks->enqueue($hook->id, 'webhook.test', $hook, ['test' => true]);
            $this->recordChange($hook, 'webhook.test_queued', 'Webhook test event queued.');
        });

        return back()->with('status', 'Test event queued. Check the delivery log for its result.');
    }

    private function auditValues(OutboundWebhook $hook): array
    {
        $url = parse_url($hook->url);

        return [
            'name' => $hook->name, 'events' => $hook->events,
            'url' => ($url['scheme'] ?? 'https').'://'.($url['host'] ?? '').(isset($url['port']) ? ':'.$url['port'] : ''),
            'url_fingerprint' => hash('sha256', $hook->url),
        ];
    }
}
