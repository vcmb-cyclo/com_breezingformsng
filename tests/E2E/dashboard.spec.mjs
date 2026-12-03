import { test, expect } from '@playwright/test';
import { loginAsAdmin } from './login.mjs';

const ADMIN = 'administrator/index.php';

test('the Dashboard combines About before the former Tools content', async ({ browser }) => {
    const page = await browser.newPage();

    try {
        await page.route('**/plg_system_guidedtours/**', (route) => route.abort());
        await page.goto(ADMIN);
        await loginAsAdmin(page);
        await page.goto(`${ADMIN}?option=com_breezingformsng&view=packages`);

        const extensions = page.locator(
            '#toolbar-dashboard_extensions a, joomla-toolbar-button[id="toolbar-dashboard_extensions"] a, a:has-text("Manage extensions")'
        ).first();
        await expect(extensions).toBeVisible();
        await expect(extensions).toHaveAttribute('href', /task=about\.display.*view=about.*layout=extensions/);

        const about = page.locator('.bf-about-intro');
        const tools = page.locator('#bf-tools-maintenance');
        await expect(about).toBeVisible();
        await expect(tools).toBeVisible();
        expect(await about.evaluate((element, other) => (
            Boolean(other) && (element.compareDocumentPosition(other) & Node.DOCUMENT_POSITION_FOLLOWING) !== 0
        ), await tools.elementHandle())).toBe(true);
    } finally {
        await page.close();
    }
});
