<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('saved_report_deliveries', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('saved_report_id')->constrained()->cascadeOnDelete();
            $table->date('period');
            $table->string('recipient_hash', 64);
            $table->unsignedTinyInteger('attempts')->default(0);
            $table->timestamp('next_attempt_at')->nullable();
            $table->timestamp('sent_at')->nullable();
            $table->timestamps();
            $table->unique(['saved_report_id', 'period', 'recipient_hash'], 'saved_report_period_recipient');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('saved_report_deliveries');
    }
};
