<?php

namespace Tests\Feature\Tenant\Connections;

use App\Enums\Connections\ConnectionStatus;
use App\Enums\Connections\ResourceType;
use App\Enums\Connections\SyncMode;
use App\Jobs\Connections\RunConnectionSyncJob;
use App\Models\Connections\Connection;
use App\Models\Connections\DataSource;
use App\Services\Connections\ConnectionSettingsService;
use App\Services\Connections\DataSourceScheduleService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\Concerns\InteractsWithTenancy;
use Tests\TestCase;

/**
 * The "Default sync interval" setting schedules new data sources, and due
 * syncs are queued once each.
 */
class DataSourceScheduleTest extends TestCase
{
    use InteractsWithTenancy, RefreshDatabase;

    protected function tearDown(): void
    {
        $this->cleanUpTenants();
        parent::tearDown();
    }

    public function test_default_interval_schedules_new_sources_and_due_syncs_are_queued_once(): void
    {
        Queue::fake();
        [$tenant] = $this->createTenantWithDomain();

        tenancy()->initialize($tenant);

        try {
            // Leave the seeded samples out of the counts below.
            DataSource::query()->update(['next_sync_at' => null]);
            $connection = Connection::query()->where('status', ConnectionStatus::Active->value)->firstOrFail();

            app(ConnectionSettingsService::class)->update(['default_sync_interval' => 'hourly']);
            $source = $this->dataSource($connection, 'Scheduled by default');
            $this->assertSame('hourly', $source->sync_schedule);
            $this->assertEqualsWithDelta(now()->addHour()->timestamp, $source->next_sync_at->timestamp, 5);

            $manual = $this->dataSource($connection, 'Manual source', 'manual');
            $this->assertNull($manual->next_sync_at);

            $service = app(DataSourceScheduleService::class);
            $this->assertSame(0, $service->dispatchDue(), 'Nothing is due yet.');

            $this->makeDue($source);
            $this->assertSame(1, $service->dispatchDue());
            Queue::assertPushed(RunConnectionSyncJob::class, fn (RunConnectionSyncJob $job) => $job->dataSourceId === $source->id && $job->trigger === 'schedule');
            $this->assertTrue($source->fresh()->next_sync_at->isFuture(), 'The next run moves forward when the sync is queued.');
            $this->assertSame(0, $service->dispatchDue(), 'A queued sync is not queued again.');

            // A connection that needs the user's attention is skipped.
            $this->makeDue($source);
            $connection->forceFill(['status' => ConnectionStatus::AuthenticationRequired])->save();
            $this->assertSame(0, $service->dispatchDue());
            $connection->forceFill(['status' => ConnectionStatus::Active])->save();
        } finally {
            tenancy()->end();
        }

        $this->artisan('connections:run-due-syncs', ['--tenant' => [$tenant->id]])
            ->expectsOutput('Queued 1 scheduled sync(s).')
            ->assertSuccessful();
    }

    /**
     * Written straight to the database: the model may already hold the same
     * timestamp to the second, and then Eloquent would skip the save.
     */
    private function makeDue(DataSource $source): void
    {
        DataSource::query()->whereKey($source->id)->update(['next_sync_at' => now()->subMinutes(5)]);
    }

    private function dataSource(Connection $connection, string $name, ?string $schedule = null): DataSource
    {
        return DataSource::create([
            'tenant_id' => tenant('id'),
            'connection_id' => $connection->id,
            'name' => $name,
            'resource_type' => ResourceType::RemoteCollection,
            'status' => 'active',
            'sync_mode' => $schedule === 'manual' ? SyncMode::Manual : SyncMode::Scheduled,
            'sync_schedule' => $schedule,
        ]);
    }
}
