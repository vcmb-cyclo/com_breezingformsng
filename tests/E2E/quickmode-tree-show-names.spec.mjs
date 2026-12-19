import { test, expect } from '@playwright/test';
import { loginAsAdmin } from './login.mjs';

test.use({ viewport: { width: 1536, height: 760 }, deviceScaleFactor: 1.25 });

const NEW_FORM = 'administrator/index.php?option=com_breezingformsng&task=quickmode.display&form=0';

test('the tree settings switch shows element names instead of labels and is kept after a reload', async ({ page }) => {
    await page.route('**/plg_system_guidedtours/**', (route) => route.abort());
    await page.goto('administrator/index.php');
    await loginAsAdmin(page);
    const declineStatistics = page.getByRole('button', { name: 'No', exact: true });
    if (await declineStatistics.isVisible()) {
        await declineStatistics.click();
    }

    await page.goto(NEW_FORM);
    await page.waitForFunction(() => window.BFQMApp?.selectedTreeElement);
    await page.locator('#bfNewPageButton').click();
    const pageNode = page.locator('#bfElementExplorer li.jstree-node li.jstree-node').first();
    await expect(pageNode).toBeVisible();
    const pageId = await pageNode.getAttribute('id');
    const pageName = await page.evaluate((id) => window.BFQMApp.treeModel.find(id).properties.name, pageId);
    const label = (await pageNode.locator('> a').innerText()).trim();
    expect(label).not.toBe(pageName);

    // An element too: a section, then an element in it.
    await pageNode.locator('> a').click();
    await page.locator('#bfNewSectionButton').click();
    const sectionNode = pageNode.locator('li.jstree-node').first();
    await expect(sectionNode).toBeVisible();
    await sectionNode.locator('> a').click({ button: 'right' });
    await page.locator('.vakata-context a', { hasText: 'Add an element' }).click();
    await page.locator('#bfElementTypePanel #bfElementTypeOption-bfElementTypeEmail').click();
    const elementNode = sectionNode.locator('li.jstree-node').first();
    await expect(elementNode).toBeVisible();
    const elementId = await elementNode.getAttribute('id');
    const elementName = await page.evaluate((id) => window.BFQMApp.treeModel.find(id).properties.bfName, elementId);
    expect(elementName).toBeTruthy();
    const elementLabel = (await elementNode.locator('> a').innerText()).trim();
    expect(elementLabel).not.toBe(elementName);

    await page.locator('.bfng-tree-toolbar__settings button').click();
    await page.locator('#treeShowNames').check();
    await expect(pageNode.locator('> a')).toHaveText(pageName);
    await expect(elementNode.locator('> a')).toHaveText(elementName);

    await page.locator('#treeShowNames').uncheck();
    await expect(pageNode.locator('> a')).toHaveText(label);
    await expect(elementNode.locator('> a')).toHaveText(elementLabel);

    // Kept in this browser: after a reload the switch is on and the tree shows names.
    await page.locator('#treeShowNames').check();
    await page.goto(NEW_FORM);
    await page.waitForFunction(() => window.BFQMApp?.selectedTreeElement);
    await expect(page.locator('#treeShowNames')).toBeChecked();
    const root = page.locator('#bfElementExplorer > .jstree-container-ul > .jstree-node > a');
    await expect(root).toHaveText(await page.evaluate(() => window.BFQMApp.dataObject.properties.name));
});
