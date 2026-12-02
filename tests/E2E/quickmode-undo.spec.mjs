import { test, expect } from '@playwright/test';
import { loginAsAdmin } from './login.mjs';

test.use({ viewport: { width: 1536, height: 864 }, deviceScaleFactor: 1.25 });

test('QuickMode restores the current field and its change markers with undo/redo', async ({ page }) => {
    await page.route('**/plg_system_guidedtours/**', (route) => route.abort());
    await page.goto('administrator/index.php');
    await loginAsAdmin(page);
    const declineStatistics = page.getByRole('button', { name: 'No', exact: true });
    if (await declineStatistics.isVisible()) {
        await declineStatistics.click();
    }
    await page.goto('administrator/index.php?option=com_breezingformsng&task=quickmode.display&form=0');
    await page.waitForFunction(() => window.BFQMApp?.selectedTreeElement);

    const title = page.locator('#bfFormTitle');
    const original = await title.inputValue();
    await title.fill('Undo marker check');
    await expect(page.locator('#bfFormTitle').locator('..')).toHaveClass(/bfng-field-modified/);
    await expect(page.locator('#bfQuickModeRoot > a')).toHaveClass(/bfng-tree-modified/);

    await title.press('Control+z');
    await expect(title).toHaveValue(original);
    await expect(page.locator('#bfFormTitle').locator('..')).not.toHaveClass(/bfng-field-modified/);
    await expect(page.locator('#bfQuickModeRoot > a')).not.toHaveClass(/bfng-tree-modified/);

    await title.press('Control+y');
    await expect(title).toHaveValue('Undo marker check');
    await expect(page.locator('#bfQuickModeRoot > a')).toHaveClass(/bfng-tree-modified/);

    await page.locator('#bfNewPageButton').click();
    await page.locator('#bfQuickModeRoot > a').click();
    await expect(title).toHaveValue('Undo marker check');
    await expect(page.locator('#bfFormTitle').locator('..')).toHaveClass(/bfng-field-modified/);

    const selectNode = async (type) => {
        const id = await page.evaluate((wanted) => [...document.querySelectorAll('#bfElementExplorer li.jstree-node')]
            .map((node) => node.id)
            .find((nodeId) => window.BFQMApp.treeModel.getNodeType(window.BFQMApp.treeModel.find(nodeId)) === wanted), type);
        await page.locator(`[id="${id}"] > a`).click();
    };
    await selectNode('page');
    await page.locator('#bfNewSectionButton').click();
    await selectNode('section');
    await page.locator('#bfNewElementButton').click();
    await selectNode('element');

    const label = page.locator('#bfElementLabel');
    const originalLabel = await label.inputValue();
    await label.fill('Element undo check');
    await expect(label.locator('..')).toHaveClass(/bfng-field-modified/);
    await label.press('Control+z');
    await expect(label).toHaveValue(originalLabel);
    await label.press('Control+y');
    await expect(label).toHaveValue('Element undo check');
    await selectNode('section');
    await selectNode('element');
    await expect(label).toHaveValue('Element undo check');
    await expect(label.locator('..')).toHaveClass(/bfng-field-modified/);
    await page.screenshot({ path: 'test-results/quickmode-undo-1536x864.png' });
});
