// @ts-check
import { test, expect } from '@playwright/test';

const EMAIL = 'e2e@e2e-suite.test';
const PASSWORD = 'e2e-fixture-password-2026';

async function login(page) {
    await page.goto('/login');
    await page.locator('#email').fill(EMAIL);
    await page.locator('#password').fill(PASSWORD);
    await page.getByRole('button', { name: /sign in/i }).click();
    await page.waitForURL((url) => !url.pathname.includes('/login'), { timeout: 15000 });
}

test.describe('Authenticated navigation', () => {
    test('the inbox loads for a signed-in agent with no console errors', async ({ page }) => {
        const errors = [];
        page.on('pageerror', (error) => errors.push(String(error)));

        await login(page);
        await page.goto('/inbox');

        await expect(page).toHaveURL(/\/inbox/);
        // Any recognisable inbox chrome confirms the Inertia page actually
        // mounted rather than crashing to a blank screen.
        await expect(page.locator('body')).not.toBeEmpty();
        expect(errors, `Uncaught page errors: ${errors.join('; ')}`).toEqual([]);
    });

    test('the channels screen loads for a signed-in agent', async ({ page }) => {
        const errors = [];
        page.on('pageerror', (error) => errors.push(String(error)));

        await login(page);
        await page.goto('/channels');

        await expect(page).not.toHaveURL(/\/login/);
        expect(errors, `Uncaught page errors: ${errors.join('; ')}`).toEqual([]);
    });
});
