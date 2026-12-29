import { execFileSync } from 'node:child_process';
import { readFileSync } from 'node:fs';
import { test, expect } from '@playwright/test';
import { loginAsAdmin } from './login.mjs';

// First installation is deliberately left to this journey, on its own CI Joomla.
test.skip(process.env.BFNG_INSTALLER_JOURNEY !== '1', 'Dedicated installer CI environment only');

const ADMIN = 'administrator/index.php';
const container = process.env.BFNG_E2E_CONTAINER;
const fixture = (...args) => execFileSync('docker', [
    'exec', '-i', '-e', 'BFNG_INSTALLER_JOURNEY=1', container, 'php', '--', ...args,
], { input: readFileSync(new URL('./installer-summary-fixture.php', import.meta.url)) }).toString();
const archive = (path) => execFileSync('docker', ['exec', container, 'cat', path], { maxBuffer: 150 * 1024 * 1024 });

async function token(page, view = 'install') {
    await page.goto(`${ADMIN}?option=com_installer&view=${view}`);
    return page.evaluate(() => Joomla.getOptions('csrf.token'));
}

async function upload(page, buffer, csrf, firstInstall = false) {
    const response = await page.request.post(`${ADMIN}?option=com_installer&task=install.install`, {
        multipart: {
            [csrf]: '1', installtype: 'upload',
            install_package: { name: 'extension.zip', mimeType: 'application/zip', buffer },
        },
        maxRedirects: 0,
        timeout: 120000,
    });
    expect(response.status()).toBe(303);
    // The package installs bfcompat enabled by default. Set this journey's pure mode
    // before the next request can load that newly installed system plugin.
    fixture(firstInstall ? 'pure' : 'assert-pure');
    await page.goto(new URL(response.headers().location, page.url()).href);
}

async function assertSummary(page, version) {
    const summary = page.locator('#system-message-container .bfng-install-summary');
    await expect(summary).toHaveCount(1);
    await expect(summary).toBeVisible();
    await expect(summary).toContainText(version);
    await expect(summary).toContainText('Installed extensions');
    await expect(summary).toContainText('Disabled');
    await expect(summary).toContainText('New in this version');
    await expect(summary.locator('img')).toHaveAttribute('src', /bf_logo\.png$/);
    const formsLink = summary.locator('a[href*="view=forms"]');
    await expect(formsLink).toHaveCount(1);
    await expect(formsLink).toBeVisible();
    await expect(formsLink).toHaveAttribute('href', /index\.php\?option=com_breezingformsng&view=forms$/);
    await expect(summary.locator('a[href*="view=packages"]')).toBeVisible();
    await expect(summary.locator('a[href^="https://"]')).toHaveCount(2);
    await expect(page.locator('joomla-alert[type="danger"]')).toHaveCount(0);
    // The full HTML must survive Joomla's filter and be consumed after this redirect.
    await page.reload();
    await expect(page.locator('.bfng-install-summary')).toHaveCount(0);
}

test('ZIP installation, reinstall and single/grouped extension updates retain the full summary', async ({ page }) => {
    test.setTimeout(360000);
    await page.route('**/plg_system_guidedtours/**', (route) => route.abort());
    const version = fixture('prepare').trim();
    const zip = archive('/tmp/com_breezingformsng.zip');
    await page.goto(ADMIN);
    await loginAsAdmin(page);

    for (const operation of ['first installation', 'reinstallation']) {
        await test.step(operation, async () => {
            await upload(page, zip, await token(page), operation === 'first installation');
            await assertSummary(page, version);
        });
    }

    await test.step('the AJAX ZIP upload keeps a native JSON response and its redirect summary', async () => {
        const csrf = await token(page);
        const response = await page.request.post(`${ADMIN}?option=com_installer&task=install.ajax_upload`, {
            multipart: {
                [csrf]: '1', installtype: 'upload',
                install_package: { name: 'extension.zip', mimeType: 'application/zip', buffer: zip },
            },
            timeout: 120000,
        });
        expect(response.ok()).toBe(true);
        const result = await response.json();
        expect(result.success).toBe(true);
        expect(result.data.redirect).toContain('option=com_installer');
        await page.goto(new URL(result.data.redirect, page.url()).href);
        await assertSummary(page, version);
    });

    await upload(page, archive('/var/www/html/tmp/bfng-summary-fixtures/probe.zip'), await token(page));

    for (const mode of ['single', 'grouped']) {
        await test.step(`${mode} extension update`, async () => {
            const ids = JSON.parse(fixture('updates', mode));
            const csrf = await token(page, 'update');
            const form = { [csrf]: '1' };
            ids.forEach((id, index) => { form[`cid[${index}]`] = String(id); });
            const response = await page.request.post(`${ADMIN}?option=com_installer&task=update.update`, {
                form, maxRedirects: 0, timeout: 120000,
            });
            expect(response.status()).toBe(303);
            await page.goto(new URL(response.headers().location, page.url()).href);
            await assertSummary(page, version);
        });
    }

    await test.step('the CLI reinstall contains no summary HTML', () => {
        const output = execFileSync('docker', [
            'exec', '-u', 'www-data', '-e', 'HTTP_HOST=localhost', container,
            'php', '/var/www/html/cli/joomla.php', 'extension:install',
            '--path=/tmp/com_breezingformsng.zip', '--no-interaction',
        ], { maxBuffer: 8 * 1024 * 1024 }).toString();
        expect(output).not.toContain('bfng-install-summary');
    });
});
