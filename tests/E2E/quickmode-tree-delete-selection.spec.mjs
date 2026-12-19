import { test, expect } from '@playwright/test';
import { loginAsAdmin } from './login.mjs';

test.use({ viewport: { width: 1536, height: 760 }, deviceScaleFactor: 1.25 });

const NEW_FORM = 'administrator/index.php?option=com_breezingformsng&task=quickmode.display&form=0';

const ready = (page) => page.waitForFunction(() => window.BFQMApp?.selectedTreeElement);

async function nodeIds(page, type) {
    return page.evaluate((wanted) => [...document.querySelectorAll('#bfElementExplorer li.jstree-node')]
        .map((item) => item.id)
        .filter((id) => window.BFQMApp.treeModel.getNodeType(window.BFQMApp.treeModel.find(id)) === wanted), type);
}

const anchor = (page, id) => page.locator(`[id="${id}"] > a`);
const selectedId = (page) => page.evaluate(() => window.BFQMApp.selectedTreeElement?.attributes.id ?? null);

test('deleting the selected tree node makes its neighbour current and shows it in the right-hand panel', async ({ page }) => {
    await page.route('**/plg_system_guidedtours/**', (route) => route.abort());
    await page.goto('administrator/index.php');
    await loginAsAdmin(page);
    const declineStatistics = page.getByRole('button', { name: 'No', exact: true });
    if (await declineStatistics.isVisible()) {
        await declineStatistics.click();
    }
    const stamp = Date.now();

    await page.goto(NEW_FORM);
    await ready(page);
    await page.locator('#bfFormName').fill(`DeleteSel${stamp}`);
    await page.locator('#bfFormTitle').fill(`Delete selection ${stamp}`);
    await page.locator('#bfNewPageButton').click();
    await expect.poll(async () => (await nodeIds(page, 'page')).length).toBe(1);
    const [pageId] = await nodeIds(page, 'page');
    for (const count of [1, 2]) {
        await anchor(page, pageId).click();
        await page.locator('#bfNewSectionButton').click();
        await expect.poll(async () => (await nodeIds(page, 'section')).length).toBe(count);
    }
    const [first, second] = await nodeIds(page, 'section');

    // Deleting the selected first section selects the section that took its place.
    await anchor(page, first).click();
    await expect.poll(() => selectedId(page)).toBe(first);
    await anchor(page, first).click({ button: 'right' });
    await page.locator('.vakata-context i.icon-trash').click();
    await expect.poll(() => selectedId(page)).toBe(second);
    await expect(page.locator('#bfSectionProperties')).toBeVisible();

    // Deleting the last section of a page selects the page.
    await anchor(page, second).click({ button: 'right' });
    await page.locator('.vakata-context i.icon-trash').click();
    await expect.poll(() => selectedId(page)).toBe(pageId);
    await expect(page.locator('#bfPageProperties')).toBeVisible();
});
