<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('support_form_fields', function (Blueprint $table): void {
            $table->text('help_text')->nullable();
            $table->string('mapping', 48)->nullable();
        });
        foreach (['email' => 'contact.email', 'name' => 'contact.display_name', 'subject' => 'ticket.subject', 'message' => 'ticket.description'] as $key => $mapping) {
            DB::table('support_form_fields')->where('key', $key)->update(['mapping' => $mapping]);
        }
        Schema::create('support_form_attachments', function (Blueprint $table): void {
            $table->id();
            $table->uuid('public_uuid')->unique();
            $table->foreignId('support_form_submission_id')->constrained()->cascadeOnDelete();
            $table->string('original_filename');
            $table->string('storage_path', 500);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('support_form_attachments');
        Schema::table('support_form_fields', function (Blueprint $table): void {
            $table->dropColumn(['help_text', 'mapping']);
        });
    }
};
