<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        foreach (['conversations', 'tickets'] as $resource) {
            Schema::table($resource, function (Blueprint $table): void {
                $table->foreignId('support_queue_id')->nullable()->constrained('support_queues')->nullOnDelete();
            });
        }
        Schema::table('sla_policies', fn (Blueprint $table) => $table->softDeletes());
        Schema::table('sla_instances', fn (Blueprint $table) => $table->json('policy_settings')->nullable());
        Schema::table('qa_scorecards', function (Blueprint $table): void {
            $table->unsignedInteger('version')->default(1);
            $table->uuid('series_uuid')->nullable()->index();
            $table->softDeletes();
        });

        DB::table('sla_policies')->orderBy('id')->eachById(function ($policy): void {
            DB::table('sla_instances')->where('sla_policy_id', $policy->id)->whereNull('policy_settings')->update([
                'policy_settings' => json_encode([
                    'pause_statuses' => json_decode($policy->pause_statuses ?? '[]', true) ?? [],
                    'approaching_percentage' => (int) $policy->approaching_percentage,
                ], JSON_THROW_ON_ERROR),
            ]);
        });
    }

    public function down(): void
    {
        Schema::table('qa_scorecards', function (Blueprint $table): void {
            $table->dropIndex(['series_uuid']);
            $table->dropColumn(['version', 'series_uuid', 'deleted_at']);
        });
        Schema::table('sla_instances', fn (Blueprint $table) => $table->dropColumn('policy_settings'));
        Schema::table('sla_policies', fn (Blueprint $table) => $table->dropSoftDeletes());
        foreach (['tickets', 'conversations'] as $resource) {
            Schema::table($resource, fn (Blueprint $table) => $table->dropConstrainedForeignId('support_queue_id'));
        }
    }
};
