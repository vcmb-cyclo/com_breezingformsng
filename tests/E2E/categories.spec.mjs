import { execFileSync } from 'node:child_process';
import { readFileSync } from 'node:fs';
import { test, expect } from '@playwright/test';
import { loginAsAdmin } from './login.mjs';

const ADMIN = 'administrator/index.php';
const container = process.env.BFNG_E2E_CONTAINER;
const db = (...args) => execFileSync('docker', ['exec', '-i', container, 'php', '--', ...args], {
    input: readFileSync(new URL('./db.php', import.meta.url)),
}).toString();
const items = (name) => JSON.parse(db('category-items', name));

test('categories retain imported items, filter and export them, and preserve them after deletion', async ({ page }) => {
    test.setTimeout(180000);
    await page.route('**/plg_system_guidedtours/**', (route) => route.abort());
    await page.goto(ADMIN);
    await loginAsAdmin(page);
    const name = `Cat${Date.now()}`;

    await page.goto(`${ADMIN}?option=com_breezingformsng&task=quickmode.display&form=0`);
    await page.waitForFunction(() => window.BFQMApp?.selectedTreeElement);
    await page.locator('#bfFormName').fill(name);
    await page.locator('#bfFormTitle').fill(name);
    await page.locator('#bfNewPageButton').click();
    await Promise.all([page.waitForEvent('load'), page.locator('joomla-toolbar-button[task="save"] button').click()]);
    const formId = new URL(page.url()).searchParams.get('form');
    expect(Number(formId)).toBeGreaterThan(0);
    db('set', formId, 'package', name);
    db('set', formId, 'catid', '0');

    await importLibraries(page, name);
    const before = items(name);
    for (const [list, rows] of Object.entries(before)) {
        expect(rows).toHaveLength(1);
        expect(Number(rows[0].catid)).toBeGreaterThan(0);
        expect(rows[0].extension).toBe(`com_breezingformsng${list === 'forms' ? '' : `.${list}`}`);
        await page.goto(`${ADMIN}?option=com_breezingformsng&view=${list}&filter[category_id]=${rows[0].catid}`);
        await expect(page.locator(`#${list.slice(0, -1)}List tbody`)).toContainText(name);
        await expect(page.locator(`#${list.slice(0, -1)}List tbody tr`)).toHaveCount(1);
    }

    await page.goto(`${ADMIN}?option=com_breezingformsng&view=packages&layout=export&package_new=1`);
    for (const [list, rows] of Object.entries(before)) {
        const section = page.locator(`[data-bf-section="${list}"]`);
        await section.locator('[data-bf-none]').click();
        await section.locator('[data-bf-category]').selectOption(String(rows[0].catid));
        await expect(section.locator(`input[type="checkbox"][value="${rows[0].id}"]`)).toBeChecked();
    }

    // Rerunning the installer must not reassign existing category or item identities.
    execFileSync('docker', ['exec', '-u', 'www-data', '-e', 'HTTP_HOST=localhost', container,
        'php', '/var/www/html/cli/joomla.php', 'extension:install',
        '--path=/tmp/com_breezingformsng.zip', '--no-interaction'], { maxBuffer: 8 * 1024 * 1024 });
    expect(items(name)).toEqual(before);

    // Execute the real content-plugin listener through Joomla's category deletion.
    expect(Number(JSON.parse(db('plugin', 'content', 'breezingformsng')).enabled)).toBe(1);
    for (const rows of Object.values(before)) {
        const category = rows[0];
        db('category-trash', String(category.catid));
        await page.goto(`${ADMIN}?option=com_categories&view=categories&extension=${category.extension}`);
        for (const [width, height] of [[1280, 600], [1536, 744]]) {
            await page.setViewportSize({ width, height });
            await expect(page.locator('#adminForm table.table')).toBeVisible();
            await expect(page.locator('#adminForm table.table thead th:visible').first()).toHaveCSS('white-space', 'nowrap');
            // Measure the category UI itself, excluding unrelated Atum off-canvas controls.
            for (const selector of ['#subhead-container', '#adminForm .js-stools', '#categoryList']) {
                const element = page.locator(selector);
                await expect(element).toBeVisible();
                await expect.poll(() => element.evaluate((node) => {
                    const rect = node.getBoundingClientRect();
                    return Math.max(-rect.left, rect.right - document.documentElement.clientWidth,
                        node.scrollWidth - node.clientWidth);
                }), { message: `${selector} must fit at ${width}px` }).toBeLessThanOrEqual(1);
            }
        }
        const csrf = await page.evaluate(() => Joomla.getOptions('csrf.token'));
        const response = await page.request.post(`${ADMIN}?option=com_categories&task=categories.delete`, {
            form: { [csrf]: '1', 'cid[]': String(category.catid), extension: category.extension },
        });
        expect(response.ok()).toBe(true);
    }

    const after = items(name);
    for (const [list, rows] of Object.entries(after)) {
        expect(rows).toHaveLength(1);
        expect(rows[0].id).toBe(before[list][0].id);
        expect(rows[0].package).toBe(name);
        expect(rows[0].category_title).toBe('Uncategorised');
        expect(rows[0].catid).not.toBe(before[list][0].catid);
    }
});

async function importLibraries(page, name, count = 1) {
    await page.goto(`${ADMIN}?option=com_breezingformsng&view=packages&layout=import`);
    const library = (kind) => Array.from({ length: count }, (_, index) => ({
        source_id: index + 1,
        data: {
            name: `${name}_${kind}${index}`, title: `${name} ${kind} ${index}`, type: 'Untyped',
            published: 1, code: '// CI category fixture', description: 'Library item with a long description for the desktop list.',
        },
    }));
    await page.setInputFiles('#bf-package-file', {
        name: 'categories.json', mimeType: 'application/json',
        buffer: Buffer.from(JSON.stringify({
            format: 'breezingformsng-package', version: 2, package: name,
            forms: [], scripts: library('script'), pieces: library('piece'), menus: [],
        })),
    });
    await expect(page.locator('joomla-toolbar-button[task="packages.import"] button')).toBeEnabled();
    await page.locator('#bf-package-import').evaluate((form) => form.requestSubmit());
    const dialog = page.locator('joomla-dialog.joomla-dialog-confirm dialog');
    await expect(dialog).toBeVisible();
    await Promise.all([page.waitForNavigation(), dialog.locator('[data-button-ok]').click()]);
    await expect(page.locator('#bf-package-import-report')).toContainText(name);
}

test('Pieces and Scripts batch only the selected items and keep their code', async ({ page }) => {
    test.setTimeout(120000);
    await page.route('**/plg_system_guidedtours/**', (route) => route.abort());
    await page.goto(ADMIN);
    await loginAsAdmin(page);
    const name = `Lib${Date.now()}`;
    await importLibraries(page, name, 3);
    const before = items(name);
    await page.setViewportSize({ width: 1280, height: 600 });
    // Include Description as well as the default columns, with Atum's sidebar expanded.
    await page.evaluate(() => {
        for (const list of ['pieces', 'scripts']) {
            localStorage.setItem(`joomla-tablecolumns-bfng-${list}`, '8,9,11');
        }
    });
    for (const [list, type, wrongType] of [['pieces', 'User Value', 'Element Init'], ['scripts', 'Element Init', 'User Value']]) {
        const rows = before[list];
        expect(rows).toHaveLength(3);
        const url = `${ADMIN}?option=com_breezingformsng&view=${list}`;
        await page.goto(`${url}&filter[category_id]=${rows[0].catid}`);
        const table = page.locator(`#${list.slice(0, -1)}List`);
        await expect(table.locator('tbody tr')).toHaveCount(3);
        await expect(table.locator('thead th:nth-child(8)')).toBeVisible();
        if (await page.locator('#wrapper.closed').count()) {
            await page.locator('#menu-collapse').click();
            await page.reload();
        }
        await expect(page.locator('#menu-collapse .sidebar-item-title')).toBeVisible();
        for (const view of ['forms', 'dashboard']) {
            const link = page.locator(`#sidebarmenu a[href*="com_breezingformsng&view=${view}"]`);
            await expect(link).toBeVisible();
            await expect(link.locator('xpath=ancestor::ul[1]')).toHaveClass(/mm-show/);
        }
        for (const [width, height, theme] of [[1280, 600, 'light'], [1536, 744, 'dark']]) {
            await page.setViewportSize({ width, height });
            await page.evaluate((value) => { document.documentElement.dataset.bsTheme = value; }, theme);
            await expect.poll(() => table.evaluate((el) => el.getBoundingClientRect().right <= document.documentElement.clientWidth + 1
                && el.scrollWidth <= el.clientWidth + 1)).toBe(true);
        }

        const token = await page.evaluate(() => Joomla.getOptions('csrf.token'));
        const other = list === 'pieces' ? 'scripts' : 'pieces';
        for (const changes of [{ batch_type: wrongType }, { batch_type: type, batch_category: before[other][0].catid }]) {
            await page.request.post(`${url}&task=${list}.batch`, {
                form: { [token]: '1', 'cid[]': rows[0].id, ...changes },
            });
            expect(items(name)[list]).toEqual(rows);
        }
        // A missing second item must also prevent the first item from changing.
        await page.request.post(`${url}&task=${list}.batch`, {
            form: { [token]: '1', 'cid[0]': rows[0].id, 'cid[1]': '2147483647', batch_type: type },
        });
        expect(items(name)[list]).toEqual(rows);
        for (const row of rows.slice(0, 2)) {
            await table.locator(`input[name="cid[]"][value="${row.id}"]`).check();
        }
        const open = async () => {
            await page.locator('#subhead-container').getByRole('button', { name: /^Actions\b/ }).click();
            await page.locator('#subhead-container').getByText('Batch', { exact: true }).click();
        };
        await open();
        await page.locator('#bf-batch-type').selectOption(type);
        await page.locator('[data-bf-library-batch="cancel"]').click();
        await expect(page.locator('#bf-batch-type')).toBeHidden();
        await open();
        await expect(page.locator('#bf-batch-type')).toHaveValue('');
        await page.locator('#bf-batch-type').selectOption(type);
        const category = page.locator('#bf-batch-category');
        await expect(category).toHaveValue('0');
        if (list === 'scripts') {
            await category.selectOption(await category.locator('option').filter({ hasText: 'Uncategorised' }).first().getAttribute('value'));
        }
        const catid = await category.inputValue();
        await Promise.all([
            page.waitForNavigation(),
            page.locator(`[data-bf-library-batch="${list}.batch"]`).click(),
        ]);
        const after = items(name)[list];
        expect(after[2]).toEqual(rows[2]);
        for (const index of [0, 1]) {
            expect(after[index]).toMatchObject({
                id: rows[index].id, type, catid: catid === '0' ? rows[index].catid : catid,
                name: rows[index].name, code_hash: rows[index].code_hash,
            });
        }
        if (list === 'pieces') {
            await expect(table.locator('tbody tr').filter({ hasText: 'Element Value' })).toHaveCount(2);
            await expect(table.locator('tbody tr').filter({ hasText: 'Element Value' }).first().locator('td:nth-child(11)'))
                .toHaveText(/^\s*\d{4}-\d{2}-\d{2}\s*$/);
        }
    }
});
