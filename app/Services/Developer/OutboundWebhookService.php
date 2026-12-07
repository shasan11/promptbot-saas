<?php

namespace App\Services\Developer;

use App\Models\Developer\OutboundWebhook;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class OutboundWebhookService
{
    public function record(string $event, Model $resource, array $payload = []): int
    {
        $count = 0;
        foreach (OutboundWebhook::where('active', true)->get() as $hook) {
            if (in_array($event, $hook->events ?? [], true)) {
                $this->enqueue($hook->id, $event, $resource, $payload);
                $count++;
            }
        }

        return $count;
    }

    public function enqueue(int $webhook, string $event, Model $resource, array $payload = []): void
    {
        DB::table('outbound_webhook_deliveries')->insert([
            'public_uuid' => (string) Str::uuid(), 'outbound_webhook_id' => $webhook,
            'event' => $event, 'event_id' => (string) Str::uuid(),
            'payload' => json_encode(array_merge([
                'event' => $event, 'occurred_at' => now()->toIso8601String(),
                'resource' => ['type' => $resource::class, 'id' => $resource->getRouteKey()],
            ], $payload), JSON_THROW_ON_ERROR),
            'status' => 'pending', 'next_attempt_at' => now(), 'created_at' => now(), 'updated_at' => now(),
        ]);
    }
}
