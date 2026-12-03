import { test, expect } from '@playwright/test';
import { execFileSync } from 'node:child_process';
import { readFileSync } from 'node:fs';
import { loginAsAdmin } from './login.mjs';

// The sample forms use the FF library of the site: importing one copies no standard script into its package.

const ADMIN = 'administrator/index.php';
const sample = (slug) => readFileSync(
    new URL(`../../administrator/components/com_breezingformsng/packages/samples/bfng-sample-${slug}.json`, import.meta.url),
    'utf8',
);
const SAMPLES = ['contact', 'event', 'quote', 'survey', 'booking', 'widgets', 'demo'];

const db = (...args) => execFileSync('docker', ['exec', '-i', process.env.BFNG_E2E_CONTAINER, 'php', '--', ...args.map(String)], {
    input: readFileSync(new URL('./db.php', import.meta.url)),
    encoding: 'utf8',
});
const named = (name) => JSON.parse(db('scripts-named', name));

test.describe.configure({ mode: 'serial' });

test.describe('sample forms and the FF library', () => {
    let page;
    const errors = [];
    const run = Date.now();

    test.beforeAll(async ({ browser }) => {
        page = await browser.newPage();
        page.on('pageerror', (error) => errors.push(error.message));
        await page.route('**/plg_system_guidedtours/**', (route) => route.abort());
        await page.goto(ADMIN);
        await loginAsAdmin(page);
    });

    test.afterAll(async () => {
        await page.close();
    });

    // A sample under another name and package, imported as a file chosen by the administrator: the samples
    // of the Tools screen stay uninstalled, for the journeys of that screen.
    const importCopy = async (slug, suffix) => {
        const former = JSON.parse(sample(slug)).forms[0].data.name;
        const name = `E2eLibrary${suffix}${run}`;
        // The code of a sample names its form, as the function called after a submission.
        const copy = JSON.parse(sample(slug).replaceAll(former, name));
        copy.package = `lib${suffix}${run}`.slice(0, 30);
        Object.assign(copy.forms[0].data, { package: copy.package, title: name });
        await page.goto(`${ADMIN}?option=com_breezingformsng&view=packages&layout=import`);
        await page.setInputFiles('#bf-package-file', {
            name: `${name}.json`, mimeType: 'application/json', buffer: Buffer.from(JSON.stringify(copy)),
        });
        await expect(page.locator('#bf-package-selection')).toBeVisible();
        await page.locator('#bf-package-import').evaluate((form) => form.requestSubmit());
        const dialog = page.locator('joomla-dialog.joomla-dialog-confirm dialog');
        await Promise.all([page.waitForNavigation(), dialog.locator('[data-button-ok]').click()]);
        await expect(page.locator('#bf-package-import-report')).toContainText(copy.package);
        const form = JSON.parse(db('package-form', copy.package));
        expect(form.name).toBe(name);
        return { id: form.id, package: copy.package, used: JSON.parse(db('script-packages', form.id)) };
    };
    // The browser's own notice when a navigation interrupts a page transition says nothing of the form.
    const formErrors = () => errors.filter((message) => !message.includes('ViewTransition'));

    for (const [index, slug] of SAMPLES.entries()) {
        test(`the ${slug} sample, imported, calls the FF scripts and renders`, async () => {
            const form = await importCopy(slug, `s${index}`);
            expect(form.used.length).toBeGreaterThan(0);
            expect(form.used.filter((ref) => !ref.startsWith('FF/'))).toEqual([]);
            expect(JSON.parse(db('package-code', form.package)).scripts).toBe(0);

            errors.length = 0;
            await page.goto(`index.php?option=com_breezingformsng&ff_form=${form.id}`);
            await expect(page.locator('form[name^="ff_form"], form[id^="ff_form"]').first()).toBeAttached();
            expect(await page.evaluate(() => [typeof window.ff_validate_submit, typeof window.ff_valuenotempty]))
                .toEqual(['function', 'function']);
            // A signature field is ready to be signed: its pad is created on its canvas.
            if (await page.locator('[id^="bfSignature"] canvas').count() > 0) {
                await expect.poll(() => page.evaluate(() => Object.keys(window.bfSignaturePads ?? {}).length)).toBeGreaterThan(0);
            }
            expect(formErrors()).toEqual([]);
        });
    }

    test('an imported contact sample validates and records a submission', async () => {
        const form = await importCopy('contact', 'a');
        expect(form.used.every((ref) => ref.startsWith('FF/'))).toBe(true);
        expect(JSON.parse(db('package-code', form.package)).scripts).toBe(0);
        // No notification, and no captcha, which a journey cannot answer.
        db('set', form.id, 'emailntf', '0');
        db('set', form.id, 'mb_emailntf', '0');
        db('set-element', form.id, 'Captcha', 'published', '0');

        errors.length = 0;
        await page.goto(`index.php?option=com_breezingformsng&ff_form=${form.id}`);
        const records = () => JSON.parse(db('form', form.id)).records;
        page.once('dialog', (dialog) => dialog.accept());
        await page.evaluate(() => window.ff_validate_submit());
        await expect(page.locator('body')).toContainText('Please enter your last name.');
        expect(records()).toBe(0);

        for (const [field, value] of [['LastName', 'Lovelace'], ['FirstName', 'Ada'], ['Email', 'ada@example.invalid'], ['Subject', 'Hello'], ['Message', 'A message']]) {
            await page.locator(`[name="ff_nm_${field}[]"]`).fill(value);
        }
        await page.locator('[name="ff_nm_Consent[]"]').first().check();
        await Promise.all([page.waitForNavigation(), page.evaluate(() => window.ff_validate_submit())]);
        expect(records()).toBe(1);
        expect(formErrors()).toEqual([]);
    });

    test('a deleted FF script comes back to FF, and a changed one is left alone', async () => {
        const original = named('ff_validemail').filter((script) => script.package === 'FF');
        expect(original).toHaveLength(1);
        const id = original[0].id;
        const recreated = () => named('ff_validemail').filter((script) => script.package === 'FF' && script.id !== id);
        try {
            // Gone from the library, as after a deletion by hand or a failed import of it.
            db('script-set', id, 'name', 'ff_validemail_parked');
            const missing = await importCopy('contact', 'b');
            expect(missing.used).toContain('FF/ff_validemail');
            expect(recreated()).toHaveLength(1);
            expect(recreated()[0].code.replaceAll('\r\n', '\n').trim()).toBe(original[0].code.replaceAll('\r\n', '\n').trim());
            expect(JSON.parse(db('package-code', missing.package)).scripts).toBe(0);
            db('script-delete', recreated()[0].id);
            db('script-set', id, 'name', 'ff_validemail');

            // Changed on the site: the file brings its own code under its package.
            db('script-set', id, 'code', '// changed on this site');
            const changed = await importCopy('contact', 'c');
            expect(changed.used).toContain(`${changed.package}/ff_validemail`);
            expect(named('ff_validemail').find((script) => script.id === id).code).toBe('// changed on this site');
            expect(JSON.parse(db('package-code', changed.package)).scripts).toBe(1);
        } finally {
            for (const script of recreated()) {
                db('script-delete', script.id);
            }
            db('script-set', id, 'name', 'ff_validemail');
            db('script-set', id, 'code', original[0].code);
        }
    });
});
