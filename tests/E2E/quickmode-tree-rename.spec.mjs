import { test, expect } from '@playwright/test';
import { loginAsAdmin } from './login.mjs';

test.use({ viewport: { width: 1536, height: 760 }, deviceScaleFactor: 1.25 });

test('the tree follows a name as it is typed, and the Save counter is a visible badge', async ({ page }) => {
    await page.route('**/plg_system_guidedtours/**', (route) => route.abort());
    await page.goto('administrator/index.php');
    await loginAsAdmin(page);
    await page.goto('administrator/index.php?option=com_breezingformsng&task=quickmode.display&form=0');
    await page.waitForFunction(() => window.BFQMApp?.selectedTreeElement);

    const selected = page.locator('#bfElementExplorer .jstree-anchor.jstree-clicked');
    const typed = async (field, text) => {
        await page.locator(field).fill('');
        await page.locator(field).pressSequentially(text);
        // Without leaving the field.
        await expect(selected).toHaveText(text);
        await expect(page.locator(field)).toBeFocused();
    };
    const select = async (type) => {
        const node = await page.waitForFunction((wanted) => [...document.querySelectorAll('#bfElementExplorer li.jstree-node')]
            .map((item) => item.id)
            .find((id) => window.BFQMApp.treeModel.getNodeType(window.BFQMApp.treeModel.find(id)) === wanted), type);
        await page.locator(`[id="${await node.jsonValue()}"] > a`).click();
    };

    await page.locator('#bfFormName').fill(`RenameJourney${Date.now()}`);
    await typed('#bfFormTitle', 'Renamed <form>');
    await page.locator('#bfNewPageButton').click();
    await page.locator('#bfQuickModeRoot > a').click();
    await select('page');
    await typed('#bfPageTitle', 'Renamed page');
    await page.locator('#bfNewSectionButton').click();
    await select('section');
    await typed('#bfSectionTitle', 'Renamed section');
    await page.locator('#bfNewElementButton').click();
    await select('element');
    await typed('#bfElementLabel', 'Renamed element');

    // The context menu opens the node and selects its name.
    for (const [type, field] of [['page', '#bfPageTitle'], ['section', '#bfSectionTitle'], ['element', '#bfElementLabel']]) {
        await page.locator('#bfQuickModeRoot > a').click();
        await select(type);
        await page.locator('#bfQuickModeRoot > a').click();
        const id = await page.evaluate((wanted) => [...document.querySelectorAll('#bfElementExplorer li.jstree-node')]
            .map((item) => item.id)
            .find((item) => window.BFQMApp.treeModel.getNodeType(window.BFQMApp.treeModel.find(item)) === wanted), type);
        await page.locator(`[id="${id}"] > a`).click({ button: 'right' });
        await page.locator('.vakata-context a', { hasText: 'Rename' }).click();
        await expect(page.locator(field)).toBeFocused();
        await page.keyboard.type(`From the menu ${type}`);
        await expect(selected).toHaveText(`From the menu ${type}`);
    }

    await Promise.all([page.waitForNavigation(), page.locator('joomla-toolbar-button[task="save"] button').click()]);
    await page.waitForURL(/[?&]form=[1-9]\d*/);
    await page.waitForFunction(() => window.BFQMApp?.selectedTreeElement);
    await expect(page.locator('[data-bfng-baseline="ready"]')).toHaveCount(1, { timeout: 20000 });
    await page.locator('#bfQuickModeRoot > a').click();
    await typed('#bfFormTitle', 'Renamed again');

    const badge = page.locator('#bfSaveChangeCount');
    await expect(badge).toBeVisible();
    await expect(badge).toHaveCSS('background-color', 'rgb(150, 101, 15)');
    await expect(badge).toHaveCSS('color', 'rgb(255, 255, 255)');
});
