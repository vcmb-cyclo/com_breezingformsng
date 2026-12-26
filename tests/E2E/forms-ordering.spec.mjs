import { test, expect } from '@playwright/test';
import { execFileSync } from 'node:child_process';
import { readFileSync } from 'node:fs';
import { loginAsAdmin } from './login.mjs';

test('ordering moves adjacent forms across packages and survives reload', async ({ page }) => {
    test.setTimeout(90000);
    await page.route('**/plg_system_guidedtours/**', (route) => route.abort());
    await page.goto('administrator/index.php');
    await loginAsAdmin(page);

    const prefix = `Ordering${Date.now()}`;
    for (let index = 1; index <= 3; index++) {
        await page.goto('administrator/index.php?option=com_breezingformsng&task=quickmode.display&form=0');
        await page.waitForFunction(() => window.BFQMApp?.selectedTreeElement);
        await page.fill('#bfFormTitle', `${prefix} ${index === 3 ? 'other' : 'fixture'} ${index}`);
        await page.fill('#bfFormName', `${prefix}_${index}`);
        await page.locator('#bfNewPageButton').click();
        const reload = page.waitForEvent('load', { timeout: 45000 });
        await page.locator('joomla-toolbar-button[task="save"] button').click();
        await reload;
        const id = Number(new URL(page.url()).searchParams.get('form'));
        expect(id).toBeGreaterThan(0);
        for (const [field, value] of [['package', `OrderPackage${index}`], ['ordering', '1']]) {
            execFileSync('docker', ['exec', '-i', process.env.BFNG_E2E_CONTAINER, 'php', '--', 'set', String(id), field, value], {
                input: readFileSync(new URL('./db.php', import.meta.url)),
            });
        }
    }

    await page.goto('administrator/index.php?option=com_breezingformsng&view=forms');
    await page.locator('#filter_search').fill(prefix);
    await page.locator('#filter_search').press('Enter');

    const rows = page.locator('#formList tbody tr');
    await expect(rows).toHaveCount(3);
    const first = await rows.nth(0).locator('td').nth(1).innerText();
    const second = await rows.nth(1).locator('td').nth(1).innerText();
    await rows.nth(1).locator('[data-item-task="forms.orderup"]').click();
    await expect(page.locator('#system-message-container')).not.toContainText('error', { ignoreCase: true });
    await expect(rows.nth(0).locator('td').nth(1)).toHaveText(second);
    await expect(rows.nth(1).locator('td').nth(1)).toHaveText(first);
    await page.reload();
    await expect(rows.nth(0).locator('td').nth(1)).toHaveText(second);
    await rows.nth(0).locator('[data-item-task="forms.orderdown"]').click();
    await expect(rows.nth(0).locator('td').nth(1)).toHaveText(first);

    await page.locator('#filter_search').fill(`${prefix} fixture 1`);
    await page.locator('#filter_search').press('Enter');
    await expect(rows).toHaveCount(1);
    await page.locator('#filter_search').fill(`${prefix} fixture`);
    await page.locator('#filter_search').press('Enter');
    await expect(rows).toHaveCount(2);
    const filteredFirst = await rows.nth(0).locator('td').nth(1).innerText();
    const filteredSecond = await rows.nth(1).locator('td').nth(1).innerText();
    await rows.nth(1).locator('[data-item-task="forms.orderup"]').click();
    await expect(rows.nth(0).locator('td').nth(1)).toHaveText(filteredSecond);
    await expect(rows.nth(1).locator('td').nth(1)).toHaveText(filteredFirst);

});
