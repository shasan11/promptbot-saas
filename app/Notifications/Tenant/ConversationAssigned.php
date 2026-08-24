<?php

namespace App\Notifications\Tenant;

use App\Models\Inbox\Conversation;
use App\Models\NotificationPreference;
use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Str;

/**
 * Tells a teammate that a conversation is now theirs.
 *
 * Queued, because the `mail` channel makes an SMTP connection and this is
 * raised from inside the assignment request — an agent reassigning a
 * conversation should not wait on a mail server, and a mail server being down
 * must not fail the assignment itself.
 *
 * The channels are chosen per recipient from their saved preferences rather
 * than hardcoded. The preferences table and its settings screen already
 * existed; nothing read them, so every checkbox on that screen was decorative.
 */
class ConversationAssigned extends Notification implements ShouldQueue
{
    use Queueable;

    public const EVENT = 'assignment';

    public function __construct(
        private readonly Conversation $conversation,
        private readonly ?string $assignedByName,
    ) {
        // Notifications are not tenant-aware on their own; the queue job that
        // carries them is. This rides the same connection the assignment ran
        // on, and the low queue keeps it behind customer-facing AI replies.
        $this->onQueue(config('ai.queues.low', 'default'));
    }

    /**
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        return NotificationPreference::channelsFor($notifiable->id, self::EVENT);
    }

    /**
     * The in-app record.
     *
     * Shape matches what `Tenant/Admin/Notifications/Index.jsx` and the bell
     * menu already read (`title`, `message`), plus a `url` so both the menu and
     * a desktop notification can be clicked through to the conversation.
     *
     * @return array<string, mixed>
     */
    public function toDatabase(object $notifiable): array
    {
        return [
            'event' => self::EVENT,
            'title' => 'A conversation was assigned to you',
            'message' => $this->summary(),
            'url' => route('tenant.admin.inbox.show', $this->conversation->public_uuid),
            'conversation_uuid' => $this->conversation->public_uuid,
            'assigned_by' => $this->assignedByName,
        ];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $subject = $this->conversation->subject ?: 'a conversation';

        return (new MailMessage)
            ->subject('Assigned to you: '.Str::limit($subject, 60))
            ->greeting('Hi '.($notifiable->name ?: 'there').',')
            ->line($this->summary())
            ->action('Open the conversation', route('tenant.admin.inbox.show', $this->conversation->public_uuid))
            ->line('You are receiving this because assignment emails are switched on in your notification settings.');
    }

    /**
     * One line describing what landed, used by every channel so the bell, the
     * email and the desktop alert say the same thing.
     */
    private function summary(): string
    {
        $customer = $this->conversation->contact?->display_name ?: 'a customer';
        $subject = trim((string) $this->conversation->subject);
        $what = $subject !== '' ? '"'.Str::limit($subject, 60).'"' : 'a conversation';
        $who = $this->assignedByName ? $this->assignedByName.' assigned' : 'You were assigned';

        return "{$who} {$what} with {$customer} to you.";
    }

    /**
     * The queued job carries the notifiable's tenant implicitly through the
     * connection it was dispatched on. Failing loudly here would retry against
     * the wrong database, so a missing user is simply dropped.
     */
    public function shouldSend(object $notifiable, string $channel): bool
    {
        return $notifiable instanceof User;
    }
}
