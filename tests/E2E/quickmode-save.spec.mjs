import { test, expect } from '@playwright/test';
import { loginAsAdmin } from './login.mjs';

test('a save in several requests leaves the page responsive and locks the editor', async ({ page }) => {
    await page.route('**/plg_system_guidedtours/**', (route) => route.abort());
    await page.goto('administrator/index.php');
    await loginAsAdmin(page);
    const declineStatistics = page.getByRole('button', { name: 'No', exact: true });
    if (await declineStatistics.isVisible()) {
        await declineStatistics.click();
    }
    await page.goto('administrator/index.php?option=com_breezingformsng&task=quickmode.display&form=0');
    await page.waitForFunction(() => window.BFQMApp?.selectedTreeElement);

    const stamp = Date.now();
    const description = 'Long description. '.repeat(3000);
    await page.locator('#bfFormName').fill(`SaveJourney${stamp}`);
    await page.locator('#bfFormTitle').fill(`Save journey ${stamp}`);
    await page.locator('#bfFormDescription').fill(description);

    // Hold the first request: a synchronous one would freeze the page here.
    let release;
    const held = new Promise((resolve) => {
        release = resolve;
    });
    const chunks = [];
    await page.route('**/index.php', async (route) => {
        const body = route.request().postData() ?? '';
        if (body.includes('task=quickmode.doAjaxSave')) {
            chunks.push(new URLSearchParams(body).get('chunkIdx'));
            if (chunks.length === 1) {
                await held;
            }
        }
        await route.continue();
    });

    await page.locator('joomla-toolbar-button[task="save"] button').click();
    await expect.poll(() => chunks.length).toBe(1);

    const wrapper = page.locator('#bfQuickModeWrapper');
    expect(await page.evaluate(() => document.getElementById('bfQuickModeWrapper').inert)).toBe(true);
    await expect(page.locator('#bfSaveQueue')).toBeVisible();

    // A second order to save while the first one runs sends nothing.
    await page.evaluate(() => document.querySelector('joomla-toolbar-button[task="save"]').click());
    expect(chunks).toHaveLength(1);

    release();
    await page.waitForURL(/[?&]form=[1-9]\d*/);
    await page.waitForFunction(() => window.BFQMApp?.selectedTreeElement);

    expect(chunks.length).toBeGreaterThan(1);
    expect(chunks).toEqual(chunks.map((_, index) => String(index)));
    await expect(wrapper).not.toHaveAttribute('inert');
    await expect(page.locator('#bfFormDescription')).toHaveValue(description);
});

test('a pending network retry keeps the serialized editor locked', async ({ page }) => {
    await page.route('**/plg_system_guidedtours/**', (route) => route.abort());
    await page.goto('administrator/index.php');
    await loginAsAdmin(page);
    const declineStatistics = page.getByRole('button', { name: 'No', exact: true });
    if (await declineStatistics.isVisible()) {
        await declineStatistics.click();
    }
    await page.goto('administrator/index.php?option=com_breezingformsng&task=quickmode.display&form=0');
    await page.waitForFunction(() => window.BFQMApp?.selectedTreeElement);

    const stamp = Date.now();
    await page.locator('#bfFormName').fill(`RetryJourney${stamp}`);
    await page.locator('#bfFormTitle').fill(`Retry journey ${stamp}`);

    await page.route('**/index.php', async (route) => {
        if ((route.request().postData() ?? '').includes('task=quickmode.doAjaxSave')) {
            await route.abort();
            return;
        }
        await route.continue();
    });

    await page.locator('joomla-toolbar-button[task="save"] button').click();
    await expect(page.locator('#bfSaveQueue')).toContainText('connection problem');
    await expect(page.locator('#bfQuickModeWrapper')).toHaveAttribute('inert');
});
