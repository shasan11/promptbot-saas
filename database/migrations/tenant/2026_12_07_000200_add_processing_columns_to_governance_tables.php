<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('privacy_requests', function (Blueprint $table): void {
            // Where the export bundle is, until it expires.
            $table->string('export_path')->nullable()->after('notes');
            $table->timestamp('export_expires_at')->nullable()->after('export_path');
            // Counts of what was exported or erased; never personal data.
            $table->json('result')->nullable()->after('export_expires_at');
            $table->text('failure_reason')->nullable()->after('result');
        });

        Schema::table('data_retention_policies', function (Blueprint $table): void {
            $table->timestamp('last_applied_at')->nullable()->after('action');
            $table->unsignedInteger('last_affected')->nullable()->after('last_applied_at');
        });
    }

    public function down(): void
    {
        Schema::table('privacy_requests', function (Blueprint $table): void {
            $table->dropColumn(['export_path', 'export_expires_at', 'result', 'failure_reason']);
        });

        Schema::table('data_retention_policies', function (Blueprint $table): void {
            $table->dropColumn(['last_applied_at', 'last_affected']);
        });
    }
};
