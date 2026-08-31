<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Every channel send (human reply, autonomous AI reply, bot reply) used to
 * call the channel adapter directly and update the message row inline, with
 * nothing durable in between: a crash between "provider accepted the send"
 * and "message row updated" left no record that the attempt ever happened,
 * and a transient failure (timeout, rate limit) was marked permanently
 * failed with no retry. This table makes each attempt a row that survives
 * the process, so `messages:recover-pending` can find and finish what a
 * crash interrupted, and a retryable failure gets a scheduled retry instead
 * of a dead end.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('outbound_deliveries', function (Blueprint $table): void {
            $table->id();
            $table->uuid('public_uuid')->unique();
            $table->foreignId('message_id')->constrained()->cascadeOnDelete();
            $table->foreignId('channel_id')->constrained()->cascadeOnDelete();
            $table->string('provider', 40);
            // 'message:{id}' today — one delivery per message. Unique so a
            // concurrent double-dispatch (or a retry that re-queues) can only
            // ever attach to the one existing row for that message.
            $table->string('idempotency_key')->unique();
            $table->string('status', 20)->default('queued');
            $table->unsignedInteger('attempt_count')->default(0);
            $table->unsignedInteger('max_attempts')->default(5);
            $table->timestamp('next_attempt_at')->nullable();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('delivered_at')->nullable();
            $table->timestamp('failed_at')->nullable();
            $table->string('provider_message_id')->nullable();
            $table->string('last_error_code')->nullable();
            $table->string('last_error_message_safe', 500)->nullable();
            // The exact OutboundMessage constructor arguments, captured once
            // at creation. Recovery replays this rather than reconstructing
            // it from the conversation, so a retry sends the same text/subject
            // the caller decided on even if the conversation has since changed.
            $table->json('payload');
            $table->json('response_metadata')->nullable();
            $table->timestamps();

            $table->index(['status', 'next_attempt_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('outbound_deliveries');
    }
};
