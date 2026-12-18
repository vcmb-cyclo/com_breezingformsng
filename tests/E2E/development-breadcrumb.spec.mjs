import { expect, test } from '@playwright/test';
import { loginAsAdmin } from './login.mjs';

const ADMIN = 'administrator/index.php';

// Scripts, Pieces and Integrator are reached from the dashboard: the title says so and links back to it.
for (const view of ['scripts', 'pieces', 'integrator']) {
    test(`the ${view} title shows the dashboard between the component and the screen`, async ({ page }) => {
        await page.route('**/plg_system_guidedtours/**', (route) => route.abort());
        await page.goto(ADMIN);
        await loginAsAdmin(page);
        await page.goto(`${ADMIN}?option=com_breezingformsng&view=${view}`);

        const title = page.locator('#subhead-container h1, .page-title').first();
        await expect(title.locator('a')).toHaveCount(2);
        await expect(title.locator('a').first()).toHaveAttribute('href', /option=com_breezingformsng$/);
        await expect(title.locator('a').nth(1)).toHaveAttribute('href', /view=dashboard/);
        expect((await title.innerText()).split(' / ')).toHaveLength(3);
    });
}
