<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Connection settings has offered a "Default visibility" (workspace / owner
 * only) since it shipped, but connections had nowhere to store it and every
 * user with Connections permission saw every connection. Existing rows keep
 * today's behaviour: workspace-visible.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('connections', function (Blueprint $table): void {
            $table->string('visibility', 24)->default('workspace')->after('owner_team_id');
            $table->index('visibility');
        });
    }

    public function down(): void
    {
        Schema::table('connections', function (Blueprint $table): void {
            $table->dropIndex(['visibility']);
            $table->dropColumn('visibility');
        });
    }
};
