<?php

namespace Database\Seeders;

use App\Enums\Tenant\UserStatus;
use App\Models\CentralUser;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Database\Seeder;
use RuntimeException;

/**
 * Creates (or resets) two demo login accounts for local testing:
 *
 *  - a platform superadmin on the central domain (/superadmin/login)
 *  - a workspace "Tenant Administrator" in one tenant (/login on its domain)
 *
 * Idempotent. Refuses to run in production because the passwords are public.
 *
 *   php artisan db:seed --class=DemoCredentialsSeeder
 *
 * Override the target tenant with DEMO_TENANT_ID (defaults to the oldest live tenant).
 */
class DemoCredentialsSeeder extends Seeder
{
    public const SUPERADMIN_EMAIL = 'superadmin@example.com';
    public const SUPERADMIN_PASSWORD = 'SuperDemo@2026';

    public const APPADMIN_EMAIL = 'appadmin@example.com';
    public const APPADMIN_PASSWORD = 'AppDemo@2026';

    public function run(): void
    {
        if (app()->environment('production')) {
            throw new RuntimeException('DemoCredentialsSeeder must not run in production.');
        }

        $this->seedSuperadmin();
        $this->seedAppAdmin();
    }

    private function seedSuperadmin(): void
    {
        $user = CentralUser::updateOrCreate(
            ['email' => self::SUPERADMIN_EMAIL],
            [
                'name' => 'Demo Superadmin',
                'password' => self::SUPERADMIN_PASSWORD,
                'role' => 'super_admin',
                'is_active' => true,
                'email_verified_at' => now(),
                'locked_until' => null,
                'password_expires_at' => null,
            ]
        );

        $user->syncRoles(['Platform Owner']);

        $this->command?->info('Superadmin: '.self::SUPERADMIN_EMAIL.' / '.self::SUPERADMIN_PASSWORD);
    }

    private function seedAppAdmin(): void
    {
        $tenant = ($id = env('DEMO_TENANT_ID'))
            ? Tenant::findOrFail($id)
            : Tenant::query()->whereNull('deleted_at')->whereHas('domains')->oldest()->first();

        if (! $tenant) {
            $this->command?->warn('No tenant exists yet; skipping the workspace admin. Create a tenant first.');

            return;
        }

        $tenant->run(function (): void {
            $user = User::updateOrCreate(
                ['email' => self::APPADMIN_EMAIL],
                [
                    'name' => 'Demo App Admin',
                    'password' => self::APPADMIN_PASSWORD,
                    'status' => UserStatus::Active,
                ]
            );

            $user->forceFill([
                'email_verified_at' => $user->email_verified_at ?? now(),
                'password_changed_at' => now(),
            ])->save();

            $user->syncRoles(['Tenant Administrator']);
        });

        $domain = $tenant->domains()->value('domain');
        $this->command?->info("App admin ({$tenant->getTenantKey()} @ {$domain}): ".self::APPADMIN_EMAIL.' / '.self::APPADMIN_PASSWORD);
    }
}
