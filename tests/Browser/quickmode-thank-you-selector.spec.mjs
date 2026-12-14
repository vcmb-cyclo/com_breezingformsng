import { test, expect } from '@playwright/test';

test('the thank-you selector keeps labelled choices, disabled state and the last-page default', async ({ page }) => {
    await page.setContent(`<form>
        <label for="bfFormLastPageThankYou">Thank you page</label>
        <input type="checkbox" id="bfFormLastPageThankYou">
        <select id="bfFormThankYouPage" disabled aria-label="Thank you page selection"
            data-default-label="Last page (default)">
            <option value="">Last page (default)</option>
        </select>
    </form>`);
    await page.addScriptTag({ path: 'media/com_breezingformsng/js/admin/quickmode-validity.js' });
    const unsafeTitle = '<script>window.unexpectedThankYouScript = true</script>';
    const labels = ['Inputs', unsafeTitle, 'Finish'];
    await page.evaluate((titles) => {
        window.thankYouTree = {
            properties: { type: 'root', lastPageThankYou: false },
            children: titles.map((title, index) => ({
                properties: { type: 'page', pageNumber: index + 1, title },
                children: [],
            })),
        };
        window.bfngThankYou.populate(window.thankYouTree);
    }, labels);

    const checkbox = page.locator('#bfFormLastPageThankYou');
    const select = page.locator('#bfFormThankYouPage');
    await expect(select).toBeDisabled();
    await expect(select).toHaveValue('');
    await expect(select.locator('option')).toHaveText(['Last page (default) — Finish', ...labels]);
    await expect(select.locator('script')).toHaveCount(0);
    expect(await page.evaluate(() => window.unexpectedThankYouScript)).toBeUndefined();

    await checkbox.check();
    await expect(select).toBeEnabled();
    await select.selectOption('2');
    expect(await page.evaluate(() => {
        window.bfngThankYou.save(window.thankYouTree);
        return window.thankYouTree.children.map(child => child.properties.thankYouPage === true);
    })).toEqual([false, true, false]);

    await checkbox.uncheck();
    await expect(select).toBeDisabled();
    await page.evaluate(() => {
        window.thankYouTree.properties.lastPageThankYou = false;
        window.bfngThankYou.save(window.thankYouTree);
        window.thankYouTree = JSON.parse(JSON.stringify(window.thankYouTree));
        window.bfngThankYou.populate(window.thankYouTree);
    });
    await expect(select).toBeDisabled();
    await expect(select).toHaveValue('2');
    expect(await page.evaluate(() => window.thankYouTree.children[1].properties.thankYouPage)).toBe(true);

    await checkbox.check();
    await expect(select).toBeEnabled();
    await expect(select.locator('option:checked')).toHaveText(unsafeTitle);
    await page.evaluate(() => {
        window.thankYouTree.children[1].properties.title = 'Renamed confirmation';
        window.bfngThankYou.populate(window.thankYouTree);
    });
    await expect(select.locator('option:checked')).toHaveText('Renamed confirmation');

    // Removing the explicitly chosen page returns to the dynamic last-page default.
    await page.evaluate(() => {
        window.thankYouTree.children.splice(1, 1);
        window.thankYouTree.children.forEach((child, index) => { child.properties.pageNumber = index + 1; });
        window.bfngThankYou.populate(window.thankYouTree);
        window.bfngThankYou.save(window.thankYouTree);
    });
    await expect(select).toHaveValue('');
    await expect(select.locator('option:checked')).toHaveText('Last page (default) — Finish');
    expect(await page.evaluate(() => window.thankYouTree.children.some(child => child.properties.thankYouPage === true))).toBe(false);
});
