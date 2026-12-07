import { readFile } from 'node:fs/promises';
import { test, expect } from '@playwright/test';
import { loginAsAdmin } from './login.mjs';

const ADMIN = 'administrator/index.php';

test('package exports use portable filenames and preserve the package name in JSON', async ({ page }) => {
    await page.route('**/plg_system_guidedtours/**', route => route.abort());
    await page.goto(ADMIN);
    await loginAsAdmin(page);

    for (const [packageName, filename] of [
        ['VCMB Adhésions', 'breezingformsng-VCMB-Adhesions.json'],
        ['Été / : ? " * \\ | Fin', 'breezingformsng-Ete-Fin.json'],
        ['VCMB_2027.v1-ok', 'breezingformsng-VCMB_2027.v1-ok.json'],
        ['._///-.', 'breezingformsng-package.json'],
    ]) {
        await page.goto(`${ADMIN}?option=com_breezingformsng&view=packages&layout=export&package_new=1`);
        await page.fill('#bf-package', packageName);
        await page.locator('#bf-package-export input[name="scripts[]"]').first().check();

        const [response, download] = await Promise.all([
            page.waitForResponse(response => response.request().method() === 'POST'
                && new URLSearchParams(response.request().postData() || '').get('task') === 'packages.export'),
            page.waitForEvent('download'),
            page.locator('#bf-package-export').evaluate(form => form.requestSubmit()),
        ]);

        expect(response.status()).toBe(200);
        expect(response.headers()['content-disposition']).toBe(`attachment; filename="${filename}"`);
        expect(download.suggestedFilename()).toBe(filename);
        expect(await download.failure()).toBeNull();
        const payload = JSON.parse(await readFile(await download.path(), 'utf8'));
        expect(payload.package).toBe(packageName);
        expect(payload.scripts.length).toBeGreaterThan(0);
    }
});
