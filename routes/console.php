<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schedule;
use App\Models\WebsitePage;
use App\Models\BlogPost;
use App\Models\Subscription;
use App\Models\PortalNotification;
use App\Services\Platform\PortalNotificationService;
use App\Services\Platform\PlatformSettingsService;
use App\Services\Platform\SubscriptionLifecycleService;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Artisan::command('cms:publish-scheduled', function (): void {
    $count = WebsitePage::query()->where('status', 'scheduled')->where('scheduled_at', '<=', now())
        ->update(['status' => 'published', 'published_at' => now(), 'scheduled_at' => null]);
    $posts = BlogPost::query()->where('status', 'scheduled')->where('scheduled_at', '<=', now())
        ->update(['status' => 'published', 'published_at' => now(), 'scheduled_at' => null]);
    $this->info("Published {$count} scheduled CMS page(s) and {$posts} blog post(s).");
})->purpose('Publish CMS pages whose scheduled time has arrived.');

Artisan::command('portal:send-subscription-reminders', function (PortalNotificationService $notifications, PlatformSettingsService $settings): void {
    $subscriptions = Subscription::query()->with(['customerAccount', 'tenant'])
        ->whereNotNull('customer_account_id')->whereIn('status', ['trial', 'active'])->get();
    $sent = 0;
    foreach ($subscriptions as $subscription) {
        $events = [];
        $trialDays = max(1, (int) $settings->get('trials', 'trial_ending_notice_days', 3));
        $renewalDays = max(1, (int) $settings->get('notifications', 'renewal_notice_days', 3));
        if ($subscription->status->value === 'trial' && $subscription->trial_ends_at?->between(now(), now()->addDays($trialDays))) {
            $events[] = ['subscription.trial_ending', 'Trial ending soon', "The trial for {$subscription->tenant?->company_name} ends on {$subscription->trial_ends_at->toDateString()}."];
        }
        if ($subscription->status->value === 'active' && $subscription->current_period_ends_at?->between(now(), now()->addDays($renewalDays))) {
            $events[] = ['subscription.renewal_upcoming', 'Subscription renewal approaching', "{$subscription->tenant?->company_name} renews on {$subscription->current_period_ends_at->toDateString()}."];
        }
        foreach ($events as [$type, $title, $body]) {
            $alreadySent = PortalNotification::where('customer_account_id', $subscription->customer_account_id)->where('type', $type)
                ->where('data->subscription_id', $subscription->getKey())->whereDate('created_at', now()->toDateString())->exists();
            if ($alreadySent) continue;
            $notifications->capability($subscription->customerAccount, 'can_manage_billing', $type, $title, $body,
                route('portal.billing.subscriptions', absolute: false), ['subscription_id' => $subscription->getKey()], $subscription->tenant_id);
            $sent++;
        }
    }
    $this->info("Dispatched {$sent} customer subscription reminder(s).");
})->purpose('Send customer trial-ending and subscription-renewal reminders.');

Artisan::command('subscriptions:process-lifecycle', function (SubscriptionLifecycleService $lifecycle): void {
    $result = $lifecycle->processDue();
    $this->info('Processed subscription lifecycle: '.collect($result)->map(fn ($count, $key) => "{$key}={$count}")->implode(', '));
})->purpose('Apply due subscription changes, cancellations, renewals, invoices, and past-due transitions.');

/*
|--------------------------------------------------------------------------
| Knowledge Base module
|--------------------------------------------------------------------------
|
| Both commands walk every active tenant, so they are guarded against overlap:
| a sweep that runs long must not have a second copy start behind it and
| double-dispatch the same sources.
|
*/

Schedule::command('knowledge:sync-sources')
    ->everyFifteenMinutes()
    ->withoutOverlapping(30)
    ->runInBackground();

Schedule::command('knowledge:release-stale-jobs')
    ->hourly()
    ->withoutOverlapping(10)
    ->runInBackground();

Schedule::command('inbox:release-snoozed')
    ->everyMinute()
    ->withoutOverlapping(5)
    ->runInBackground();

Schedule::command('sla:evaluate')
    ->everyMinute()
    ->withoutOverlapping(5)
    ->runInBackground();

Schedule::command('webhooks:deliver')->everyMinute()->withoutOverlapping(5)->runInBackground();
Schedule::command('reports:send-saved')->everyFifteenMinutes()->withoutOverlapping(30)->runInBackground();
Schedule::command('cms:publish-scheduled')->everyMinute()->withoutOverlapping(5)->runInBackground();
Schedule::command('portal:send-subscription-reminders')->dailyAt('09:00')->withoutOverlapping(30)->runInBackground();
Schedule::command('subscriptions:process-lifecycle')->hourly()->withoutOverlapping(55)->runInBackground();
// Khalti and eSewa have no webhooks: confirm checkouts whose customer never came back.
Schedule::command('billing:reconcile-payments')->everyTenMinutes()->withoutOverlapping(10)->runInBackground();

// Was implemented but never wired to the scheduler, so approvals never
// actually expired and retained AI logs never actually purged in
// production — the command only ever ran if someone invoked it by hand.
Schedule::command('ai:maintain')->dailyAt('03:30')->withoutOverlapping(50)->runInBackground();
Schedule::command('connections:maintain')->dailyAt('03:45')->withoutOverlapping(50)->runInBackground();
// Retention policies for every workspace, and expired privacy exports.
Schedule::command('governance:apply-retention')->dailyAt('04:00')->withoutOverlapping(120)->runInBackground();
Schedule::command('customers:refresh-segments')->dailyAt('04:30')->withoutOverlapping(120)->runInBackground();
// Data sources with an automatic schedule (Connection settings > Default sync interval).
Schedule::command('connections:run-due-syncs')->everyFiveMinutes()->withoutOverlapping(10)->runInBackground();

// Frequent and cheap when there is nothing to do: a customer-facing reply
// stuck retryable should not wait an hour to go out.
Schedule::command('messages:recover-pending')->everyFiveMinutes()->withoutOverlapping(4)->runInBackground();

// The only way a reply reaches a conversation for a channel with no
// inbound-parse webhook configured (the common case on plain shared hosting).
Schedule::command('email:fetch-imap')->everyTwoMinutes()->withoutOverlapping(2)->runInBackground();

// A timestamp `promptbot:health` can compare against `now()` to answer "is
// the scheduler actually running" — the one thing a health check cannot
// determine by querying application state, since a dead scheduler simply
// stops updating anything, including a database row a stalled check would
// otherwise still find sitting there from hours ago.
Schedule::call(fn () => Cache::forever('promptbot:scheduler:heartbeat', now()->toIso8601String()))
    ->everyMinute()
    ->name('scheduler-heartbeat');
