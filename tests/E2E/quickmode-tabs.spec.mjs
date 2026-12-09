import { test, expect } from '@playwright/test';
import { loginAsAdmin } from './login.mjs';

test.use({ viewport: { width: 1280, height: 720 } });

// Distance between the top of the open tab and its first line of text.
const firstLine = (page) => page.evaluate(() => {
    const pane = document.querySelector('.tab-pane.active');
    const walker = document.createTreeWalker(pane, NodeFilter.SHOW_TEXT);
    for (let node = walker.nextNode(); node; node = walker.nextNode()) {
        const range = document.createRange();
        range.selectNodeContents(node);
        const box = range.getClientRects()[0];
        if (node.textContent.trim() && box?.width > 2 && node.parentElement.checkVisibility()) {
            return box.top - pane.getBoundingClientRect().top;
        }
    }

    return -1;
});

test('the option tabs stand in the editor bar, Advanced starts as high as Scripts, and the thank you page is named shortly', async ({ page }) => {
    await page.route('**/plg_system_guidedtours/**', (route) => route.abort());
    await page.goto('administrator/index.php');
    await loginAsAdmin(page);
    await page.goto('administrator/index.php?option=com_breezingformsng&task=quickmode.display&form=0');
    await page.waitForFunction(() => window.BFQMApp?.selectedTreeElement);
    await page.locator('#bfFormName').fill(`TabsJourney${Date.now()}`);
    await page.locator('#bfFormTitle').fill('Tabs journey');
    const reloaded = page.waitForEvent('load', { timeout: 60000 });
    await page.locator('joomla-toolbar-button[task="save"] button').click();
    await reloaded;
    await page.waitForFunction(() => window.BFQMApp?.selectedTreeElement);
    await page.locator('#bfQuickModeRoot > a').click();

    await expect(page.getByText('Thank you page', { exact: true })).toBeVisible();

    await expect(page.locator('#fragment-3-tab')).toBeHidden();
    await expect(page.locator('#menutab > ul > li:last-child #tab-general')).toBeVisible();

    // The first option tab picked shows its own content only.
    await page.locator('#tab-scripts').click();
    await expect(page.locator('#pane-scripts')).toBeVisible();
    await expect(page.locator('#pane-general')).toBeHidden();

    const open = async (selector) => {
        const tab = page.locator(selector);
        await tab.click();
        await expect(page.locator(await tab.getAttribute('data-bs-target'))).toHaveCSS('opacity', '1');

        return firstLine(page);
    };
    const options = await open('#tab-scripts');
    const advanced = await open('#fragment-2-tab');
    expect(options).toBeGreaterThan(0);
    expect(Math.abs(advanced - options)).toBeLessThanOrEqual(4);
});
