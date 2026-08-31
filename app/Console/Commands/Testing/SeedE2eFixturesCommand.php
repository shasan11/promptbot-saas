<?php

namespace App\Console\Commands\Testing;

use App\Enums\TenantStatus;
use App\Models\Channel\Channel;
use App\Models\Tenant;
use App\Models\TenantRole;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

/**
 * Provisions (or resets) a dedicated, disposable tenant for the Playwright
 * E2E suite, so `npm run test:e2e` works on a fresh install rather than
 * depending on hand-created dev data — the same reason no PHPUnit feature
 * test in this codebase depends on seeded/demo data either.
 *
 * Idempotent: safe to run before every E2E run. Every credential here is
 * fixed and publicly visible in this file, which is exactly why this refuses
 * to run outside local/testing — a fixed, known password must never exist
 * against a real deployment.
 */
class SeedE2eFixturesCommand extends Command
{
    protected $signature = 'e2e:seed';
    protected $description = 'Provision the fixed tenant, user, and widget the Playwright E2E suite runs against.';

    public const TENANT_SLUG = 'e2e-suite';
    public const DOMAIN = 'e2e-suite.test-tenant.localhost';
    public const USER_EMAIL = 'e2e@e2e-suite.test';
    public const USER_PASSWORD = 'e2e-fixture-password-2026';
    public const WIDGET_KEY = 'e2e_suite_widget_key';

    public function handle(): int
    {
        if (! app()->environment(['local', 'testing'])) {
            $this->error('e2e:seed refuses to run outside local/testing — it creates an account with a fixed, publicly-known password.');

            return self::FAILURE;
        }

        $tenant = Tenant::find(self::TENANT_SLUG);

        if (! $tenant) {
            $database = 'tenant_'.str_replace('-', '_', self::TENANT_SLUG);
            DB::connection('tenant_template')->statement("CREATE DATABASE IF NOT EXISTS `{$database}`");

            $tenant = Tenant::create([
                'id' => self::TENANT_SLUG,
                'company_name' => 'E2E Suite',
                'slug' => self::TENANT_SLUG,
                'status' => TenantStatus::Active,
                'tenancy_db_connection' => 'tenant_template',
                'tenancy_db_name' => $database,
                'tenancy_db_host' => config('database.connections.tenant_template.host'),
                'tenancy_db_port' => config('database.connections.tenant_template.port'),
                'tenancy_db_username' => config('database.connections.tenant_template.username'),
                'tenancy_db_password' => config('database.connections.tenant_template.password'),
            ]);
            $tenant->domains()->create(['domain' => self::DOMAIN, 'type' => 'subdomain', 'is_primary' => true, 'verification_status' => 'verified', 'verified_at' => now()]);

            Artisan::call('tenants:migrate', ['--tenants' => [$tenant->id], '--force' => true]);
            Artisan::call('tenants:seed', ['--tenants' => [$tenant->id], '--class' => 'Database\\Seeders\\TenantDatabaseSeeder', '--force' => true]);
        }

        tenancy()->initialize($tenant);

        try {
            $user = User::query()->updateOrCreate(
                ['email' => self::USER_EMAIL],
                ['name' => 'E2E Suite User', 'password' => Hash::make(self::USER_PASSWORD), 'status' => 'active', 'email_verified_at' => now()]
            );
            $role = TenantRole::firstOrCreate(['name' => 'Tenant Administrator', 'guard_name' => 'tenant'], ['label' => 'Tenant Administrator']);

            if (! $user->hasRole($role)) {
                $user->assignRole($role);
            }

            $channel = Channel::query()->firstOrCreate(['name' => 'E2E Web Chat'], ['type' => 'web_chat', 'status' => 'active', 'auto_reply_enabled' => false]);
            $channel->webChatWidget()->updateOrCreate([], [
                'public_key' => self::WIDGET_KEY,
                'widget_name' => 'E2E Widget',
                'welcome_message' => 'Hi, how can we help?',
                'offline_message' => 'Leave a message.',
                'active' => true,
                'require_name' => false,
                'require_email' => false,
                'allowed_origins' => ['http://'.self::DOMAIN.':8000', 'http://'.self::DOMAIN],
            ]);
        } finally {
            tenancy()->end();
        }

        $this->info('E2E fixtures ready: domain='.self::DOMAIN.' user='.self::USER_EMAIL);

        return self::SUCCESS;
    }
}
