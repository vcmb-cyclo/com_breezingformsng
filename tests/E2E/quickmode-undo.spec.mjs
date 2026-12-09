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
    const elementId = await page.evaluate(() => window.BFQMApp.selectedTreeElement.attributes.id);
    await label.fill('Element undo check');
    await expect(label.locator('..')).toHaveClass(/bfng-field-modified/);
    await label.press('Control+z');
    await expect(label).toHaveValue(originalLabel);
    await label.press('Control+y');
    await expect(label).toHaveValue('Element undo check');
    await selectNode('section');
    await expect(page.locator(`[id="${elementId}"] > a`)).toHaveText('Element undo check');
    await selectNode('element');
    await expect(label).toHaveValue('Element undo check');
    await expect(label.locator('..')).toHaveClass(/bfng-field-modified/);
    await page.screenshot({ path: 'test-results/quickmode-undo-1536x864.png' });
});

async function openNewForm(page) {
    await page.route('**/plg_system_guidedtours/**', (route) => route.abort());
    await page.goto('administrator/index.php');
    await loginAsAdmin(page);
    const declineStatistics = page.getByRole('button', { name: 'No', exact: true });
    if (await declineStatistics.isVisible()) {
        await declineStatistics.click();
    }
    await page.goto('administrator/index.php?option=com_breezingformsng&task=quickmode.display&form=0');
    await page.waitForFunction(() => window.BFQMApp?.selectedTreeElement);
}

test('Ctrl+Z in a field outside the history keeps the undo of the browser', async ({ page }) => {
    await openNewForm(page);
    const title = page.locator('#bfFormTitle');
    await title.fill('Kept title');
    await title.press('Tab');

    // The form search is only shown in debug mode.
    await page.evaluate(() => { document.querySelector('.bfng-form-search').hidden = false; });
    const search = page.locator('#bfFormSearch');
    await search.pressSequentially('abc');
    await search.press('Control+z');

    await expect(search).not.toHaveValue('abc');
    await expect(title).toHaveValue('Kept title');
});

// Away from a text field, so that the keys reach the history of the form.
async function history(page, keys) {
    await page.evaluate(() => document.activeElement?.blur());
    await page.keyboard.press(keys);
}

test('The undo button follows the history, the keys bring a deleted page back', async ({ page }) => {
    await openNewForm(page);
    const nodes = page.locator('#bfElementExplorer li.jstree-node');
    await expect(page.locator('#bfRedoButton')).toHaveCount(0);
    const undo = page.locator('#bfUndoButton');
    await expect(undo).toBeDisabled();
    const before = await nodes.count();
    await page.locator('#bfNewPageButton').click();
    await expect(nodes).toHaveCount(before + 1);
    await expect(undo).toBeEnabled();
    await undo.click();
    await expect(nodes).toHaveCount(before);
    await expect(undo).toBeDisabled();
    await history(page, 'Control+y');
    await expect(nodes).toHaveCount(before + 1);

    const pageId = await page.evaluate(() => window.BFQMApp.treeModel.getChildren(window.BFQMApp.dataObject).at(-1).attributes.id);
    page.on('dialog', (dialog) => dialog.accept());
    await page.locator(`[id="${pageId}"] > a`).click({ button: 'right' });
    await page.locator('.vakata-context a').filter({ hasText: 'Delete' }).click();
    await expect(nodes).toHaveCount(before);
    await page.keyboard.press('Control+z');
    await expect(nodes).toHaveCount(before + 1);
});

test('Undo brings back the properties of the form shown in the panel', async ({ page }) => {
    await openNewForm(page);
    const fields = ['#bfFormDescription', '#bfFormMailRecipient'];
    const originals = [];

    for (const field of fields) {
        originals.push(await page.locator(field).inputValue());
    }

    const notification = page.locator('#bfFormMailNotification');
    const notified = await notification.isChecked();

    await page.locator('#bfFormDescription').fill('A new description');
    await page.locator('#bfFormDescription').press('Tab');
    await page.locator('#bfFormMailRecipient').fill('undo@example.invalid');
    await page.locator('#bfFormMailRecipient').press('Tab');
    await notification.setChecked(!notified);

    for (let step = 0; step < 3; step++) {
        await history(page, 'Control+z');
    }

    for (const [index, field] of fields.entries()) {
        await expect(page.locator(field)).toHaveValue(originals[index]);
    }

    await expect(notification).toBeChecked({ checked: notified });

    for (let step = 0; step < 3; step++) {
        await history(page, 'Control+y');
    }

    await expect(page.locator('#bfFormDescription')).toHaveValue('A new description');
    await expect(page.locator('#bfFormMailRecipient')).toHaveValue('undo@example.invalid');
    await expect(notification).toBeChecked({ checked: !notified });
});

test('Undo does not mark a page that was only visited', async ({ page }) => {
    await openNewForm(page);
    const select = async (id) => {
        await page.locator(`[id="${id}"] > a`).click();
        await page.waitForFunction((nodeId) => window.BFQMApp.selectedTreeElement.attributes.id === nodeId, id);
    };
    await page.locator('#bfNewPageButton').click();
    await select('bfQuickModeRoot');
    await page.locator('#bfNewPageButton').click();
    await page.waitForFunction(() => window.BFQMApp.treeModel.find('bfQuickModePage2'));
    await select('bfQuickModeRoot');
    // Like a form stored earlier: page 2 does not hold all its settings yet.
    await page.evaluate(() => {
        const properties = window.BFQMApp.treeModel.find('bfQuickModePage2').properties;
        delete properties.title;
        delete properties.title_translation;
        delete properties.name;
        window.BFQMApp.history.initialize();
    });

    const change = async (value) => {
        await page.locator('#bfPageTitle').fill(value);
        await page.locator('#bfPageTitle').press('Tab');
    };
    await select('bfQuickModePage1');
    await change('First change');
    await select('bfQuickModePage2');
    await select('bfQuickModePage1');
    await change('Second change');

    const visited = page.locator('[id="bfQuickModePage2"] > a');
    for (const keys of ['Control+z', 'Control+z', 'Control+y', 'Control+y']) {
        await history(page, keys);
        await expect(visited).toBeVisible();
        await expect(visited).not.toHaveClass(/bfng-tree-modified/);
    }
});

test('Redo after undoing back to the start keeps Save enabled and the change count', async ({ page }) => {
    test.setTimeout(120000);
    await openNewForm(page);
    // The change count only exists on a saved form.
    await page.locator('#bfFormName').fill(`RedoDirty${Date.now()}`);
    const reloaded = page.waitForEvent('load', { timeout: 60000 });
    await page.locator('joomla-toolbar-button[task="save"] button').click();
    await reloaded;
    await page.waitForFunction(() => window.BFQMApp?.selectedTreeElement);
    const title = page.locator('#bfFormTitle');
    const save = page.locator('joomla-toolbar-button[task="save"]');
    const count = page.locator('#bfSaveChangeCount');
    const badge = page.locator('#bfUnsavedBadge');

    await title.fill('Redo dirty check');
    await expect(save.locator('button')).toBeEnabled();
    await expect(count).toBeVisible();

    await title.press('Control+z');
    await expect(title).not.toHaveValue('Redo dirty check');
    await expect(count).toBeHidden();
    await expect(badge).toBeHidden();
    await expect(save.locator('button')).toBeDisabled();

    await page.locator('#bfQuickModeRoot > a').press('Control+y');
    await expect(page.locator('#bfFormTitle')).toHaveValue('Redo dirty check');
    // The dirty check polls every 500 ms: wait past several ticks.
    await page.waitForTimeout(1500);
    await expect(badge).toBeVisible();
    await expect(count).toBeVisible();
    await expect(count).toHaveText('1');
    await expect(save.locator('button')).toBeEnabled();
});
