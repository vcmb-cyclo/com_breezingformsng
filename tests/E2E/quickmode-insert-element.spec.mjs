import { execFileSync } from 'node:child_process';
import { readFileSync } from 'node:fs';
import { expect, test } from '@playwright/test';

const ADMIN = 'administrator/index.php';
const EDITOR = `${ADMIN}?option=com_breezingformsng&task=quickmode.display&form=`;
const ready = page => page.waitForFunction(() => window.BFQMApp?.selectedTreeElement);
const selected = page => page.evaluate(() => window.BFQMApp.selectedTreeElement.attributes.id);

async function select(page, id) {
    await page.locator(`[id="${id}"] > .jstree-anchor`).click();
    await expect.poll(() => selected(page)).toBe(id);
}

async function save(page) {
    await Promise.all([page.waitForEvent('load'), page.locator('joomla-toolbar-button[task="save"] button').click()]);
    await ready(page);
}

test('both element commands insert a sibling after the selection and persist its order', async ({ page }, testInfo) => {
    await page.route('**/plg_system_guidedtours/**', route => route.abort());
    await page.goto(ADMIN);
    await page.locator('input[name="username"]').fill(process.env.BFNG_E2E_USER);
    await page.locator('input[name="passwd"]').fill(process.env.BFNG_E2E_PASSWORD);
    await Promise.all([page.waitForNavigation(), page.locator('button[type="submit"]').click()]);
    let formId;
    try {
        await page.goto(EDITOR + '0');
        await ready(page);
        await page.fill('#bfFormTitle', 'E2E insert after selection');
        await page.fill('#bfFormName', 'e2e_insert_after_selection');
        await page.locator('#bfNewPageButton').click();
        await select(page, 'bfQuickModePage1');
        await page.locator('#bfNewSectionButton').click();
        await page.waitForFunction(() => window.BFQMApp.treeModel.getNodeType(window.BFQMApp.selectedTreeElement) === 'section');
        const sectionId = await selected(page);
        await page.locator('#bfNewElementButton').click();
        await page.waitForFunction(() => window.BFQMApp.treeModel.getNodeType(window.BFQMApp.selectedTreeElement) === 'element');
        const first = await selected(page);
        const addLabel = await page.evaluate(() => Joomla.Text._('COM_BREEZINGFORMSNG_QM_TREE_ADD_ELEMENT'));
        await page.fill('#bfElementLabel', 'Keep this label');
        await page.locator('#bfNewElementButton').click();
        await expect.poll(() => selected(page)).not.toBe(first);
        const last = await selected(page);
        await select(page, first);

        // Right click the actual field, then choose its new sibling's type.
        await page.locator(`[id="${first}"] > .jstree-anchor`).click({ button: 'right' });
        await page.locator('.vakata-context:visible').getByText(addLabel, { exact: true }).click();
        await page.locator('#bfElementTypeList .bfng-type-icon--bfElementTypeText').first().click();
        await expect.poll(() => selected(page)).not.toBe(first);
        const middle = await selected(page);
        const order = () => page.evaluate(id => window.BFQMApp.treeModel.find(id).children.map(child => child.attributes.id), sectionId);
        await expect.poll(order).toEqual([first, middle, last]);
        await page.locator('#bfUndoButton').click();
        await expect.poll(order).toEqual([first, last]);
        await page.evaluate(() => window.BFQMApp.history.redo());
        await expect.poll(order).toEqual([first, middle, last]);

        // The same context action remains available using Shift+F10.
        await select(page, middle);
        await page.locator(`[id="${middle}"] > .jstree-anchor`).press('Shift+F10');
        await page.locator('.vakata-context:visible').getByText(addLabel, { exact: true }).click();
        await page.locator('#bfElementTypeList .bfng-type-icon--bfElementTypeText').first().click();
        await expect.poll(() => selected(page)).not.toBe(middle);
        const keyboardAdded = await selected(page);
        const expected = [first, middle, keyboardAdded, last];
        await expect.poll(order).toEqual(expected);
        await save(page);
        formId = new URL(page.url()).searchParams.get('form');
        expect(Number(formId)).toBeGreaterThan(0);
        await page.reload();
        await ready(page);
        await expect.poll(order).toEqual(expected);
        await select(page, first);
        await expect(page.locator('#bfElementLabel')).toHaveValue('Keep this label');
        // Reserve 120 CSS pixels for browser chrome/taskbar on the reference displays.
        for (const [width, height] of [[1280, 600], [1536, 744], [390, 700]]) {
            await page.setViewportSize({ width, height });
            for (const theme of ['light', 'dark']) {
                await page.evaluate(value => document.documentElement.setAttribute('data-bs-theme', value), theme);
                await page.locator(`[id="${first}"] > .jstree-anchor`).click({ button: 'right' });
                const menu = page.locator('.vakata-context:visible');
                await expect(menu.getByText(addLabel, { exact: true })).toBeVisible();
                const bounds = await menu.boundingBox();
                expect(bounds.x).toBeGreaterThanOrEqual(0);
                expect(bounds.x + bounds.width).toBeLessThanOrEqual(width);
                await page.screenshot({ path: testInfo.outputPath(`insert-${width}-${theme}.png`) });
                await page.keyboard.press('Escape');
                await expect(menu).toHaveCount(0);
            }
        }
    } finally {
        if (formId) {
            execFileSync('docker', ['exec', '-i', process.env.BFNG_E2E_CONTAINER, 'php', '--', 'delete-form', formId], {
                input: readFileSync(new URL('./db.php', import.meta.url)),
            });
        }
    }
});
