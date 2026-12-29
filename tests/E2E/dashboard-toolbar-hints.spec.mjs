import { test, expect } from '@playwright/test';
import { loginAsAdmin } from './login.mjs';

test.beforeEach(async ({ page }) => {
    await page.route('**/plg_system_guidedtours/**', (route) => route.abort());
    await page.goto('administrator/index.php');
    await loginAsAdmin(page);
});

for (const [view, task, description] of [
    ['scripts', 'script.add', 'Create a new item in this section.'],
    ['pieces', 'piece.add', 'Create a new item in this section.'],
    ['integrator', 'integrator.edit', 'Create a new item in this section.'],
    ['packages&layout=export', 'packages.export', 'Download a package containing the selected forms and resources.'],
    ['packages&layout=import', 'packages.import', 'Install the selected items from the package file.'],
]) {
    test(`the ${view} toolbar describes its action`, async ({ page }) => {
        await page.goto(`administrator/index.php?option=com_breezingformsng&view=${view}`);
        await expect(page.locator(`joomla-toolbar-button[task="${task}"] button`)).toHaveAttribute('title', description);
    });
}

test('script editing describes both save actions without changing their commands', async ({ page }) => {
    await page.goto('administrator/index.php?option=com_breezingformsng&view=scripts');
    await page.locator('joomla-toolbar-button[task="script.add"] button').click();
    await expect(page.locator('joomla-toolbar-button[task="script.apply"] button')).toHaveAttribute('title', 'Save changes and keep this screen open.');
    await expect(page.locator('joomla-toolbar-button[task="script.save"] button')).toHaveAttribute('title', 'Save changes and close this screen.');
    await expect(page.locator('joomla-toolbar-button[task="script.cancel"] button')).toHaveAttribute('title', 'Return without saving pending changes.');
});

test('table inventory totals all displayed rows and bytes and keeps the footer when sorting', async ({ page }) => {
    await page.goto('administrator/index.php?option=com_breezingformsng&view=dashboard&layout=statistics');
    const table = page.locator('#bf-statistics-section table');
    await expect(table.locator('tbody tr').first()).toBeVisible();
    const rowCount = await table.locator('tbody tr').count();
    const sums = await table.locator('tbody tr').evaluateAll(rows => rows.reduce((sum, row) => [
        sum[0] + Number(row.cells[1].dataset.bfSortValue),
        sum[1] + Number(row.cells[4].dataset.bfSortValue),
    ], [0, 0]));
    const footer = table.locator('tfoot tr');
    await expect(footer).toHaveCount(1);
    await expect(footer.locator('th[scope="row"]')).toHaveText('Total');
    const values = footer.locator('[data-bf-sort-value]');
    await expect(values.nth(0)).toHaveAttribute('data-bf-sort-value', String(sums[0]));
    await expect(values.nth(1)).toHaveAttribute('data-bf-sort-value', String(sums[1]));
    const totalText = await footer.innerText();
    await table.locator('thead [data-bf-table-sort="number"]').first().click();
    await expect(footer).toHaveText(totalText);
    await expect(table.locator('tbody tr')).toHaveCount(rowCount);
    expect(await footer.evaluate(row => row.parentElement.previousElementSibling.tagName)).toBe('TBODY');
});
