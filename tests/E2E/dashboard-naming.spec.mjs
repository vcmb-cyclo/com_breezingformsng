import { test, expect } from '@playwright/test';
import { loginAsAdmin } from './login.mjs';

test.describe('dashboard responsive naming', () => {
    let adminState;

    test.beforeAll(async ({ browser }) => {
        const context = await browser.newContext();
        const page = await context.newPage();
        await page.route('**/plg_system_guidedtours/**', (route) => route.abort());
        await page.goto('administrator/index.php');
        await loginAsAdmin(page);
        adminState = await context.storageState();
        await context.close();
    });

    for (const [width, height] of [[1280, 720], [1536, 864]]) {
        test(`the dashboard is named so, and shows the version accordion beside the presentation, ${width}px`, async ({ browser }) => {
            const context = await browser.newContext({ storageState: adminState });
            const page = await context.newPage();

            try {
        await page.setViewportSize({ width, height });
        await page.goto('administrator/index.php?option=com_breezingformsng&view=dashboard');

        const menu = page.locator('#sidebarmenu a[href*="com_breezingformsng&view=dashboard"]');
        await expect(menu).toHaveText(/^\s*Dashboard\s*$/);
        await expect(page.locator('.page-title')).toContainText('Dashboard');

        const intro = await page.locator('.bf-about-intro').boundingBox();
        const version = await page.locator('.bf-about-version-accordion').boundingBox();
        expect(version.x).toBeGreaterThan(intro.x + intro.width - 1);
        expect(Math.abs(version.y - intro.y)).toBeLessThanOrEqual(1);
        await expect(page.locator('#bf-about-version-toggle')).toHaveAttribute('aria-expanded', 'false');
        await expect(page.locator('#bf-about-version-collapse')).toBeHidden();
        await page.locator('#bf-about-version-toggle').click();
        await expect(page.locator('#bf-about-version-collapse')).toBeVisible();
        expect(await page.evaluate(() => [...document.querySelectorAll('.bf-about-version-tile')]
            .every((tile) => tile.scrollWidth <= tile.clientWidth))).toBe(true);
        await page.screenshot({ path: `test-results/dashboard-${width}.png` });

        await page.locator('#toolbar-dashboard_extensions a, a#toolbar-dashboard_extensions, a[href*="layout=extensions"]').first().click();
        const title = page.locator('.page-title');
        await expect(title).toContainText(/Dashboard.*Extensions/s);
        await expect(title).not.toContainText('About');
        await title.getByRole('link', { name: 'Dashboard' }).click();
        await expect(page).toHaveURL(/view=dashboard/);
            } finally {
                await context.close();
            }
        });
    }
});
