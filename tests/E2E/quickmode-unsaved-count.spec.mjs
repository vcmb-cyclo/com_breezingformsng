import { test, expect } from '@playwright/test';
import { loginAsAdmin } from './login.mjs';

test.use({ viewport: { width: 1536, height: 760 } });

test('the badge counts the unsaved changes of the form editor', async ({ page }) => {
    test.setTimeout(120000);
    await page.route('**/plg_system_guidedtours/**', (route) => route.abort());
    await page.goto('administrator/index.php');
    await loginAsAdmin(page);
    await page.goto('administrator/index.php?option=com_breezingformsng&task=quickmode.display&form=0');
    await page.waitForFunction(() => window.BFQMApp?.selectedTreeElement);
    const badge = page.locator('#bfUnsavedBadge');
    const saveCount = page.locator('#bfSaveChangeCount');
    const node = async (type, index = 0) => {
        const found = await page.waitForFunction(([wanted, at]) => [...document.querySelectorAll('#bfElementExplorer li.jstree-node')]
            .map((item) => item.id)
            .filter((id) => window.BFQMApp.treeModel.getNodeType(window.BFQMApp.treeModel.find(id)) === wanted)[at], [type, index]);

        return page.locator(`[id="${await found.jsonValue()}"] > a`);
    };
    const save = async () => {
        const reloaded = page.waitForEvent('load', { timeout: 60000 });
        await page.locator('joomla-toolbar-button[task="save"] button').click();
        await reloaded;
        await page.waitForFunction(() => window.BFQMApp?.selectedTreeElement);
    };
    // The badge is refreshed every half second: a count must also hold afterwards.
    const shows = async (text) => {
        await expect(badge).toHaveText(text);
        await page.waitForTimeout(1200);
        await expect(badge).toHaveText(text);
    };

    await page.locator('#bfFormName').fill(`CountJourney${Date.now()}`);
    await page.locator('#bfFormTitle').fill('Count journey');
    await page.locator('#bfNewPageButton').click();
    await page.locator('#bfQuickModeRoot > a').click();
    await (await node('page')).click();
    await page.locator('#bfNewElementButton').click();
    await (await node('element')).click();
    await save();
    await page.waitForTimeout(4000);
    await expect(badge).toBeHidden();
    const saveButton = page.locator('joomla-toolbar-button[task="save"] button');
    await expect(saveButton).toBeDisabled();
    await expect(saveCount).toBeHidden();

    // Looking around is not a change.
    await (await node('page')).click();
    await (await node('element')).click();
    await page.locator('#bfQuickModeRoot > a').click();
    await page.waitForTimeout(1200);
    await expect(badge).toBeHidden();

    const title = page.locator('#bfFormTitle');
    const originalTitle = await title.inputValue();
    await title.fill('Count journey, renamed');
    await shows('1 Unsaved change');
    await expect(saveButton).toBeEnabled();
    await expect(saveCount).toHaveText('1');
    await title.fill(originalTitle);
    await expect(badge).toBeHidden();
    await expect(saveButton).toBeDisabled();
    await expect(saveCount).toBeHidden();
    await title.fill('Count journey, renamed');
    await shows('1 Unsaved change');
    await page.locator('#bfFormName').fill('CountJourneyRenamed');
    await shows('2 Unsaved changes');
    await expect(saveCount).toHaveText('2');
    await (await node('page')).click();
    await (await node('element')).click();
    await shows('2 Unsaved changes');
    await page.locator('#bfElementLabel').fill('Email');
    await shows('3 Unsaved changes');
    await page.locator('#bfQuickModeRoot > a').click();
    await shows('3 Unsaved changes');

    await page.locator('#tab-general:visible, #fragment-3-tab:visible').click();
    const option = page.locator('#fragment-3 input[type="text"]:visible').first();
    await option.fill(`${await option.inputValue()}x`);
    await shows('4 Unsaved changes');
    await page.locator('main [data-bs-toggle="tab"]:visible', { hasText: 'Properties' }).first().click();

    await page.locator('#bfNewPageButton').click();
    await shows('5 Unsaved changes');
    await page.screenshot({ path: 'test-results/unsaved-count.png' });

    await save();
    await page.waitForTimeout(4000);
    await expect(badge).toBeHidden();
});

test('the badge counts the unsaved fields of the script editor', async ({ page }) => {
    await page.route('**/plg_system_guidedtours/**', (route) => route.abort());
    await page.goto('administrator/index.php');
    await loginAsAdmin(page);
    await page.goto('administrator/index.php?option=com_breezingformsng&view=scripts');
    await page.locator('joomla-toolbar-button[task="script.add"] button').click();
    const badge = page.locator('#bf-edit-script-dirty-badge');
    const saveCount = page.locator('joomla-toolbar-button[task="script.apply"] #bfSaveChangeCount');
    // The counter takes its reference when it starts: type only once it is there.
    await expect(saveCount).toBeAttached();
    await page.locator('#jform_title').fill('Count');
    await expect(badge).toHaveText('1 Unsaved change');
    await expect(saveCount).toHaveText('1');
    await page.locator('#jform_name').fill('bfCount');
    await expect(badge).toHaveText('2 Unsaved changes');
    await expect(saveCount).toHaveText('2');
    await page.locator('#jform_title').fill('');
    await expect(badge).toHaveText('1 Unsaved change');
    await expect(saveCount).toHaveText('1');
});
