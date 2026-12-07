<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Which channels a teammate wants a given event delivered on.
 *
 * The table and the settings UI both shipped already; nothing ever *read*
 * them. Preferences were written by the notifications screen and then ignored,
 * because no notification in the application consulted them — and, for
 * assignments, because no notification was ever sent at all.
 *
 * Three channels, and they are not independent:
 *
 *   in_app  — a row in the `notifications` table, shown in the bell menu.
 *   email   — a mailed copy.
 *   browser — a desktop notification raised by the open tab.
 *
 * `browser` is a *presentation* of the in-app record rather than a separate
 * delivery: the poller reads unread in-app rows and surfaces them through the
 * Notifications API. Turning browser on therefore implies in_app, which
 * `resolve()` enforces — otherwise a user could enable desktop alerts and
 * receive nothing, with no way to tell why.
 */
class NotificationPreference extends Model
{
    protected $table = 'notification_preferences';

    /**
     * Composite primary key (`user_id`, `event`), which Eloquent cannot
     * express — so this model is read-mostly and writes go through
     * `updateOrInsert` in the controller, as they already did.
     */
    public $incrementing = false;

    protected $primaryKey = null;

    protected $fillable = ['user_id', 'event', 'in_app', 'email', 'browser'];

    protected function casts(): array
    {
        return ['in_app' => 'boolean', 'email' => 'boolean', 'browser' => 'boolean'];
    }

    /** The events the preferences screen exposes. */
    public const EVENTS = ['assignment', 'mention', 'sla_escalation', 'ticket_update', 'conversation_reply', 'ai_no_answer', 'connection_alert'];

    /**
     * What a teammate gets when they have never touched the settings.
     *
     * Assignment is the loud one on purpose: being handed a conversation is
     * work landing on a specific person, and the cost of missing it is a
     * customer waiting. The quieter events default to in-app only so the bell
     * stays useful rather than becoming noise people learn to ignore.
     *
     * @return array{in_app:bool,email:bool,browser:bool}
     */
    public static function defaultsFor(string $event): array
    {
        return match ($event) {
            'assignment' => ['in_app' => true, 'email' => true, 'browser' => true],
            'mention' => ['in_app' => true, 'email' => true, 'browser' => true],
            'sla_escalation' => ['in_app' => true, 'email' => true, 'browser' => false],
            // A customer is stuck with no answer right now — this is exactly
            // the kind of thing a desktop alert exists for.
            'ai_no_answer' => ['in_app' => true, 'email' => true, 'browser' => true],
            // Rare and actionable (a provider is about to refuse calls), but
            // not urgent enough to interrupt someone with a desktop alert.
            'connection_alert' => ['in_app' => true, 'email' => true, 'browser' => false],
            default => ['in_app' => true, 'email' => false, 'browser' => false],
        };
    }

    /**
     * The effective preference for one user and event.
     *
     * Falls back to the documented defaults when no row exists, so a workspace
     * that has never opened the settings screen still gets sensible delivery
     * rather than silence.
     *
     * @return array{in_app:bool,email:bool,browser:bool}
     */
    public static function resolve(int $userId, string $event): array
    {
        $stored = static::query()->where('user_id', $userId)->where('event', $event)->first();

        $preference = $stored
            ? ['in_app' => (bool) $stored->in_app, 'email' => (bool) $stored->email, 'browser' => (bool) $stored->browser]
            : static::defaultsFor($event);

        // A desktop alert is a rendering of the in-app record, so it cannot be
        // delivered without one. Implying it here rather than rejecting the
        // combination keeps the settings screen forgiving.
        if ($preference['browser']) {
            $preference['in_app'] = true;
        }

        return $preference;
    }

    /**
     * The Laravel notification channels a preference maps to.
     *
     * @return array<int, string>
     */
    public static function channelsFor(int $userId, string $event): array
    {
        $preference = static::resolve($userId, $event);

        return array_values(array_filter([
            $preference['in_app'] ? 'database' : null,
            $preference['email'] ? 'mail' : null,
        ]));
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
