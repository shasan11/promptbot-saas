<?php

namespace App\Services\Channels;

use App\Models\Channel\Channel;
use RuntimeException;
use Webklex\PHPIMAP\ClientManager;

/**
 * Polls one channel's IMAP mailbox for mail the checkpoint hasn't seen yet.
 *
 * Pure IMAP-over-TLS via a userland client library, not the `ext-imap` PHP
 * extension — that extension is routinely missing on shared hosting, which is
 * exactly the environment a self-hosted buyer is most likely running in.
 */
class ImapMailboxService
{
    /**
     * @param  callable(array{sender_email: ?string, sender_name: ?string, subject: string, body: string, message_id: string, thread_reference: ?string, sent_at: mixed}): void  $onMessage
     */
    public function poll(Channel $channel, callable $onMessage): void
    {
        $settings = $channel->emailSettings;
        $secret = $channel->credential?->encrypted_payload ?? [];

        if (empty($secret['imap_host']) || empty($secret['imap_username']) || empty($secret['imap_password'])) {
            throw new RuntimeException('IMAP credentials are not configured for this channel.');
        }

        $client = (new ClientManager)->make([
            'host' => $secret['imap_host'],
            'port' => (int) ($secret['imap_port'] ?? 993),
            'encryption' => match ($secret['imap_encryption'] ?? 'ssl') {
                'tls' => 'starttls',
                'none' => false,
                default => 'ssl',
            },
            'validate_cert' => true,
            'username' => $secret['imap_username'],
            'password' => $secret['imap_password'],
            'protocol' => 'imap',
        ]);

        $client->connect();

        $folder = $client->getFolder($settings->imap_mailbox ?: 'INBOX');

        if (! $folder) {
            throw new RuntimeException("Mailbox folder [{$settings->imap_mailbox}] was not found.");
        }

        $status = $folder->getStatus();
        $uidValidity = isset($status['uidvalidity']) ? (int) $status['uidvalidity'] : null;

        // The server reassigning UIDs (a folder rebuild) means old UID
        // numbers no longer identify the same messages — restart from
        // unseen mail rather than risk skipping or reprocessing arbitrary
        // messages against a checkpoint that no longer means anything.
        $uidValidityChanged = $settings->imap_uid_validity && $uidValidity && $settings->imap_uid_validity !== $uidValidity;
        $lastUid = $uidValidityChanged ? null : $settings->imap_last_uid;

        $query = $folder->query()->setFetchOrderAsc()->leaveUnread();
        $messages = $lastUid ? $query->where('UID', ($lastUid + 1).':*')->get() : $query->whereUnseen()->get();

        foreach ($messages as $message) {
            $uid = (int) $message->uid;

            // Some servers treat a "N:*" UID range as inclusive of N itself.
            if ($lastUid && $uid <= $lastUid) {
                continue;
            }

            $from = $message->from->first();

            if ($from?->mail) {
                $onMessage([
                    'sender_email' => $from->mail,
                    'sender_name' => $from->personal ?: null,
                    'subject' => (string) $message->subject,
                    'body' => trim($message->getTextBody()) !== '' ? $message->getTextBody() : trim(strip_tags($message->getHTMLBody())),
                    'message_id' => (string) $message->message_id ?: null,
                    'thread_reference' => (string) $message->in_reply_to ?: ((string) $message->references ?: null),
                    'sent_at' => $message->date?->first(),
                ]);
                $message->setFlag('Seen');
            }

            // Advanced after every message, not just at the end: a crash
            // partway through a large batch must reprocess at most the one
            // message in flight, not the whole batch from the start.
            $settings->forceFill(['imap_last_uid' => $uid, 'imap_uid_validity' => $uidValidity, 'imap_last_synced_at' => now(), 'imap_last_error' => null])->save();
        }

        if ($messages->isEmpty()) {
            $settings->forceFill(['imap_uid_validity' => $uidValidity, 'imap_last_synced_at' => now(), 'imap_last_error' => null])->save();
        }
    }
}
