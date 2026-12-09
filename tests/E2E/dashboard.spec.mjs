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

        const extensions = page.getByRole('navigation', { name: 'Toolbar' })
            .getByRole('link', { name: 'Extensions', exact: true });
        await expect(extensions).toBeVisible();
        await expect(extensions).toHaveAttribute('href', /task=dashboard\.display.*view=dashboard.*layout=extensions/);

        const about = page.locator('.bf-about-intro');
        const tools = page.locator('#bf-tools-maintenance');
        await expect(about).toBeVisible();
        const links = about.locator('.bf-about-intro-link');
        await expect(links).toHaveCount(2);
        const linkLayout = await links.evaluateAll((elements) => elements.map((element) => {
            const style = getComputedStyle(element);
            return { paddingLeft: style.paddingLeft, paddingRight: style.paddingRight };
        }));
        expect(linkLayout[0].paddingLeft).toBe(linkLayout[1].paddingLeft);
        expect(linkLayout[0].paddingRight).toBe(linkLayout[1].paddingRight);
        expect(await about.locator('.bf-about-intro-links').evaluate((element) => getComputedStyle(element).rowGap)).toBe('4px');

        const versionToggle = page.locator('#bf-about-version-toggle');
        const versionContent = page.locator('#bf-about-version-collapse');
        await expect(versionToggle).toHaveText(/Informations de version|Version information/i);
        await expect(versionToggle).toHaveAttribute('aria-expanded', 'false');
        await expect(versionContent).toBeHidden();
        await versionToggle.click();
        await expect(versionToggle).toHaveAttribute('aria-expanded', 'true');
        // The panel is still growing: wait for it to settle before clicking inside it.
        await expect(versionContent).toHaveClass('collapse show');
        await expect(page.locator('#bf-about-php-libraries-toggle')).toBeVisible();
        await expect(page.locator('#bf-about-js-libraries-toggle')).toBeVisible();
        await expect(page.locator('#bf-about-php-libraries-collapse')).toBeHidden();
        await page.locator('#bf-about-php-libraries-toggle').click();
        await expect(page.locator('#bf-about-php-libraries-collapse')).toBeVisible();
        await expect(tools).toBeVisible();
        expect(await about.evaluate((element, other) => (
            Boolean(other) && (element.compareDocumentPosition(other) & Node.DOCUMENT_POSITION_FOLLOWING) !== 0
        ), await tools.elementHandle())).toBe(true);
    } finally {
        await page.close();
    }
});
