import { defineConfig, devices } from '@playwright/test';

export default defineConfig({
    testDir: './tests/E2E',
    globalSetup: './tests/E2E/global-setup.js',
    fullyParallel: false,
    forbidOnly: !!process.env.CI,
    retries: process.env.CI ? 1 : 0,
    workers: 1,
    reporter: 'list',
    use: {
        // e2e-suite.test-tenant.localhost is provisioned by global-setup.js
        // (php artisan e2e:seed) — a dedicated, disposable tenant so this
        // suite runs on a fresh install, not just this dev machine.
        baseURL: process.env.E2E_BASE_URL || 'http://e2e-suite.test-tenant.localhost:8000',
        trace: 'retain-on-failure',
        screenshot: 'only-on-failure',
    },
    projects: [
        { name: 'chromium', use: { ...devices['Desktop Chrome'] } },
    ],
});
