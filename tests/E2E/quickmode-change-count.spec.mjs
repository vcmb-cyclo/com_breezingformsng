import { execFileSync } from 'node:child_process';
import { readFileSync } from 'node:fs';
import { expect, test } from '@playwright/test';

const ADMIN = 'administrator/index.php';
const ready = page => page.waitForFunction(() => window.BFQMApp?.selectedTreeElement);
async function save(page) {
    await Promise.all([page.waitForEvent('load'), page.locator('joomla-toolbar-button[task="save"] button').click()]);
    await ready(page);
}
async function chooseType(page, type) {
    await page.locator('#bfElementTypeButton').click();
    await page.locator(`#bfElementTypeList .bfng-type-icon--${type}`).first().click();
}
async function selectElement(page) {
    const id = await page.evaluate(() => window.BFQMApp.treeModel.getElements()[0].attributes.id);
    await page.locator(`[id="${id}"] > .jstree-anchor`).click();
}

test('the change badge counts one functional action per undo step', async ({ page }) => {
    await page.route('**/plg_system_guidedtours/**', route => route.abort());
    await page.goto(ADMIN);
    await page.locator('input[name="username"]').fill(process.env.BFNG_E2E_USER);
    await page.locator('input[name="passwd"]').fill(process.env.BFNG_E2E_PASSWORD);
    await Promise.all([page.waitForNavigation(), page.locator('button[type="submit"]').click()]);
    let formId;
    try {
        await page.goto(`${ADMIN}?option=com_breezingformsng&task=quickmode.display&form=0`);
        await ready(page);
        await page.fill('#bfFormTitle', 'E2E functional change count');
        await page.fill('#bfFormName', 'e2e_functional_change_count');
        await page.locator('#bfNewPageButton').click();
        await page.locator('[id="bfQuickModePage1"] > .jstree-anchor').click();
        await page.locator('#bfNewElementButton').click();
        await page.waitForFunction(() => window.BFQMApp.treeModel.getNodeType(window.BFQMApp.selectedTreeElement) === 'element');
        await save(page);
        formId = new URL(page.url()).searchParams.get('form');
        expect(Number(formId)).toBeGreaterThan(0);
        await selectElement(page);
        await expect(page.locator('#bfSaveChangeCount')).toBeHidden();

        await chooseType(page, 'bfElementTypeEmail');
        await expect(page.locator('#bfSaveChangeCount')).toHaveText('1');
        await chooseType(page, 'bfElementTypeTextarea');
        await expect(page.locator('#bfSaveChangeCount')).toHaveText('2');
        await page.locator('#bfUndoButton').click();
        await expect(page.locator('#bfSaveChangeCount')).toHaveText('1');
        await page.evaluate(() => window.BFQMApp.history.redo());
        await expect(page.locator('#bfSaveChangeCount')).toHaveText('2');
        await selectElement(page);

        const originalLabel = await page.locator('#bfElementLabel').inputValue();
        await page.fill('#bfElementLabel', 'Pending label');
        await expect(page.locator('#bfSaveChangeCount')).toHaveText('3');
        await page.locator('#bfElementLabel').press('Tab');
        await expect(page.locator('#bfSaveChangeCount')).toHaveText('3');
        await page.fill('#bfElementLabel', originalLabel);
        await expect(page.locator('#bfSaveChangeCount')).toHaveText('4');
        await page.locator('#bfElementLabel').press('Tab');
        await expect(page.locator('#bfSaveChangeCount')).toHaveText('4');
        await page.locator('#bfUndoButton').click();
        await expect(page.locator('#bfSaveChangeCount')).toHaveText('3');
        await page.locator('#bfUndoButton').click();
        await expect(page.locator('#bfSaveChangeCount')).toHaveText('2');
        await save(page);
        await expect(page.locator('#bfSaveChangeCount')).toBeHidden();
    } finally {
        if (formId) {
            execFileSync('docker', ['exec', '-i', process.env.BFNG_E2E_CONTAINER, 'php', '--', 'delete-form', formId], {
                input: readFileSync(new URL('./db.php', import.meta.url)),
            });
        }
    }
});
