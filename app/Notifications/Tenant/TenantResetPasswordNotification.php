<?php

namespace App\Notifications\Tenant;

use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * The password reset email for workspace staff.
 *
 * Needed because Laravel's built-in `ResetPassword` notification builds its
 * link from the `password.reset` named route, which in this application points
 * at the *central superadmin* reset screen. A workspace agent following that
 * link would land on the operator console's form, against the wrong guard and
 * the wrong user table, and the reset would simply never work.
 *
 * Pointing at `tenant.password.reset` keeps the link on the workspace's own
 * domain, which is also what scopes the token to the right tenant database.
 */
class TenantResetPasswordNotification extends Notification
{
    use Queueable;

    public function __construct(public string $token) {}

    /** @return array<int, string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $url = route('tenant.password.reset', [
            'token' => $this->token,
            'email' => $notifiable->getEmailForPasswordReset(),
        ]);

        $minutes = config('auth.passwords.users.expire', 60);

        return (new MailMessage)
            ->subject('Reset your '.config('app.name', 'PromptBot').' password')
            ->greeting('Hi '.($notifiable->name ?: 'there').',')
            ->line('You are receiving this email because a password reset was requested for your workspace account.')
            ->action('Reset password', $url)
            ->line("This link expires in {$minutes} minutes.")
            ->line('If you did not request a reset, no action is needed and your password stays unchanged.');
    }
}
