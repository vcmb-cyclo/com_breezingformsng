import { test, expect } from '@playwright/test';
import { loginAsAdmin } from './login.mjs';

// The reference screen of the project owner: 1570px wide, and not very high.
test.use({ viewport: { width: 1570, height: 800 } });

test('the form editor stands two settings by line and holds without scrolling', async ({ page }) => {
    test.setTimeout(150000);
    await page.route('**/plg_system_guidedtours/**', (route) => route.abort());
    await page.goto('administrator/index.php');
    await loginAsAdmin(page);
    await page.getByRole('button', { name: 'No', exact: true }).click({ timeout: 4000 }).catch(() => {});
    await page.goto('administrator/index.php?option=com_breezingformsng&task=quickmode.display&form=0');
    await page.waitForFunction(() => window.BFQMApp?.selectedTreeElement);
    await page.locator('#bfFormName').fill(`Dense${Date.now()}`);
    await page.locator('#bfFormTitle').fill('Dense');
    await page.locator('#bfNewPageButton').click();
    await page.locator('#bfQuickModeRoot > a').click();
    const node = async (type) => {
        const found = await page.waitForFunction((wanted) => [...document.querySelectorAll('#bfElementExplorer li.jstree-node')]
            .map((item) => item.id)
            .find((id) => window.BFQMApp.treeModel.getNodeType(window.BFQMApp.treeModel.find(id)) === wanted), type);

        return page.locator(`[id="${await found.jsonValue()}"] > a`);
    };
    await (await node('page')).click();
    await page.locator('#bfNewElementButton').click();
    await (await node('element')).click();
    const reloaded = page.waitForEvent('load', { timeout: 60000 });
    await page.locator('joomla-toolbar-button[task="save"] button').click();
    await reloaded;
    await page.waitForFunction(() => window.BFQMApp?.selectedTreeElement);

    const holds = async (name) => {
        await page.waitForTimeout(500);
        await page.screenshot({ path: `test-results/density-${name}.png`, fullPage: true });
        expect(await page.evaluate(() => document.documentElement.scrollHeight), name).toBeLessThanOrEqual(800);
        // Nothing sticks out of the panel.
        expect(await page.evaluate(() => {
            const pane = document.querySelector('#menutab > .tab-content > .tab-pane.active');
            const edge = pane.getBoundingClientRect().right + 1;

            return [...pane.querySelectorAll('input, select, textarea, label')]
                .filter((field) => field.checkVisibility() && field.getBoundingClientRect().right > edge)
                .map((field) => field.id || field.textContent.trim());
        }), name).toEqual([]);
    };
    const tab = (name) => page.locator('main [data-bs-toggle="tab"]:visible', { hasText: name }).first().click();

    await holds('form');
    await page.locator('#tab-general:visible, #fragment-3-tab:visible').click();
    await holds('options');
    const sidebar = page.locator('#bfToggleTree');
    await expect(sidebar).toHaveAttribute('aria-expanded', 'false');
    await sidebar.click();
    await expect(sidebar).toHaveAttribute('aria-expanded', 'true');
    await (await node('page')).click();
    await holds('page');
    await (await node('element')).click();
    await tab('Properties');
    const size = await page.locator('#bfElementTypeTextSize').boundingBox();
    const length = await page.locator('#bfElementTypeTextMaxLength').boundingBox();
    expect(Math.abs(size.y - length.y)).toBeLessThanOrEqual(2);
    expect(length.x).toBeGreaterThan(size.x + size.width);
    await holds('element');
    await tab('Advanced');
    await holds('element-advanced');
});
