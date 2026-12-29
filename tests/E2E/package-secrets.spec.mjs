import { execFileSync } from 'node:child_process';
import { readFileSync } from 'node:fs';
import { readFile } from 'node:fs/promises';
import { test, expect } from '@playwright/test';
import { loginAsAdmin } from './login.mjs';

const ADMIN = 'administrator/index.php';
const db = (...args) => execFileSync('docker', ['exec', '-i', process.env.BFNG_E2E_CONTAINER, 'php', '--', ...args], {
    input: readFileSync(new URL('./db.php', import.meta.url)),
}).toString();
const row = id => JSON.parse(db('form', String(id)));
const areas = credential => JSON.stringify([{ elements: [{
    bfType: 'Stripe', name: 'pay', options: {
        secretKey: credential, publishableKey: credential, webhookSecret: credential, amount: '12.50',
    },
}] }]);

test('packages exclude integration credentials and imports keep only the receiving site credentials', async ({ page }) => {
    const name = `e2e_secrets_${Date.now()}`;
    const formId = Number(db('sample-form', name));
    let newId;
    try {
        db('set', String(formId), 'package', name);
        db('set', String(formId), 'template_areas', areas('source-credential-marker'));
        db('set', String(formId), 'mailchimp_api_key', 'source-credential-marker');

        await page.route('**/plg_system_guidedtours/**', route => route.abort());
        await page.goto(ADMIN);
        await loginAsAdmin(page);
        await page.goto(`${ADMIN}?option=com_breezingformsng&view=packages&layout=export&package_new=1`);
        await expect(page.locator('#bf-package-export')).toContainText('Integration credentials are not transferred.');
        await page.fill('#bf-package', name);
        await page.locator(`#bf-package-export input[name="forms[]"][value="${formId}"]`).check();
        const [download] = await Promise.all([
            page.waitForEvent('download'),
            page.waitForResponse(response => response.request().method() === 'POST'
                && new URLSearchParams(response.request().postData() || '').get('task') === 'packages.export')
                .then(response => expect(response.status(), 'The package export must succeed before downloading.').toBe(200)),
            page.locator('#bf-package-export').evaluate(form => form.requestSubmit()),
        ]);
        expect(await download.failure()).toBeNull();
        const contents = await readFile(await download.path(), 'utf8');
        expect(contents).not.toContain('source-credential-marker');
        const payload = JSON.parse(contents);
        expect(payload.forms).toHaveLength(1);
        expect(payload.forms[0].data).not.toHaveProperty('mailchimp_api_key');
        expect(JSON.parse(payload.forms[0].data.template_areas)[0].elements[0].options.secretKey).toBe('');

        // Even an older/tampered file with credentials cannot replace those of the target site.
        db('set', String(formId), 'mailchimp_api_key', 'target-credential-marker');
        db('set', String(formId), 'template_areas', areas('target-credential-marker'));
        payload.forms[0].data.title = 'Updated without credentials';
        payload.forms[0].data.mailchimp_api_key = 'foreign-credential-marker';
        payload.forms[0].data.template_areas = areas('foreign-credential-marker');

        const importPayload = async () => {
            await page.goto(`${ADMIN}?option=com_breezingformsng&view=packages&layout=import`);
            await expect(page.locator('#bf-package-import')).toContainText('Integration credentials are not transferred.');
            await page.setInputFiles('#bf-package-file', {
                name: 'credentials.json', mimeType: 'application/json', buffer: Buffer.from(JSON.stringify(payload)),
            });
            await expect(page.locator('#bf-import-forms-0')).toBeChecked();
            await expect(page.locator('joomla-toolbar-button[task="packages.import"] button')).toBeEnabled();
            await page.locator('#bf-package-import').evaluate(form => form.requestSubmit());
            const dialog = page.locator('joomla-dialog.joomla-dialog-confirm dialog');
            await expect(dialog).toBeVisible();
            await Promise.all([page.waitForNavigation(), dialog.locator('[data-button-ok]').click()]);
            await expect(page.locator('#bf-package-import-report')).toBeVisible();
            return page.locator('#bf-package-import-report tbody a').first().getAttribute('href');
        };

        await importPayload();
        const updated = row(formId);
        expect(updated.title).toBe('Updated without credentials');
        expect(updated.mailchimp_api_key).toBe('target-credential-marker');
        expect(JSON.parse(updated.template_areas)[0].elements[0].options.secretKey).toBe('target-credential-marker');
        expect(JSON.stringify(updated)).not.toContain('foreign-credential-marker');

        payload.forms[0].data.name = `${name}_new`;
        const link = await importPayload();
        newId = Number(new URL(link, page.url()).searchParams.get('form'));
        expect(newId).toBeGreaterThan(0);
        expect(newId).not.toBe(formId);
        const created = row(newId);
        expect(created.mailchimp_api_key).toBe('');
        expect(JSON.parse(created.template_areas)[0].elements[0].options.secretKey).toBe('');
        expect(JSON.stringify(created)).not.toContain('foreign-credential-marker');
    } finally {
        if (newId) db('delete-form', String(newId));
        db('delete-form', String(formId));
    }
});
