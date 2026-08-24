<?php

namespace App\Notifications\Tenant;

use App\Models\Inbox\Conversation;
use App\Models\Inbox\Message;
use App\Models\NotificationPreference;
use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Str;

/**
 * Tells the owner of a conversation that the customer has written back.
 *
 * The `conversation_reply` preference has existed on the notification settings
 * screen since it shipped, with nothing behind it — the checkbox was
 * decorative. This is what it now switches on.
 *
 * Raised from `NotifyConversationReply`, which listens for the inbound message
 * event every channel funnels through, so a reply arriving on a provider
 * webhook alerts the assignee exactly like one typed into the web chat widget.
 *
 * Queued for the same reason as `ConversationAssigned`: a webhook request from
 * WhatsApp or Telegram must not wait on an SMTP connection, and a mail server
 * being down must never make the inbound message fail.
 */
class ConversationReplied extends Notification implements ShouldQueue
{
    use Queueable;

    public const EVENT = 'conversation_reply';

    public function __construct(
        private readonly Conversation $conversation,
        private readonly Message $message,
    ) {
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
     * @return array<string, mixed>
     */
    public function toDatabase(object $notifiable): array
    {
        return [
            'event' => self::EVENT,
            'title' => 'A customer replied',
            'message' => $this->summary(),
            'url' => route('tenant.admin.inbox.show', $this->conversation->public_uuid),
            'conversation_uuid' => $this->conversation->public_uuid,
        ];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $subject = $this->conversation->subject ?: 'a conversation';

        return (new MailMessage)
            ->subject('New reply: '.Str::limit($subject, 60))
            ->greeting('Hi '.($notifiable->name ?: 'there').',')
            ->line($this->summary())
            ->line(Str::limit($this->preview(), 300))
            ->action('Open the conversation', route('tenant.admin.inbox.show', $this->conversation->public_uuid))
            ->line('You are receiving this because reply emails are switched on in your notification settings.');
    }

    /** One line every channel shares, so the bell, the email and the desktop alert agree. */
    private function summary(): string
    {
        $customer = $this->conversation->contact?->display_name ?: 'A customer';
        $subject = trim((string) $this->conversation->subject);
        $what = $subject !== '' ? ' on "'.Str::limit($subject, 60).'"' : '';

        return "{$customer} replied{$what}.";
    }

    /**
     * The message itself, trimmed. Seeing the first line is often enough to
     * know whether it needs answering now or after lunch.
     */
    private function preview(): string
    {
        $body = trim(strip_tags((string) $this->message->body));

        return $body !== '' ? '"'.$body.'"' : 'The message has no text content.';
    }

    public function shouldSend(object $notifiable, string $channel): bool
    {
        return $notifiable instanceof User;
    }
}
