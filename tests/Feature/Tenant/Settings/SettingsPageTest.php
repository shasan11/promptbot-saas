<?php

namespace Tests\Feature\Tenant\Settings;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\InteractsWithTenancy;
use Tests\TestCase;

class SettingsPageTest extends TestCase
{
    use InteractsWithTenancy, RefreshDatabase;

    protected function tearDown(): void
    {
        $this->cleanUpTenants();
        parent::tearDown();
    }

    /**
     * The sidebar's Settings entry opens a Settings page of its own, not a
     * redirect into one of the pages inside it.
     */
    public function test_settings_opens_its_own_page_rather_than_redirecting(): void
    {
        [$tenant, $domain] = $this->createTenantWithDomain();
        $admin = $this->createTenantUser($tenant, ['name' => 'Settings Admin'], 'Tenant Administrator');

        $this->actingAs($admin, 'tenant')
            ->get("http://{$domain}/settings")
            ->assertOk()
            ->assertInertia(fn ($page) => $page->component('Tenant/Admin/Settings/Index'));
    }

    public function test_a_user_who_can_reach_no_setting_is_refused(): void
    {
        [$tenant, $domain] = $this->createTenantWithDomain();
        $user = $this->createTenantUser($tenant, ['name' => 'No Role'], null);

        $this->actingAs($user, 'tenant')
            ->get("http://{$domain}/settings")
            ->assertForbidden();
    }
}
