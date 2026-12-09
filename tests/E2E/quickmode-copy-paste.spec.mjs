import { test, expect } from '@playwright/test';
import { loginAsAdmin } from './login.mjs';

test.use({ viewport: { width: 1536, height: 760 }, deviceScaleFactor: 1.25 });

const NEW_FORM = 'administrator/index.php?option=com_breezingformsng&task=quickmode.display&form=0';

const ready = (page) => page.waitForFunction(() => window.BFQMApp?.selectedTreeElement);

async function nodeId(page, type) {
    const node = await page.waitForFunction((wanted) => [...document.querySelectorAll('#bfElementExplorer li.jstree-node')]
        .map((item) => item.id)
        .find((id) => window.BFQMApp.treeModel.getNodeType(window.BFQMApp.treeModel.find(id)) === wanted), type);

    return node.jsonValue();
}

const anchor = (page, id) => page.locator(`[id="${id}"] > a`);

async function menu(page, id, command) {
    await anchor(page, id).click({ button: 'right' });
    await page.locator('.vakata-context a', { hasText: command }).click();
}

const elements = (page) => page.evaluate(() => window.BFQMApp.treeModel.getElements()
    .map((node) => ({ name: node.properties.bfName, label: node.properties.label })));

// The editor reloads itself once saved: wait for that load before going on.
async function save(page) {
    const reloaded = page.waitForEvent('load', { timeout: 60000 });
    await page.locator('joomla-toolbar-button[task="save"] button').click();
    await reloaded;
    await ready(page);
}

test('a section copied in one form is pasted into another and survives a save', async ({ page }) => {
    await page.route('**/plg_system_guidedtours/**', (route) => route.abort());
    await page.goto('administrator/index.php');
    await loginAsAdmin(page);
    const declineStatistics = page.getByRole('button', { name: 'No', exact: true });
    if (await declineStatistics.isVisible()) {
        await declineStatistics.click();
    }
    const stamp = Date.now();

    // The destination form, saved with one page.
    await page.goto(NEW_FORM);
    await ready(page);
    await page.locator('#bfFormName').fill(`PasteTarget${stamp}`);
    await page.locator('#bfFormTitle').fill(`Paste target ${stamp}`);
    await page.locator('#bfNewPageButton').click();
    await page.locator('joomla-toolbar-button[task="save"] button').click();
    await page.waitForURL(/[?&]form=[1-9]\d*/);
    await ready(page);
    const target = page.url();

    // The source form: a section holding one named field.
    await page.goto(NEW_FORM);
    await ready(page);
    await page.locator('#bfFormName').fill(`PasteSource${stamp}`);
    await page.locator('#bfFormTitle').fill(`Paste source ${stamp}`);
    await page.locator('#bfNewPageButton').click();
    await anchor(page, await nodeId(page, 'page')).click();
    await page.locator('#bfNewSectionButton').click();
    await anchor(page, await nodeId(page, 'section')).click();
    await page.locator('#bfNewElementButton').click();
    await anchor(page, await nodeId(page, 'element')).click();
    await page.locator('#bfElementLabel').fill('Copied field');
    await page.locator('#bfElementName').fill('copied_field');
    await anchor(page, await nodeId(page, 'section')).click();
    await anchor(page, await nodeId(page, 'section')).click({ button: 'right' });
    await expect(page.locator('.vakata-context i.icon-copy')).toBeVisible();
    await page.screenshot({ path: 'test-results/quickmode-tree-menu-section.png' });
    await page.locator('.vakata-context a', { hasText: 'Copy' }).click();

    page.on('dialog', (dialog) => dialog.accept());
    await page.goto(target);
    await ready(page);
    await anchor(page, await nodeId(page, 'page')).click({ button: 'right' });
    for (const icon of ['icon-pencil-alt', 'icon-clipboard', 'icon-trash']) {
        await expect(page.locator(`.vakata-context i.${icon}`)).toBeVisible();
    }
    await page.screenshot({ path: 'test-results/quickmode-tree-menu.png' });
    await page.keyboard.press('Escape');
    await menu(page, await nodeId(page, 'page'), 'Paste');
    expect(await elements(page)).toEqual([{ name: 'copied_field', label: 'Copied field' }]);

    await save(page);
    await page.reload();
    await ready(page);
    expect(await elements(page)).toEqual([{ name: 'copied_field', label: 'Copied field' }]);

    // A second paste finds the name taken, even typed just before and in another case.
    await anchor(page, await nodeId(page, 'element')).click();
    await page.locator('#bfElementName').fill('Copied_Field');
    await menu(page, await nodeId(page, 'page'), 'Paste');
    const names = (await elements(page)).map((element) => element.name.toLowerCase());
    expect(new Set(names).size).toBe(2);

    // Both fields keep their own stored element, which only a second save can tell.
    await save(page);
    await anchor(page, await nodeId(page, 'element')).click();
    await page.locator('#bfElementLabel').fill('Renamed label');
    await anchor(page, await nodeId(page, 'page')).click();
    await save(page);
    expect(await elements(page)).toHaveLength(2);
    // The editor reads its own tree: the stored rows are what a lost field leaves.
    const stored = await page.evaluate(() => window.BFQMApp.treeModel.getElements().map((node) => node.properties.dbId));
    expect(new Set(stored).size).toBe(2);
    await page.screenshot({ path: 'test-results/quickmode-copy-paste.png' });
});
