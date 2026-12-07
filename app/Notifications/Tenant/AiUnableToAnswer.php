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
 * Tells the owner of a conversation that the bot could not answer the
 * customer and the thread now needs them.
 *
 * Raised from `ConversationReplyOrchestrator::settle()`, the single place
 * both the autonomous Agent path and the widget's knowledge-only path
 * converge on a `ResponseStatus` that `countsAsFailure()` — insufficient
 * evidence, a blocked/unsafe generation, or generation failing outright —
 * so neither engine can silently skip the alert.
 *
 * Only fires when the conversation already has an assignee: an unowned
 * conversation has nobody to tell, and the sidebar's unread count already
 * surfaces those, same reasoning as `NotifyConversationReply`.
 */
class AiUnableToAnswer extends Notification implements ShouldQueue
{
    use Queueable;

    public const EVENT = 'ai_no_answer';

    /** @param  string  $reason  A `ResponseStatus` value: insufficient_knowledge, blocked, or failed. */
    public function __construct(
        private readonly Conversation $conversation,
        private readonly string $reason,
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
            'title' => 'AI could not answer a customer',
            'message' => $this->summary(),
            'url' => route('tenant.admin.inbox.show', $this->conversation->public_uuid),
            'conversation_uuid' => $this->conversation->public_uuid,
        ];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $subject = $this->conversation->subject ?: 'a conversation';

        return (new MailMessage)
            ->subject('Needs you: '.Str::limit($subject, 60))
            ->greeting('Hi '.($notifiable->name ?: 'there').',')
            ->line($this->summary())
            ->action('Open the conversation', route('tenant.admin.inbox.show', $this->conversation->public_uuid))
            ->line('You are receiving this because "AI could not answer" alerts are switched on in your notification settings.');
    }

    /** One line every channel shares, so the bell, the email and the desktop alert agree. */
    private function summary(): string
    {
        $customer = $this->conversation->contact?->display_name ?: 'A customer';
        $subject = trim((string) $this->conversation->subject);
        $what = $subject !== '' ? ' on "'.Str::limit($subject, 60).'"' : '';

        return match ($this->reason) {
            'blocked' => "The AI drafted a reply to {$customer}{$what} that failed a safety check, so nothing was sent.",
            'failed' => "The AI couldn't generate a reply to {$customer}{$what} — the provider or generation itself failed.",
            default => "{$customer}{$what} asked something the AI didn't have verified evidence to answer.",
        };
    }

    public function shouldSend(object $notifiable, string $channel): bool
    {
        return $notifiable instanceof User;
    }
}
