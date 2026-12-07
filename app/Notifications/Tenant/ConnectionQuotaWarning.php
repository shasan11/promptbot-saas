<?php

namespace App\Notifications\Tenant;

use App\Models\Connections\Connection;
use App\Models\NotificationPreference;
use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Carbon;

/**
 * Tells a connection's owner that its provider quota is nearly used up, so
 * they can slow syncs down before the provider starts refusing calls.
 *
 * Raised by `ProviderRateLimitService::record()` when the share of quota used
 * crosses the workspace "Quota warning %" setting, at most once per provider
 * rate-limit window.
 */
class ConnectionQuotaWarning extends Notification implements ShouldQueue
{
    use Queueable;

    public const EVENT = 'connection_alert';

    // Not `$connection`: Queueable already declares that property (the queue connection).
    public function __construct(
        private readonly Connection $integrationConnection,
        private readonly int $usedPercent,
        private readonly int $limit,
        private readonly int $remaining,
        private readonly ?Carbon $resetsAt,
    ) {}

    /**
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        return NotificationPreference::channelsFor($notifiable->id, self::EVENT);
    }

    /**
     * @return array<string, mixed>
     */
    public function toDatabase(object $notifiable): array
    {
        return [
            'event' => self::EVENT,
            'title' => 'Connection quota almost used',
            'message' => $this->summary(),
            'url' => route('tenant.admin.connections.show', $this->integrationConnection),
        ];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject('Quota almost used: '.$this->integrationConnection->name)
            ->greeting('Hi '.($notifiable->name ?: 'there').',')
            ->line($this->summary())
            ->action('Open the connection', route('tenant.admin.connections.show', $this->integrationConnection))
            ->line('You are receiving this because "Connection alerts" are switched on in your notification settings.');
    }

    public function shouldSend(object $notifiable, string $channel): bool
    {
        return $notifiable instanceof User;
    }

    private function summary(): string
    {
        $reset = $this->resetsAt ? ' It resets at '.$this->resetsAt->toDayDateTimeString().'.' : '';

        return "{$this->integrationConnection->name} has used {$this->usedPercent}% of its provider quota ({$this->remaining} of {$this->limit} requests left).{$reset}";
    }
}
