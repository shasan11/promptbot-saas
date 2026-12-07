<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('csat_surveys', function (Blueprint $table): void {
            $table->string('question', 500)->change();
            $table->json('channel_uuids')->nullable();
            $table->unsignedInteger('delay_minutes')->default(0);
        });
        Schema::table('outbound_deliveries', function (Blueprint $table): void {
            $table->unsignedBigInteger('message_id')->nullable()->change();
        });
        Schema::create('csat_invitations', function (Blueprint $table): void {
            $table->string('resource_type', 32);
            $table->uuid('resource_uuid');
            $table->primary(['resource_type', 'resource_uuid']);
        });
        Schema::table('csat_responses', function (Blueprint $table): void {
            $table->unsignedTinyInteger('scale')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('csat_responses', function (Blueprint $table): void {
            $table->dropColumn('scale');
        });
        Schema::dropIfExists('csat_invitations');
        DB::table('outbound_deliveries')->whereNull('message_id')->delete();
        Schema::table('outbound_deliveries', function (Blueprint $table): void {
            $table->unsignedBigInteger('message_id')->nullable(false)->change();
        });
        Schema::table('csat_surveys', function (Blueprint $table): void {
            $table->dropColumn(['channel_uuids', 'delay_minutes']);
        });
    }
};
