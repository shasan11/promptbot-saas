import { execSync } from 'node:child_process';

/**
 * Provisions the dedicated E2E tenant/user/widget (app/Console/Commands/Testing/SeedE2eFixturesCommand.php)
 * before the suite runs, so `npm run test:e2e` works against a fresh
 * install instead of depending on hand-created dev data.
 */
export default function globalSetup() {
    execSync('php artisan e2e:seed', { stdio: 'inherit' });
}
