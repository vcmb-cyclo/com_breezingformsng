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

    await page.goto(`${ADMIN}?option=com_breezingformsng&view=packages&layout=import`);
    const library = (kind) => ({
        source_id: 1,
        data: { name: `${name}_${kind}`, title: `${name} ${kind}`, type: 'Untyped', published: 1, code: '// CI category fixture' },
    });
    await page.setInputFiles('#bf-package-file', {
        name: 'categories.json', mimeType: 'application/json',
        buffer: Buffer.from(JSON.stringify({
            format: 'breezingformsng-package', version: 2, package: name,
            forms: [], scripts: [library('script')], pieces: [library('piece')], menus: [],
        })),
    });
    await expect(page.locator('joomla-toolbar-button[task="packages.import"] button')).toBeEnabled();
    await page.locator('#bf-package-import').evaluate((form) => form.requestSubmit());
    const dialog = page.locator('joomla-dialog.joomla-dialog-confirm dialog');
    await expect(dialog).toBeVisible();
    await Promise.all([page.waitForNavigation(), dialog.locator('[data-button-ok]').click()]);
    await expect(page.locator('#bf-package-import-report')).toContainText(name);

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
