// @ts-check
import { test, expect } from '@playwright/test';

const EMAIL = 'e2e@e2e-suite.test';
const PASSWORD = 'e2e-fixture-password-2026';

test.describe('Tenant login', () => {
    test('a valid email and password reach the authenticated dashboard', async ({ page }) => {
        await page.goto('/login');

        await page.locator('#email').fill(EMAIL);
        await page.locator('#password').fill(PASSWORD);
        await page.getByRole('button', { name: /sign in/i }).click();

        await page.waitForURL((url) => !url.pathname.includes('/login'), { timeout: 15000 });
        await expect(page).not.toHaveURL(/\/login/);
    });

    test('an incorrect password stays on the login page with an error', async ({ page }) => {
        await page.goto('/login');

        await page.locator('#email').fill(EMAIL);
        await page.locator('#password').fill('definitely-wrong-password');
        await page.getByRole('button', { name: /sign in/i }).click();

        await expect(page).toHaveURL(/\/login/);
        await expect(page.getByText(/these credentials do not match|incorrect|failed/i)).toBeVisible({ timeout: 10000 });
    });
});
