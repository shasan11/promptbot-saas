<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * `incoming_provider` has offered "imap" as a choice since the channel form
 * was first built, but nothing behind it ever existed: no credential fields
 * in the UI, no fetch job, no state to track what had already been read.
 * Selecting it silently did nothing. These columns are the IMAP poller's
 * checkpoint — `imap_last_uid` plus `imap_uid_validity` (a UID is only
 * unique within a given validity epoch; if the server ever reassigns one,
 * the old UID number means nothing and must not be trusted for dedup).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('email_channel_settings', function (Blueprint $table): void {
            $table->string('imap_mailbox', 190)->default('INBOX')->after('incoming_provider');
            $table->unsignedBigInteger('imap_last_uid')->nullable()->after('imap_mailbox');
            $table->unsignedBigInteger('imap_uid_validity')->nullable()->after('imap_last_uid');
            $table->timestamp('imap_last_synced_at')->nullable()->after('imap_uid_validity');
            $table->string('imap_last_error', 500)->nullable()->after('imap_last_synced_at');
        });
    }

    public function down(): void
    {
        Schema::table('email_channel_settings', function (Blueprint $table): void {
            $table->dropColumn(['imap_mailbox', 'imap_last_uid', 'imap_uid_validity', 'imap_last_synced_at', 'imap_last_error']);
        });
    }
};
