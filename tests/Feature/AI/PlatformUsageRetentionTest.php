<?php

namespace Tests\Feature\AI;

use App\Models\AiUsageLog;
use App\Models\PlatformSetting;
use App\Services\Platform\PlatformSettingsService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * The superadmin's "Usage log retention" setting used to be saved and shown
 * in the AI settings screen with nothing ever reading it back — AiUsageLog
 * rows accumulated forever regardless of what an operator configured. This
 * proves `ai:maintain` now actually purges by it.
 */
class PlatformUsageRetentionTest extends TestCase
{
    use RefreshDatabase;

    public function test_ai_maintain_purges_usage_logs_older_than_the_configured_retention(): void
    {
        PlatformSetting::query()->create(['id' => (string) Str::uuid(), 'group' => 'ai', 'key' => 'usage_retention_days', 'value' => ['value' => 30]]);
        app(PlatformSettingsService::class)->clear();

        $old = AiUsageLog::query()->create(['purpose' => 'general', 'capability' => 'chat', 'status' => 'success', 'request_uuid' => (string) Str::uuid(), 'created_at' => now()->subDays(45)]);
        $recent = AiUsageLog::query()->create(['purpose' => 'general', 'capability' => 'chat', 'status' => 'success', 'request_uuid' => (string) Str::uuid(), 'created_at' => now()->subDays(5)]);

        Artisan::call('ai:maintain');

        $this->assertNull(AiUsageLog::query()->find($old->id));
        $this->assertNotNull(AiUsageLog::query()->find($recent->id));
    }

    public function test_a_tenant_scoped_run_does_not_purge_the_shared_central_log(): void
    {
        PlatformSetting::query()->create(['id' => (string) Str::uuid(), 'group' => 'ai', 'key' => 'usage_retention_days', 'value' => ['value' => 1]]);
        app(PlatformSettingsService::class)->clear();

        $old = AiUsageLog::query()->create(['purpose' => 'general', 'capability' => 'chat', 'status' => 'success', 'request_uuid' => (string) Str::uuid(), 'created_at' => now()->subDays(45)]);

        // No tenants exist in this fresh test database, so this scoped call
        // touches nothing tenant-side — the assertion is that it also leaves
        // the central log alone, since a tenant-scoped invocation has no
        // business purging platform-wide data another tenant's operator
        // never asked it to touch.
        Artisan::call('ai:maintain', ['--tenant' => ['some-other-tenant']]);

        $this->assertNotNull(AiUsageLog::query()->find($old->id));
    }
}
