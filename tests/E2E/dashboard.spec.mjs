import { test, expect } from '@playwright/test';
import { loginAsAdmin } from './login.mjs';

const ADMIN = 'administrator/index.php';

test('the Dashboard combines About before the former Tools content', async ({ browser }) => {
    const page = await browser.newPage();

    try {
        await page.route('**/plg_system_guidedtours/**', (route) => route.abort());
        await page.goto(ADMIN);
        await loginAsAdmin(page);
        await page.goto(`${ADMIN}?option=com_breezingformsng&view=dashboard`);
        await expect(page).toHaveURL(/view=dashboard/);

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
        await expect(versionToggle).toHaveText(/^\s*Version \d+\.\d+\.\d+\S*\s+\d{1,2}\s+\S+\s+\d{4}\s*$/);
        await expect(page.locator('#bf-tools-install .bf-tile__title')).toHaveText('Import');
        await expect(versionToggle).toHaveAttribute('aria-expanded', 'false');
        await expect(versionContent).toBeHidden();
        await versionToggle.click();
        await expect(versionToggle).toHaveAttribute('aria-expanded', 'true');
        await expect(versionContent.locator('#bf-tools-libraries')).toHaveCount(0);

        const information = page.locator('#bf-tools-information');
        const utilities = page.locator('#bf-tools-utilities');
        await expect(information.locator('#bf-tools-libraries')).toBeVisible();
        expect(await page.locator('[id^="bf-tools-"] > .card-body > h2, #bf-tools-packages .bf-section-head > h2').evaluateAll(
            elements => elements.map(element => element.closest('section').id)
        )).toEqual(['bf-tools-maintenance', 'bf-tools-packages', 'bf-tools-development', 'bf-tools-information', 'bf-tools-utilities']);
        expect(await utilities.locator('.bf-tile').evaluateAll(elements => elements.map(element => element.id)))
            .toEqual(['bf-tools-hidden-validation', 'bf-tools-samples']);
        expect(await information.locator('.bf-tile').evaluateAll(elements => elements.map(element => element.id)))
            .toEqual(['bf-tools-statistics', 'bf-tools-libraries']);
        expect(await page.locator('#bf-tools-maintenance .bf-tile').evaluateAll(elements => elements.map(element => element.id)))
            .toEqual(['bf-tools-audit', 'bf-tools-antispam', 'bf-tools-trash', 'bf-tools-log', 'bf-tools-mcp']);
        const periods = tools.locator('#bf-tools-antispam .bf-tile__desc > span');
        await expect(periods).toHaveText([/^24 h: \d+$/, /^7 Days: \d+$/, /^30 Days: \d+$/]);
        await expect(tools.locator('#bf-tools-antispam small')).toHaveText('Blocked submissions across all forms.');
        await expect(tools.locator('#bf-tools-antispam')).toHaveAttribute('title', /Periods overlap/);
        const counts = (await periods.locator('strong').allTextContents()).map(Number);
        expect(counts[0]).toBeLessThanOrEqual(counts[1]);
        expect(counts[1]).toBeLessThanOrEqual(counts[2]);
        await expect(information.locator('#bf-tools-statistics')).toHaveAttribute('href', /layout=statistics/);
        await expect(page.locator('#bf-tools-maintenance #bf-tools-statistics')).toHaveCount(0);
        const packagesBox = await page.locator('#bf-tools-packages').boundingBox();
        expect((await information.boundingBox()).y).toBeGreaterThan(packagesBox.y + packagesBox.height - 1);

        await page.locator('#bf-tools-libraries').click();
        await expect(page).toHaveURL(/layout=libraries/);
        await expect(page.locator('#bf-about-php-libraries table')).toBeVisible();
        await expect(page.locator('#bf-about-js-libraries table')).toBeVisible();
        await page.locator('#toolbar a', { has: page.locator('.fa-arrow-left') }).click();
        await expect(page).toHaveURL(/view=dashboard$/);
        await expect(tools).toBeVisible();
        expect(await about.evaluate((element, other) => (
            Boolean(other) && (element.compareDocumentPosition(other) & Node.DOCUMENT_POSITION_FOLLOWING) !== 0
        ), await tools.elementHandle())).toBe(true);

        await page.goto(`${ADMIN}?option=com_breezingformsng&view=packages`);
        await expect(page).toHaveURL(/view=dashboard/);
        await page.goto(`${ADMIN}?option=com_breezingformsng&view=packages&layout=import`);
        await expect(page).toHaveURL(/view=packages&layout=import/);
        await expect(page.locator('#bf-package-import')).toBeVisible();
        await page.goto(`${ADMIN}?option=com_breezingformsng&view=dashboard`);

        // On every card, the title sits beside the icon and the badge never covers it.
        for (const [width, height] of [[1536, 864], [1280, 720], [375, 812]]) {
            await page.setViewportSize({ width, height });
            const faults = await page.locator('.bf-tile').evaluateAll((tiles) => tiles.filter((tile) => {
                const box = (selector) => tile.querySelector(selector)?.getBoundingClientRect();
                const icon = box('.bf-tile__icon');
                const title = box('.bf-tile__title');
                const badge = box('.bf-tile__badge');
                return title.left < icon.right || title.top >= icon.bottom || tile.scrollWidth > tile.clientWidth
                    || (badge && badge.left < title.right);
            }).map((tile) => tile.id));
            expect(faults, `cards at ${width}px`).toEqual([]);
            if (width > 1000) {
                const tops = await page.locator('.bf-about-platform-badge')
                    .evaluateAll((badges) => badges.map((badge) => badge.getBoundingClientRect().top));
                expect(Math.max(...tops) - Math.min(...tops), `tops of the badges at ${width}px`).toBeLessThanOrEqual(1);
            }
        }
    } finally {
        await page.close();
    }
});
