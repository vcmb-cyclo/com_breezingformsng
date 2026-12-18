import { expect, test } from '@playwright/test';
import { loginAsAdmin } from './login.mjs';

const ADMIN = 'administrator/index.php';

function ready(page) {
    return page.waitForFunction(() => window.BFQMApp?.selectedTreeElement);
}

async function selectNode(page, nodeId) {
    await page.locator(`[id="${nodeId}"] > a`).click();
    await page.waitForFunction((id) => window.BFQMApp.selectedTreeElement.attributes.id === id, nodeId);
}

test('the Scripts tab shows the number of scripts while the element has an initialisation or action script', async ({ page }, testInfo) => {
    test.setTimeout(120000);
    await page.setViewportSize({ width: 1280, height: 720 });
    await page.route('**/plg_system_guidedtours/**', (route) => route.abort());
    await page.goto(ADMIN);
    await loginAsAdmin(page);
    await page.goto(`${ADMIN}?option=com_breezingformsng&task=quickmode.display&form=0`);
    await ready(page);

    await page.locator('#bfNewPageButton').click();
    await selectNode(page, 'bfQuickModePage1');
    await page.locator('#bfNewSectionButton').click();
    await page.waitForFunction(() => window.BFQMApp.treeModel.getNodeType(window.BFQMApp.selectedTreeElement) === 'section');
    await page.locator('#bfNewElementButton').click();
    await page.waitForFunction(() => window.BFQMApp.treeModel.getNodeType(window.BFQMApp.selectedTreeElement) === 'element');
    await page.locator('#bfElementTypeButton').click();
    await page.locator('#bfElementTypeList .bfng-type-icon--bfElementTypeText').first().click();
    const elementId = await page.evaluate(() => window.BFQMApp.selectedTreeElement.attributes.id);

    const badge = page.locator('#bfScriptBadge');
    await expect(badge).toBeHidden();

    await page.locator('#fragment-5-tab').click();
    await page.locator('#bfInitTypeCustom').check();
    await expect(badge).toBeVisible();
    await expect(badge).toHaveText('1');
    await expect(badge).toHaveAttribute('title', /\S/);
    await page.locator('#bfActionTypeCustom').check();
    await expect(badge).toHaveText('2');
    await expect(badge).toHaveAttribute('title', /.+, .+/);
    await page.locator('#menutab .bfng-tabs').screenshot({ path: testInfo.outputPath('badge-light.png') });
    await page.evaluate(() => document.documentElement.setAttribute('data-bs-theme', 'dark'));
    await page.locator('#menutab .bfng-tabs').screenshot({ path: testInfo.outputPath('badge-dark.png') });

    await selectNode(page, 'bfQuickModeRoot');
    await expect(badge).toBeHidden();
    await selectNode(page, elementId);
    await expect(badge).toBeVisible();

    await page.locator('#fragment-5-tab').click();
    await page.locator('#bfInitTypeNone').check();
    await page.locator('#bfActionTypeNone').check();
    await expect(badge).toBeHidden();
});
