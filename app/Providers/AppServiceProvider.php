<?php

namespace App\Providers;

use App\Contracts\TenantDatabaseProvisioner;
use App\Services\Platform\PlatformSettingsService;
use App\Services\Tenancy\TenantDatabaseProvisionerFactory;
use App\Services\Tenant\TenantSettingsService;
use Illuminate\Support\Facades\View;
use Illuminate\Support\Facades\Vite;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(PlatformSettingsService::class);

        $this->app->bind(TenantDatabaseProvisioner::class, function ($app) {
            return $app->make(TenantDatabaseProvisionerFactory::class)->make();
        });
    }

    public function boot(PlatformSettingsService $settings): void
    {
        $settings->apply();
        Vite::prefetch(concurrency: 3);

        $this->shareFavicon();
    }

    /**
     * Puts a favicon into every page's <head>, resolved server-side.
     *
     * Three reasons this cannot live in the React layer, all of which is why
     * the uploaded favicon never actually appeared:
     *
     *  - Inertia applies head elements after the first paint. By then the
     *    browser has already requested /favicon.ico and, in most engines,
     *    keeps showing it for the rest of the session.
     *  - Browsers cache favicons far more aggressively than pages, so a
     *    workspace that uploads a new one sees no change. The fingerprint
     *    query defeats that without a filename change.
     *  - Login, error and any other non-Inertia page gets one too.
     *
     * Resolution order: this tenant's branding, then platform branding, then
     * the file bundled in public/.
     */
    private function shareFavicon(): void
    {
        View::composer('*', function ($view): void {
            $url = null;

            if (tenancy()->initialized) {
                $url = app(TenantSettingsService::class)->get('branding.favicon');
            }

            $url = $url ?: config('platform.branding.favicon_url') ?: '/favicon.ico';

            $extension = strtolower(pathinfo(parse_url($url, PHP_URL_PATH) ?? '', PATHINFO_EXTENSION));
            $types = [
                'png' => 'image/png',
                'svg' => 'image/svg+xml',
                'ico' => 'image/x-icon',
                'gif' => 'image/gif',
                'jpg' => 'image/jpeg',
                'jpeg' => 'image/jpeg',
                'webp' => 'image/webp',
            ];

            $view->with([
                'faviconUrl' => $url.(str_contains($url, '?') ? '&' : '?').'v='.substr(md5($url), 0, 8),
                'faviconType' => $types[$extension] ?? null,
            ]);
        });
    }
}
