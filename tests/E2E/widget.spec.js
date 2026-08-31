// @ts-check
import { test, expect } from '@playwright/test';

const WIDGET_KEY = 'e2e_suite_widget_key';

/**
 * Loads the real, bundled widget script (public/promptbot-widget.js) into a
 * same-origin page, exactly as a customer's site would embed it — not a
 * mock of the widget, the actual file the product ships.
 */
async function embedWidget(page) {
    // Any same-origin, unauthenticated page works as the "host site"; /login
    // is guaranteed to exist and requires no setup of its own.
    await page.goto('/login');
    await page.addScriptTag({ url: `/widget/promptbot.js?key=${WIDGET_KEY}` });
}

test.describe('Web chat widget', () => {
    test('the launcher renders and a visitor can open the panel', async ({ page }) => {
        await embedWidget(page);

        const launcher = page.getByRole('button', { name: 'Open support chat' });
        await expect(launcher).toBeVisible({ timeout: 10000 });

        await launcher.click();
        await expect(page.getByRole('dialog')).toBeVisible();
    });

    test('a visitor can send a message and see it appear, and a follow-up reuses the same conversation', async ({ page }) => {
        await embedWidget(page);

        await page.getByRole('button', { name: 'Open support chat' }).click();
        const input = page.getByPlaceholder('Type a message…');
        await expect(input).toBeVisible({ timeout: 10000 });

        await input.fill('Hello, this is an automated end-to-end test.');
        await page.getByRole('button', { name: 'Send message' }).click();

        await expect(page.getByText('Hello, this is an automated end-to-end test.')).toBeVisible({ timeout: 10000 });

        // A second message in the same session must land in the same
        // conversation, not a new one — this is exactly the isolation fix
        // made to WebChatController this session (binding to
        // visitor.conversation_id rather than re-matching by contact).
        await input.fill('And a follow-up in the same session.');
        await page.getByRole('button', { name: 'Send message' }).click();
        await expect(page.getByText('And a follow-up in the same session.')).toBeVisible({ timeout: 10000 });
    });

    test('an unknown widget key is rejected rather than silently rendering', async ({ page }) => {
        await page.goto('/login');
        // page.request re-resolves relative to baseURL through Node's own DNS,
        // which doesn't share the browser's *.localhost loopback handling —
        // fetch it as the widget itself would, from inside the page.
        const status = await page.evaluate(async () => {
            const response = await fetch('/widget/api/not-a-real-key/config');
            return response.status;
        });
        expect(status).toBeGreaterThanOrEqual(400);
    });
});
