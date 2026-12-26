import { test, expect } from '@playwright/test';
import { loginAsAdmin } from './login.mjs';

test('the labelled thank-you page choice and disabled state survive saving and reopening', async ({ page }) => {
    await page.route('**/plg_system_guidedtours/**', route => route.abort());
    const admin = 'administrator/index.php';
    const ready = () => page.waitForFunction(() => window.BFQMApp?.selectedTreeElement);
    const root = () => page.locator('#bfQuickModeRoot > a').click();
    const checkbox = page.locator('#bfFormLastPageThankYou');
    const selected = page.locator('#bfFormThankYouPage');
    const save = async () => {
        await Promise.all([
            page.waitForEvent('load', { timeout: 45000 }),
            page.locator('joomla-toolbar-button[task="save"] button').click(),
        ]);
        await ready();
        await root();
    };

    await page.goto(admin);
    await loginAsAdmin(page);
    await page.goto(`${admin}?option=com_breezingformsng&task=quickmode.display&form=0`);
    await ready();
    const formName = `thankyou_${Date.now()}`;
    await page.fill('#bfFormTitle', formName);
    await page.fill('#bfFormName', formName);
    const labels = ['Inputs', 'Confirmation <stored>', 'Finish'];
    for (let number = 1; number <= labels.length; number++) {
        await root();
        await page.locator('#bfNewPageButton').click();
        await page.waitForFunction((id) => window.BFQMApp.selectedTreeElement.attributes.id === id,
            `bfQuickModePage${number}`);
        await page.fill('#bfPageTitle', labels[number - 1]);
    }
    await root();
    await checkbox.uncheck();
    await expect(selected).toBeDisabled();
    await expect(selected).toHaveValue('');
    await expect(selected.locator('option')).toHaveText(['Last page (default) — Finish', ...labels]);
    await checkbox.check();
    await expect(selected).toBeEnabled();
    await selected.selectOption({ label: labels[1] });
    await save();
    await expect(selected).toHaveValue('2');
    await expect(checkbox).toBeChecked();
    const editorUrl = page.url();

    await checkbox.uncheck();
    await save();
    await expect(selected).toBeDisabled();
    await expect(selected).toHaveValue('2');
    await page.goto(editorUrl);
    await ready();
    await root();
    await expect(checkbox).not.toBeChecked();
    await expect(selected).toBeDisabled();
    await expect(selected).toHaveValue('2');
    await checkbox.check();
    await save();
    await expect(selected).toBeEnabled();
    await expect(selected).toHaveValue('2');

    // Renaming a page changes the option label while retaining its marker.
    await page.locator('#bfQuickModePage2 > a').click();
    await page.fill('#bfPageTitle', 'Renamed confirmation');
    await root();
    await expect(selected.locator('option:checked')).toHaveText('Renamed confirmation');
    await save();
    await expect(selected.locator('option:checked')).toHaveText('Renamed confirmation');
    expect(await page.evaluate(() => window.BFQMApp.dataObject.children[1].properties.thankYouPage)).toBe(true);
});
