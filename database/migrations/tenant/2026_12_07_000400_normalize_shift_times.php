<?php

use Carbon\CarbonImmutable;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::table('workforce_shifts')->eachById(function ($shift): void {
            DB::table('workforce_shifts')->where('id', $shift->id)->update([
                'starts_at' => CarbonImmutable::parse($shift->starts_at, $shift->timezone)->utc()->toDateTimeString(),
                'ends_at' => CarbonImmutable::parse($shift->ends_at, $shift->timezone)->utc()->toDateTimeString(),
            ]);
        });
    }

    public function down(): void
    {
        DB::table('workforce_shifts')->eachById(function ($shift): void {
            DB::table('workforce_shifts')->where('id', $shift->id)->update([
                'starts_at' => CarbonImmutable::parse($shift->starts_at, 'UTC')->setTimezone($shift->timezone)->toDateTimeString(),
                'ends_at' => CarbonImmutable::parse($shift->ends_at, 'UTC')->setTimezone($shift->timezone)->toDateTimeString(),
            ]);
        });
    }
};
