<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A widget session used to be authorized by contact match alone: `poll()`,
 * `messages()`, and `rate()` all resolved "the contact's latest conversation"
 * rather than "this session's conversation". Since the contact is looked up
 * by the email the visitor types in, anyone who knew or guessed a real
 * customer's email could open a brand new session, get matched to that
 * customer's existing Contact row, and read or post into their live
 * conversation. `conversation_id` makes a session own exactly one
 * conversation, set once when its first message creates or resolves it;
 * `identity_verified_at` stays null until real verification (OTP/magic link)
 * exists, so email alone is never mistaken for proof of identity.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('web_chat_visitors', function (Blueprint $table): void {
            $table->foreignId('conversation_id')->nullable()->after('contact_id')->constrained()->nullOnDelete();
            $table->timestamp('identity_verified_at')->nullable()->after('expires_at');
        });
    }

    public function down(): void
    {
        Schema::table('web_chat_visitors', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('conversation_id');
            $table->dropColumn('identity_verified_at');
        });
    }
};
