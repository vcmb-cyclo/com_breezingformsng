import { test, expect } from '@playwright/test';
import { loginAsAdmin } from './login.mjs';

test.use({ viewport: { width: 1536, height: 760 }, deviceScaleFactor: 1.25 });

test('the tree follows an element whose name changes', async ({ page }) => {
    const errors = [];
    page.on('pageerror', (error) => errors.push(error.message));
    await page.route('**/plg_system_guidedtours/**', (route) => route.abort());
    await page.goto('administrator/index.php');
    await loginAsAdmin(page);
    await page.goto('administrator/index.php?option=com_breezingformsng&task=quickmode.display&form=0');
    await page.waitForFunction(() => window.BFQMApp?.selectedTreeElement);

    const find = async (type) => (await page.waitForFunction((wanted) => [...document.querySelectorAll('#bfElementExplorer li.jstree-node')]
        .map((item) => item.id)
        .find((id) => window.BFQMApp.treeModel.getNodeType(window.BFQMApp.treeModel.find(id)) === wanted), type)).jsonValue();
    const anchor = (id) => page.locator(`[id="${id}"] > a`);
    const save = async () => {
        await Promise.all([page.waitForNavigation(), page.locator('joomla-toolbar-button[task="save"] button').click()]);
        await page.waitForURL(/[?&]form=[1-9]\d*/);
        await page.waitForFunction(() => window.BFQMApp?.selectedTreeElement);
        await expect(page.locator('[data-bfng-baseline="ready"]')).toHaveCount(1, { timeout: 20000 });
    };

    await page.locator('#bfFormName').fill(`ElementRename${Date.now()}`);
    await page.locator('#bfNewPageButton').click();
    await page.locator('#bfQuickModeRoot > a').click();
    await anchor(await find('page')).click();
    await page.locator('#bfNewElementButton').click();
    const formerName = await find('element');
    await anchor(formerName).click();
    // Saved once, so that a modification mark only comes from the rename below.
    await save();
    await anchor(formerName).click();
    await expect(anchor(formerName)).not.toHaveClass(/bfng-tree-modified/);

    // Leaving the name field commits it, which renames the node.
    await page.locator('#bfElementName').fill('renamedField');
    await page.locator('#bfElementName').press('Tab');
    await page.locator('#bfElementLabel').fill('');
    await page.locator('#bfElementLabel').pressSequentially('Typed after the rename');

    await expect(anchor('renamedField')).toHaveText('Typed after the rename');
    await expect(anchor('renamedField')).toHaveClass(/bfng-tree-modified/);
    await expect(anchor('renamedField')).toHaveAttribute('id', 'renamedField_anchor');

    // The node is still found under its new name, with its modified fields.
    await page.locator('#bfQuickModeRoot > a').click();
    await anchor('renamedField').click();
    await expect(page.locator('#bfElementName')).toHaveValue('renamedField');
    await expect(page.locator('.bfng-field-modified #bfElementName')).toHaveCount(1);
    await expect(anchor('renamedField')).toHaveClass(/bfng-tree-modified/);

    // An emptied name does not take the node out of the tree.
    await page.locator('#bfElementName').fill('');
    await page.locator('#bfElementName').press('Tab');
    await page.locator('#bfElementLabel').press('End');
    await page.locator('#bfElementLabel').pressSequentially(' again');
    await expect(anchor('renamedField')).toHaveText('Typed after the rename again');

    expect(errors).toEqual([]);
});
