import { test, expect } from '@playwright/test';

// The help of a field is also given to screen readers as plain text.
test('describes a field with the text of an HTML help, without parsing it', async ({ page }) => {
    const help = '<strong>Email</strong><br />Reply&nbsp;only &amp; never &#233;&#x2014; 1 < 2 > 0'
        + '<img src="x" onerror="window.parsed = true">';
    await page.setContent(`<!doctype html><html><head><meta charset="utf-8"></head><body><form class="bfQuickMode">
        <section><label for="email"><span class="hasTooltip">Email</span></label><input id="email"></section></form></body></html>`);
    await page.evaluate((title) => {
        document.querySelector('.hasTooltip').setAttribute('title', title);
        window.bootstrap = {
            Tooltip: class {
                static getInstance() {
                    return null;
                }

                show() {}

                hide() {}
            },
        };
    }, help);
    await page.addScriptTag({ path: 'media/com_breezingformsng/js/bfng-help.js' });

    await expect(page.locator('#email')).toHaveAccessibleDescription('Email Reply only & never é— 1 < 2 > 0');
    await expect(page.getByRole('textbox', { name: 'Email', exact: true })).toBeVisible();
    expect(await page.evaluate(() => window.parsed)).toBeUndefined();
});
