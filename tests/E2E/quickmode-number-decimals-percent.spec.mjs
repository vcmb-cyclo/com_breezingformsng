import { test, expect } from '@playwright/test';
import { loginAsAdmin } from './login.mjs';

test.use({ viewport: { width: 1536, height: 760 }, deviceScaleFactor: 1.25 });

const NEW_FORM = 'administrator/index.php?option=com_breezingformsng&task=quickmode.display&form=0';

const ready = (page) => page.waitForFunction(() => window.BFQMApp?.selectedTreeElement);

test('a number field keeps its decimals and its percentage choice after a save', async ({ page }) => {
    test.setTimeout(120000);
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
    await page.locator('#bfFormName').fill(`NumberPercent${stamp}`);
    await page.locator('#bfFormTitle').fill(`Number percent ${stamp}`);
    await page.locator('#bfNewPageButton').click();
    await page.locator('[id="bfQuickModePage1"] > a').click();
    await page.locator('#bfNewSectionButton').click();
    await page.waitForFunction(() => window.BFQMApp.treeModel.getNodeType(window.BFQMApp.selectedTreeElement) === 'section');
    await page.locator('#bfNewElementButton').click();
    await page.waitForFunction(() => window.BFQMApp.treeModel.getNodeType(window.BFQMApp.selectedTreeElement) === 'element');
    await page.locator('#bfElementTypeButton').click();
    await page.locator('#bfElementTypeList .bfng-type-icon--bfElementTypeNumberInput').first().click();
    const elementId = await page.evaluate(() => window.BFQMApp.selectedTreeElement.attributes.id);

    await page.locator('#fragment-2-tab').click();
    await expect(page.locator('label[for="bfElementNumberInputAdvancedDecimals"]')).toBeVisible();
    await page.locator('#bfElementNumberInputAdvancedDecimals').fill('2');
    await page.locator('#bfElementNumberInputAdvancedPercent').check();

    await page.locator('joomla-toolbar-button[task="save"] button').click();
    await page.waitForURL(/[?&]form=[1-9]\d*/);
    await ready(page);

    const saved = await page.evaluate((id) => {
        const properties = window.BFQMApp.treeModel.find(id).properties;
        return { decimals: properties.decimals, percent: properties.percent };
    }, elementId);
    expect(saved).toEqual({ decimals: '2', percent: true });

    await page.locator(`[id="${elementId}"] > a`).click();
    await page.locator('#fragment-2-tab').click();
    await expect(page.locator('#bfElementNumberInputAdvancedDecimals')).toHaveValue('2');
    await expect(page.locator('#bfElementNumberInputAdvancedPercent')).toBeChecked();
});
