import { test, expect } from '@playwright/test';
import { loginAsAdmin } from './login.mjs';

test.use({ viewport: { width: 1536, height: 760 }, deviceScaleFactor: 1.25 });

const NEW_FORM = 'administrator/index.php?option=com_breezingformsng&task=quickmode.display&form=0';
const ROOT = 'bfQuickModeRoot';

const ready = (page) => page.waitForFunction(() => window.BFQMApp?.selectedTreeElement);
const anchor = (page, id) => page.locator(`[id="${id}"] > a`);
const count = (page, type) => page.evaluate((wanted) => [...document.querySelectorAll('#bfElementExplorer li.jstree-node')]
    .filter((item) => window.BFQMApp.treeModel.getNodeType(window.BFQMApp.treeModel.find(item.id)) === wanted).length, type);
const entry = (page, icon) => page.locator(`.vakata-context a:has(i.${icon})`);

async function rightClick(page, id) {
    await anchor(page, id).click({ button: 'right' });
}

test('a page and a whole form can be copied from the tree menu and pasted into the form', async ({ page }) => {
    await page.route('**/plg_system_guidedtours/**', (route) => route.abort());
    await page.goto('administrator/index.php');
    await loginAsAdmin(page);
    const declineStatistics = page.getByRole('button', { name: 'No', exact: true });
    if (await declineStatistics.isVisible()) {
        await declineStatistics.click();
    }

    await page.goto(NEW_FORM);
    await ready(page);
    await page.locator('#bfNewPageButton').click();
    await expect.poll(() => count(page, 'page')).toBe(1);
    await anchor(page, 'bfQuickModePage1').click();
    await page.locator('#bfNewSectionButton').click();
    await expect.poll(() => count(page, 'section')).toBe(1);

    // Nothing copied yet: Paste is offered but changes nothing, and the form level offers Copy
    // but not Delete.
    await rightClick(page, ROOT);
    await expect(entry(page, 'icon-copy')).toBeVisible();
    await expect(entry(page, 'icon-clipboard')).toBeVisible();
    await expect(entry(page, 'icon-trash')).toHaveCount(0);
    await page.keyboard.press('Escape');

    // A page: copied, pasted on the form level, it becomes a second page with its section.
    await rightClick(page, 'bfQuickModePage1');
    await entry(page, 'icon-copy').click();
    // A page does not fit inside a page: Paste changes nothing there.
    await rightClick(page, 'bfQuickModePage1');
    await entry(page, 'icon-clipboard').click();
    await expect.poll(() => count(page, 'page')).toBe(1);
    await rightClick(page, ROOT);
    await entry(page, 'icon-clipboard').click();
    await expect.poll(() => count(page, 'page')).toBe(2);
    await expect.poll(() => count(page, 'section')).toBe(2);

    // The whole form: pasted on the form level it adds a copy of every page.
    await rightClick(page, ROOT);
    await entry(page, 'icon-copy').click();
    // A form does not fit inside a page: Paste changes nothing there.
    await rightClick(page, 'bfQuickModePage1');
    await entry(page, 'icon-clipboard').click();
    await expect.poll(() => count(page, 'page')).toBe(2);
    await rightClick(page, ROOT);
    await entry(page, 'icon-clipboard').click();
    await expect.poll(() => count(page, 'page')).toBe(4);
    await expect.poll(() => count(page, 'section')).toBe(4);
    const ids = await page.evaluate(() => [...document.querySelectorAll('#bfElementExplorer li.jstree-node')].map((item) => item.id));
    expect(new Set(ids).size).toBe(ids.length);
});
