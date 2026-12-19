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

test('the Scripts tab shows a script indicator while the element has an initialisation or action script', async ({ page }, testInfo) => {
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
    await expect(badge).toHaveText('S');
    await expect(badge).toHaveAttribute('title', /\S/);
    await page.locator('#bfActionTypeCustom').check();
    await expect(badge).toHaveText('S');
    await expect(badge).toHaveAttribute('title', /.+; .+/);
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

    // Hidden custom code remains persisted and takes precedence over an active library.
    await page.locator('#bfInitTypeCustom').check();
    await page.evaluate(async () => {
        const { JoomlaEditor } = await import('editor-api');
        JoomlaEditor.get('bfInitCode').setValue('function retained_custom_init(element) { return element; }');
    });
    await page.locator('#bfInitTypeNone').check();
    await expect(badge).toHaveText('S!');
    await expect(badge).toHaveClass(/bfng-indicator-warning/);
    await page.locator('#bfInitTypeLibrary').check();
    await expect(badge).toHaveText('S!');
    const stored = await page.evaluate(() => ({
        name: window.BFQMApp.selectedTreeElement.properties.bfName,
        code: window.BFQMApp.selectedTreeElement.properties.initCode,
    }));
    await selectNode(page, 'bfQuickModeRoot');
    await page.locator('#bfFormName').fill(`Indicators${Date.now()}`);
    await page.locator('#bfFormTitle').fill('Indicator persistence test');
    await page.locator('joomla-toolbar-button[task="save"] button').click();
    await page.waitForURL(/[?&]form=[1-9]\d*/);
    await ready(page);
    const restoredId = await page.evaluate((name) => {
        const app = window.BFQMApp;
        return window.JQuery('#bfElementExplorer').jstree(true).get_json('#', { flat: true })
            .map(entry => app.treeModel.find(entry.id)).find(node => node.properties?.bfName === name)?.attributes.id;
    }, stored.name);
    expect(restoredId).toBeTruthy();
    await selectNode(page, restoredId);
    await expect(badge).toHaveText('S!');
    expect(await page.evaluate(() => window.BFQMApp.selectedTreeElement.properties.initCode)).toBe(stored.code);
});
