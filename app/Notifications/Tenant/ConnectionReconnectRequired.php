<?php

namespace App\Notifications\Tenant;

use App\Models\Connections\Connection;
use App\Models\NotificationPreference;
use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Tells a connection's owner that the provider no longer accepts its saved
 * authorization (revoked or expired refresh token), so syncs and actions have
 * stopped until they reconnect. Sent once, when the connection changes to
 * "authentication required".
 */
class ConnectionReconnectRequired extends Notification implements ShouldQueue
{
    use Queueable;

    public const EVENT = 'connection_alert';

    // Not `$connection`: Queueable already declares that property (the queue connection).
    public function __construct(private readonly Connection $integrationConnection) {}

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
            'title' => 'Reconnect '.$this->integrationConnection->name,
            'message' => $this->summary(),
            'url' => route('tenant.admin.connections.show', $this->integrationConnection),
        ];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject('Reconnect needed: '.$this->integrationConnection->name)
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
        $provider = $this->integrationConnection->integration?->name ?? 'The provider';

        return "{$provider} no longer accepts the saved authorization for {$this->integrationConnection->name}. Syncs and actions are paused until you reconnect the account.";
    }
}
