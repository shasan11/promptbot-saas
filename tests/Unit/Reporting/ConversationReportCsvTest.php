<?php

namespace Tests\Unit\Reporting;

use App\Services\Reporting\ConversationReportCsv;
use App\Services\Tenant\TenantSettingsService;
use Carbon\CarbonImmutable;
use Tests\TestCase;

class ConversationReportCsvTest extends TestCase
{
    public function test_dated_and_rolling_windows_follow_the_workspace_calendar_across_daylight_saving(): void
    {
        $this->mock(TenantSettingsService::class)->shouldReceive('get')
            ->with('localization.default_timezone')->andReturn('America/New_York');
        $reports = app(ConversationReportCsv::class);
        [$first, $last] = $reports->range(['from' => '2026-03-08', 'to' => '2026-03-08']);
        $this->assertSame('2026-03-08 05:00:00', $first->toDateTimeString());
        $this->assertSame('2026-03-09 03:59:59', $last->toDateTimeString());

        [$first, $last] = $reports->range(
            ['from' => '2026-02-02', 'to' => '2026-02-05', 'rolling' => true],
            CarbonImmutable::parse('2026-03-09 02:00:00', 'UTC'),
        );
        $this->assertSame('2026-03-05 05:00:00', $first->toDateTimeString());
        $this->assertSame('2026-03-09 03:59:59', $last->toDateTimeString());
    }
}
