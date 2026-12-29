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

for (const [view, item] of [['scripts', 'script'], ['pieces', 'piece']]) {
    test(`${item} editing describes save actions as its dirty state changes`, async ({ page }) => {
        await page.goto(`administrator/index.php?option=com_breezingformsng&view=${view}`);
        await page.locator(`joomla-toolbar-button[task="${item}.add"] button`).click();
        const apply = page.locator(`joomla-toolbar-button[task="${item}.apply"] button`);
        const save = page.locator(`joomla-toolbar-button[task="${item}.save"] button`);
        for (const button of [apply, save]) {
            await expect(button).toBeDisabled();
            await expect(button).toHaveAttribute('title', 'No changes to save.');
        }
        const title = page.locator('#jform_title');
        const initialTitle = await title.inputValue();
        await title.fill('Toolbar hint regression');
        await expect(apply).toBeEnabled();
        await expect(save).toBeEnabled();
        await expect(apply).toHaveAttribute('title', 'Save changes and keep this screen open.');
        await expect(save).toHaveAttribute('title', 'Save changes and close this screen.');
        await expect(page.locator(`joomla-toolbar-button[task="${item}.cancel"] button`)).toHaveAttribute('title', 'Return without saving pending changes.');
        await title.fill(initialTitle);
        for (const button of [apply, save]) {
            await expect(button).toBeDisabled();
            await expect(button).toHaveAttribute('title', 'No changes to save.');
        }
});
}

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
