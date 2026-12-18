import { expect, test } from '@playwright/test';
import { loginAsAdmin } from './login.mjs';

const ADMIN = 'administrator/index.php';

test('the Scripts tab radio choices have the standard spacing and a clickable label', async ({ page }) => {
    test.setTimeout(120000);
    await page.setViewportSize({ width: 1280, height: 720 });
    await page.route('**/plg_system_guidedtours/**', (route) => route.abort());
    await page.goto(ADMIN);
    await loginAsAdmin(page);
    await page.goto(`${ADMIN}?option=com_breezingformsng&task=quickmode.display&form=0`);
    await page.waitForFunction(() => window.BFQMApp?.selectedTreeElement);

    await page.locator('#bfNewPageButton').click();
    await page.locator('[id="bfQuickModePage1"] > a').click();
    await page.locator('#bfNewSectionButton').click();
    await page.waitForFunction(() => window.BFQMApp.treeModel.getNodeType(window.BFQMApp.selectedTreeElement) === 'section');
    await page.locator('#bfNewElementButton').click();
    await page.waitForFunction(() => window.BFQMApp.treeModel.getNodeType(window.BFQMApp.selectedTreeElement) === 'element');
    await page.locator('#bfElementTypeButton').click();
    await page.locator('#bfElementTypeList .bfng-type-icon--bfElementTypeText').first().click();

    await page.locator('#fragment-5-tab').click();
    const none = page.locator('label[for="bfInitTypeNone"]');
    const library = page.locator('label[for="bfInitTypeLibrary"]');
    await expect(none).toBeVisible();
    const gap = (await library.boundingBox()).x - ((await none.boundingBox()).x + (await none.boundingBox()).width);
    expect(gap).toBeGreaterThanOrEqual(16);

    // The entry checkboxes are spaced from their label and from each other too.
    await page.locator('#bfInitTypeCustom').check();
    const formEntry = page.locator('label[for="bfInitFormEntry"]');
    const pageEntryBox = page.locator('#bfInitPageEntry');
    await expect(formEntry).toBeVisible();
    const entryGap = (await pageEntryBox.boundingBox()).x - ((await formEntry.boundingBox()).x + (await formEntry.boundingBox()).width);
    expect(entryGap).toBeGreaterThanOrEqual(16);

    await library.click();
    await expect(page.locator('#bfInitTypeLibrary')).toBeChecked();
    await page.locator('#fragment-5').screenshot({ path: 'test-results/script-radios.png' });
});
