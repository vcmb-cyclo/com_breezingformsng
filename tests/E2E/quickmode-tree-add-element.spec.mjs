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
const panel = (page) => page.locator('#bfElementTypePanel');
const entry = (page) => page.locator('.vakata-context a', { hasText: 'Add an element' });

const childTypes = (page, id) => page.evaluate((section) => (window.BFQMApp.treeModel.find(section).children || [])
    .map((node) => node.properties.bfType), id);

async function save(page) {
    const reloaded = page.waitForEvent('load', { timeout: 60000 });
    await page.locator('joomla-toolbar-button[task="save"] button').click();
    await reloaded;
    await ready(page);
}

test('the page and section menus add the chosen element type to that page or section, by mouse and by keyboard', async ({ page }) => {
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
    await page.locator('#bfFormName').fill(`AddFromMenu${stamp}`);
    await page.locator('#bfFormTitle').fill(`Add from menu ${stamp}`);
    await page.locator('#bfNewPageButton').click();
    await expect.poll(async () => (await nodeIds(page, 'page')).length).toBe(1);
    const [pageId] = await nodeIds(page, 'page');
    // Two sections: the element must land in the one that was right-clicked.
    for (const count of [1, 2]) {
        await anchor(page, pageId).click();
        await page.locator('#bfNewSectionButton').click();
        await expect.poll(async () => (await nodeIds(page, 'section')).length).toBe(count);
    }
    const [first, second] = await nodeIds(page, 'section');

    // A page offers it too, next to the entries it already had: the element joins the page itself.
    await anchor(page, pageId).click({ button: 'right' });
    await expect(page.locator('.vakata-context i.icon-trash')).toBeVisible();
    await expect(entry(page)).toBeVisible();
    await entry(page).click();
    await expect(panel(page)).toBeVisible();
    await panel(page).locator('#bfElementTypeOption-bfElementTypeEmail').click();
    await expect.poll(() => childTypes(page, pageId)).toContain('bfTextfield');
    expect(await childTypes(page, first)).toEqual([]);
    expect(await childTypes(page, second)).toEqual([]);

    await anchor(page, first).click({ button: 'right' });
    for (const icon of ['icon-pencil-alt', 'icon-plus', 'icon-copy', 'icon-trash']) {
        await expect(page.locator(`.vakata-context i.${icon}`)).toBeVisible();
    }
    await page.screenshot({ path: 'test-results/add-element-menu.png' });
    await entry(page).click();
    await expect(panel(page)).toBeVisible();
    await expect(panel(page).getByRole('combobox')).toBeFocused();
    await expect(panel(page).locator('[aria-selected="true"]')).toHaveCount(0);
    await page.screenshot({ path: 'test-results/add-element-panel.png' });
    await page.emulateMedia({ colorScheme: 'dark' });
    await page.evaluate(() => document.documentElement.setAttribute('data-bs-theme', 'dark'));
    await page.screenshot({ path: 'test-results/add-element-panel-dark.png' });
    await page.keyboard.press('Escape');
    await anchor(page, first).click({ button: 'right' });
    await expect(entry(page)).toBeVisible();
    await page.screenshot({ path: 'test-results/add-element-menu-dark.png' });
    await entry(page).click();
    await panel(page).locator('#bfElementTypeOption-bfElementTypeTextarea').click();
    await expect.poll(() => childTypes(page, first)).toEqual(['bfTextarea']);
    expect(await childTypes(page, second)).toEqual([]);

    // Keyboard only: Shift+F10, arrows to the entry, type a search, Enter.
    await anchor(page, second).click();
    // The menu can open upwards under the pointer near the viewport bottom.
    // Keep hover from changing the active entry during the keyboard-only journey.
    await page.mouse.move(0, 0);
    await anchor(page, second).focus();
    await page.keyboard.press('Shift+F10');
    await expect(page.locator('.vakata-context a').first()).toBeFocused();
    await page.keyboard.press('ArrowDown');
    await expect(page.locator('.vakata-context li.vakata-context-hover > a')).toContainText('Add an element');
    await page.keyboard.press('Enter');
    await expect(panel(page).getByRole('combobox')).toBeFocused();
    // Escape adds nothing and gives the focus back to the section.
    await page.keyboard.press('Escape');
    await expect(panel(page)).toBeHidden();
    await expect(anchor(page, second)).toBeFocused();
    await page.keyboard.press('Shift+F10');
    await expect(page.locator('.vakata-context a').first()).toBeFocused();
    await page.keyboard.press('ArrowDown');
    await page.keyboard.press('Enter');
    await expect(panel(page).getByRole('combobox')).toBeFocused();
    await page.keyboard.type('radio');
    await page.keyboard.press('Enter');
    await expect.poll(() => childTypes(page, second)).toEqual(['bfRadioGroup']);
    // A second element follows the first one in the same section.
    await anchor(page, second).click({ button: 'right' });
    await entry(page).click();
    await panel(page).locator('#bfElementTypeOption-bfElementTypeEmail').click();
    await expect.poll(() => childTypes(page, second)).toEqual(['bfRadioGroup', 'bfTextfield']);

    await save(page);
    await page.reload();
    await ready(page);
    const saved = await nodeIds(page, 'section');
    expect(await childTypes(page, saved[0])).toEqual(['bfTextarea']);
    expect(await childTypes(page, saved[1])).toEqual(['bfRadioGroup', 'bfTextfield']);
});
