<?php

namespace App\Console\Commands\Inbox;

use App\Enums\TenantStatus;
use App\Models\Channel\Channel;
use App\Models\Customer\Contact;
use App\Models\Tenant;
use App\Services\Channels\ImapMailboxService;
use App\Services\Inbox\ConversationService;
use Illuminate\Console\Command;
use Illuminate\Support\Str;
use Throwable;

/**
 * The IMAP counterpart to the signed inbound webhook: for a buyer whose
 * mailbox has no inbound-parse webhook set up (the common case on shared
 * hosting with a plain cPanel mailbox), this is how a reply ever reaches a
 * conversation at all.
 */
class FetchImapEmailCommand extends Command
{
    protected $signature = 'email:fetch-imap {--tenant=*}';

    protected $description = 'Poll IMAP-configured email channels for new inbound mail.';

    public function handle(ImapMailboxService $imap, ConversationService $service): int
    {
        $ids = $this->option('tenant');
        $fetched = 0;
        $failed = 0;

        Tenant::query()->where('status', TenantStatus::Active)->when($ids, fn ($query) => $query->whereIn('id', $ids))
            ->each(function (Tenant $tenant) use ($imap, $service, &$fetched, &$failed): void {
                tenancy()->initialize($tenant);
                try {
                    Channel::query()->where('type', 'email')->where('status', 'active')
                        ->whereHas('emailSettings', fn ($query) => $query->where('incoming_provider', 'imap'))
                        ->with(['emailSettings', 'credential'])
                        ->each(function (Channel $channel) use ($imap, $service, &$fetched, &$failed): void {
                            try {
                                $imap->poll($channel, function (array $data) use ($channel, $service, &$fetched): void {
                                    $email = Str::lower($data['sender_email']);
                                    $contact = Contact::firstOrCreate(
                                        ['email' => $email],
                                        ['display_name' => $data['sender_name'] ?: $email, 'first_name' => $data['sender_name'] ?: null, 'status' => 'active', 'source' => 'email'],
                                    );

                                    $service->receive($channel, $contact, [
                                        'body' => $data['body'],
                                        'subject' => $data['subject'] ?: null,
                                        'external_id' => $data['message_id'] ?: 'imap:'.Str::uuid(),
                                        'thread_reference' => $data['thread_reference'],
                                        'sent_at' => $data['sent_at'] ?: now(),
                                        'message_type' => 'email',
                                    ]);
                                    $fetched++;
                                });
                            } catch (Throwable $exception) {
                                report($exception);
                                $failed++;
                                // One channel's bad password or unreachable
                                // host must not stop every other channel (in
                                // this tenant or the next) from being polled.
                                $channel->emailSettings?->forceFill(['imap_last_error' => Str::limit($exception->getMessage(), 490), 'imap_last_synced_at' => now()])->save();
                            }
                        });
                } finally {
                    tenancy()->end();
                }
            });

        $this->info("Fetched {$fetched} message(s) via IMAP; {$failed} channel(s) failed.");

        return self::SUCCESS;
    }
}
