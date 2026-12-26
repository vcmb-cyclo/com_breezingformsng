import { test, expect } from '@playwright/test';
import { execFileSync } from 'node:child_process';
import { readFileSync } from 'node:fs';
import { addedWarnings, containerErrors } from './container-log.mjs';
import { loginAsAdmin } from './login.mjs';

const CONTAINER = process.env.BFNG_E2E_CONTAINER;
const ADMIN = 'administrator/index.php';

function db(...args) {
    return execFileSync('docker', ['exec', '-i', CONTAINER, 'php', '--', ...args], {
        input: readFileSync(new URL('./db.php', import.meta.url)),
    }).toString();
}

const formRow = (id) => JSON.parse(db('form', String(id)));

test.describe.configure({ mode: 'serial' });

test.describe('forms', () => {
    let page;
    let formId;
    let statisticsPluginWasEnabled = null;
    const problems = [];

    test.beforeAll(async ({ browser }) => {
        const statisticsPlugin = JSON.parse(db('plugin', 'system', 'stats'));
        if (statisticsPlugin) {
            statisticsPluginWasEnabled = Number(statisticsPlugin.enabled);
            if (statisticsPluginWasEnabled) {
                db('plugin', 'system', 'stats', '0');
            }
        }

        page = await browser.newPage();
        // The tour of a new account takes the browser back to the dashboard.
        await page.route('**/plg_system_guidedtours/**', (route) => route.abort());
        page.on('pageerror', (error) => {
            // A view transition cut short by leaving the page says nothing about it.
            if (!/Transition was aborted/.test(error.message)) {
                problems.push(`JS: ${error.message} ${(error.stack || '').split('\n').slice(1, 3).join(' ')}`);
            }
        });
        page.on('response', (response) => {
            if (response.status() >= 400 && /com_breezingformsng/.test(response.url())) {
                problems.push(`${response.status()}: ${response.url()}`);
            }
        });

        await page.goto(ADMIN);
        await loginAsAdmin(page);
    });

    test.afterEach(() => {
        expect(problems.splice(0)).toEqual([]);
    });

    test.afterAll(async () => {
        if (statisticsPluginWasEnabled !== null) {
            db('plugin', 'system', 'stats', String(statisticsPluginWasEnabled));
        }

        await page.close();
    });

    const openQuickMode = async () => {
        await page.goto(`${ADMIN}?option=com_breezingformsng&task=quickmode.display&form=${formId}`);
        await page.waitForFunction(() => window.BFQMApp && window.BFQMApp.selectedTreeElement);
    };

    const saveQuickMode = async () => {
        const reloaded = page.waitForEvent('load', { timeout: 45000 });
        await page.locator('joomla-toolbar-button[task="save"] button').click();
        await reloaded;
        await page.waitForFunction(() => window.BFQMApp && window.BFQMApp.selectedTreeElement);
    };

    const selectNode = async (type) => {
        const id = await (await page.waitForFunction((wanted) => [...document.querySelectorAll('#bfElementExplorer li.jstree-node')]
            .map((node) => node.id)
            .find((nodeId) => window.BFQMApp.treeModel.getNodeType(window.BFQMApp.treeModel.find(nodeId)) === wanted) || false, type, { timeout: 30000 })).jsonValue();
        await page.locator(`[id="${id}"] > a`).click();
        await page.waitForFunction((wanted) => window.BFQMApp.treeModel.getNodeType(window.BFQMApp.selectedTreeElement) === wanted, type);
    };

    // HTML a mail template must keep as typed: tags, a link, a table and an inline style (issue #207).
    const MAIL_HTML = (who) => `<p>${who} body <strong>{firstname:value}</strong></p>`
        + '<p><a href="https://example.com/">Link</a></p>'
        + '<table><tbody><tr><td style="color: #c00;">Cell</td></tr></tbody></table>';
    const expectMailHtml = (stored, who) => {
        expect(stored).toContain(`${who} body`);
        expect(stored).toContain('<strong>{firstname:value}</strong>');
        expect(stored).toContain('<a href="https://example.com/">Link</a>');
        expect(stored).toContain('<table');
        expect(stored).toMatch(/color:\s*#c00/);
    };

    const setEditor = (id, value) => page.evaluate(async ([editorId, text]) => {
        const { JoomlaEditor } = await import('editor-api');
        JoomlaEditor.get(editorId).setValue(text);
    }, [id, value]);

    test('"New" opens the editor without creating a form', async () => {
        for (const url of ['view=forms', 'view=forms&layout=edit&id=0&pkg=']) {
            await page.goto(`${ADMIN}?option=com_breezingformsng&${url}`);
            if (url === 'view=forms') {
                await page.locator('#toolbar-new button').click();
            }
            await page.waitForFunction(() => window.BFQMApp && window.BFQMApp.selectedTreeElement);
            const opened = new URL(page.url()).searchParams;
            expect(opened.get('task')).toBe('quickmode.display');
            expect(opened.get('form')).toBe('0');
            // Nothing to publish or to debug before the first save.
            await expect(page.locator('#bfFormPublishedToggle, #bfFormDebugToggle')).toHaveCount(0);
        }
    });

    test('a new form is created, with an element as old forms store it', async () => {
        await page.goto(`${ADMIN}?option=com_breezingformsng&task=quickmode.display&form=0`);
        await page.waitForFunction(() => window.BFQMApp && window.BFQMApp.selectedTreeElement);
        await page.fill('#bfFormTitle', 'E2E form');
        await page.fill('#bfFormName', 'e2eform');

        await page.locator('#bfNewPageButton').click();
        await selectNode('page');
        await page.locator('#bfNewSectionButton').click();
        await selectNode('section');
        await page.locator('#bfNewElementButton').click();
        await selectNode('element');
        await page.locator('#bfElementTypeButton').click();
        await page.locator('#bfElementTypeOption-bfElementTypeText').click();
        await expect(page.locator('#bfElementTypeList')).toBeHidden();
        await page.fill('#bfElementLabel', 'First name');
        await page.fill('#bfElementName', 'firstname');
        await selectNode('section');

        // Old forms have no such keys, and PHP then shows notices during the save.
        await page.evaluate(() => {
            const app = window.BFQMApp;
            const elements = [];
            app.getItemsFlattened(app.dataObject, elements);
            elements.forEach((element) => {
                delete element.properties.password;
                delete element.properties.mailback;
                delete element.properties.mailbackAsSender;
            });
        });

        const logged = containerErrors(CONTAINER);
        await saveQuickMode();

        // The save of such an element raises no PHP warning ("Undefined array key").
        expect(addedWarnings(logged, containerErrors(CONTAINER))).toEqual([]);

        formId = Number(new URL(page.url()).searchParams.get('form'));
        expect(formId).toBeGreaterThan(0);
        expect(formRow(formId).title).toBe('E2E form');
    });

    test('each QuickMode save makes a version, shows it and keeps the options', async () => {
        await openQuickMode();
        const before = Number(formRow(formId).version);
        await expect(page.locator('#bfOptionsFieldsWrap #jf_title')).toHaveCount(1);

        for (const step of [1, 2]) {
            await page.fill('#bfFormTitle', `E2E form ${step}`);
            await saveQuickMode();

            const row = formRow(formId);
            expect(Number(row.version)).toBe(before + step);
            expect(row.title).toBe(`E2E form ${step}`);
            await expect(page.locator('h1.page-title')).toContainText(`(version ${before + step})`);
            await expect(page.locator('#bfOptionsFieldsWrap #jf_title')).toHaveCount(1);
        }

        expect(formRow(formId).history).toBeGreaterThan(0);
    });

    for (const [type, link, key] of [
        ['page', 'bfPropertiesIntroModal', 'pageIntro'],
        ['section', 'bfPropertiesDescriptionModal', 'description'],
    ]) {
        test(`the ${type} text editor shows the text and saves it`, async () => {
            await openQuickMode();
            await selectNode(type);
            await page.evaluate((property) => {
                window.BFQMApp.selectedTreeElement.properties[property] = '<p>Stored text</p>';
            }, key);

            await page.locator(`a[href="#${link}"]`).click();
            const frame = page.frameLocator(`#${link} iframe`);
            await expect(frame.locator('input[type=submit]').first()).toBeVisible();
            const content = page.frames().find((candidate) => /quickmode\.editor/.test(candidate.url()));
            // TinyMCE throws while its document is still being built: keep polling until it is ready.
            await expect.poll(() => content.evaluate(async () => {
                const { JoomlaEditor } = await import('editor-api');
                try {
                    return JoomlaEditor.get('bfEditor')?.getValue() ?? '';
                } catch {
                    return '';
                }
            })).toContain('Stored text');

            const editorType = await content.evaluate(async () => {
                const { JoomlaEditor } = await import('editor-api');
                const editor = JoomlaEditor.get('bfEditor');
                editor.setValue('<p style="color: #9b570a;"><strong>Edited text 📅</strong></p>');
                return editor.getType();
            });
            if (editorType === 'jce') {
                await frame.locator('[aria-controls="wf-editor-preview"]').click();
            }
            await frame.locator('input[type=submit]').first().click();

            await expect(page.locator(`#${link}`)).not.toHaveClass(/show/);
            expect(await page.evaluate((property) => window.BFQMApp.selectedTreeElement.properties[property], key)).toContain('Edited text');
            const previewId = type === 'page' ? 'bfPageIntroPreview' : 'bfSectionDescriptionPreview';
            const preview = page.locator(`#${previewId}`);
            await expect(preview).toBeVisible();
            await expect(page.frameLocator(`#${previewId}`).locator('body')).toContainText('Edited text');
            await expect(preview).toHaveAttribute('sandbox', '');
            await saveQuickMode();
            await selectNode(type);
            await expect(page.frameLocator(`#${previewId}`).locator('strong')).toHaveText('Edited text 📅');
            await page.locator(`a[href="#${link}"]`).click();
            await expect(frame.locator('input[type=submit]').first()).toBeVisible();
            const reopened = page.frames().find((candidate) => /quickmode\.editor/.test(candidate.url()));
            // TinyMCE throws while its document is still being built: keep polling until it is ready.
            await expect.poll(() => reopened.evaluate(async () => {
                const { JoomlaEditor } = await import('editor-api');
                try {
                    return JoomlaEditor.get('bfEditor')?.getRawInstance()?.getContent?.()
                        ?? JoomlaEditor.get('bfEditor')?.getValue() ?? '';
                } catch {
                    return '';
                }
            })).toContain('<strong>Edited text 📅</strong>');
            await page.locator(`#${link} .btn-close`).click();
        });
    }

    test('the options of the editor save every editor and only what they post', async () => {
        // A column no option tab shows must survive the save.
        db('set', String(formId), 'prevwidth', '1234');

        await openQuickMode();
        await page.locator('#tab-scripts').click();
        await page.locator('#s1c2').check();
        await setEditor('jf_script1code', 'function ff_e2eform_init() {}');

        await page.locator('#tab-email').click();
        await page.selectOption('#jf_emaillog', '2');
        await page.selectOption('#jf_emailxml', '3');
        await page.locator('#etype1').check();
        await expect(page.locator('#bfEmailTemplate')).toBeVisible();
        await setEditor('jf_email_custom_template', MAIL_HTML('Admin'));

        await page.locator('#tab-email-user').click();
        await page.selectOption('#jf_mb_emaillog', '1');
        await page.selectOption('#jf_mb_emailxml', '4');
        await expect(page.locator('#bfMbEmailDefault pre')).toBeVisible();
        await page.locator('#mbetype1').check();
        await setEditor('jf_mb_email_custom_template', MAIL_HTML('User'));

        await saveQuickMode();

        const row = formRow(formId);
        expect(row.script1code).toBe('function ff_e2eform_init() {}');
        expect(row.emaillog).toBe('2');
        expect(row.emailxml).toBe('3');
        expect(row.email_type).toBe('1');
        expectMailHtml(row.email_custom_template, 'Admin');
        expect(row.mb_emaillog).toBe('1');
        expect(row.mb_emailxml).toBe('4');
        expect(row.mb_email_type).toBe('1');
        expectMailHtml(row.mb_email_custom_template, 'User');
        expect(row.prevwidth).toBe('1234');

        // After the save the Email tab shows its count, split between its two sub-tabs.
        await openQuickMode();
        const badge = async (id) => Number(await page.locator(`#${id} .bfng-tab-count`).first().textContent({ timeout: 2000 }).catch(() => '0'));
        const total = await badge('tab-email');
        const admin = await badge('tab-email-admin');
        const user = await badge('tab-email-user');
        expect(total).toBeGreaterThan(0);
        expect(admin + user).toBe(total);
    });

    test('the tabs of the add-ons follow their plugin: a disabled plugin has no tab, and its settings are kept', async () => {
        const addons = ['mailchimp', 'salesforce', 'dropbox'];
        const enabled = (element) => JSON.parse(db('plugin', 'breezingforms_addons', element)).enabled;
        const before = Object.fromEntries(addons.map((element) => [element, enabled(element)]));

        try {
            for (const element of addons) {
                db('plugin', 'breezingforms_addons', element, '1');
            }
            db('set', String(formId), 'mailchimp_list_id', 'list-e2e');

            await openQuickMode();
            for (const element of addons) {
                await expect(page.locator(`#tab-${element}`)).toHaveCount(1);
            }

            db('plugin', 'breezingforms_addons', 'mailchimp', '0');
            await openQuickMode();
            await expect(page.locator('#tab-mailchimp')).toHaveCount(0);
            await expect(page.locator('#pane-mailchimp')).toHaveCount(0);
            await expect(page.locator('#tab-salesforce')).toHaveCount(1);
            await expect(page.locator('#tab-dropbox')).toHaveCount(1);

            // Saving with the tab hidden must not erase what it holds.
            await page.locator('#bfFormDescription').fill('Save with a disabled add-on');
            await saveQuickMode();
            expect(formRow(formId).mailchimp_list_id).toBe('list-e2e');
        } finally {
            for (const element of addons) {
                db('plugin', 'breezingforms_addons', element, String(before[element]));
            }
        }
    });

    // Leaving a form that was not modified takes no lock back: Joomla's check-in answers 0, which is not a
    // failure. The list used to show "Check-in failed with the following error:" followed by nothing (issue #224).
    const failureMessages = () => page.locator('#system-message-container joomla-alert[type="danger"], #system-message-container .alert-danger');

    test('closing the QuickMode editor of a form that was not modified shows no error', async () => {
        await openQuickMode();
        // The Close button of the editor is the toolbar button of the task "close".
        await Promise.all([page.waitForNavigation(), page.locator('joomla-toolbar-button[task="close"]').click()]);

        await expect(page).toHaveURL(/view=forms/);
        await expect(failureMessages()).toHaveCount(0);
    });

    test('a QuickMode save keeps the email settings', async () => {
        await openQuickMode();
        await page.locator('#bfFormDescription').fill('Save while preserving email settings');
        await saveQuickMode();

        const row = formRow(formId);
        expectMailHtml(row.email_custom_template, 'Admin');
        expectMailHtml(row.mb_email_custom_template, 'User');
        expect(row.emaillog).toBe('2');
        expect(row.mb_emailxml).toBe('4');
    });

    test('a QuickMode save shows its message on the page', async () => {
        await openQuickMode();
        await page.locator('#bfFormDescription').fill('Save success message check');
        await saveQuickMode();

        await expect(page.locator('joomla-alert[type="success"]')).toContainText(formRow(formId).title);
    });

    test('publishing from the editor keeps its next save and close possible', async () => {
        db('set', String(formId), 'published', '1');
        await openQuickMode();
        const toggled = page.waitForResponse((response) => response.request().method() === 'POST'
            && response.url().includes('com_breezingformsng'));
        await page.locator('#bfFormPublishedToggle').click();
        await toggled;
        await expect.poll(() => formRow(formId).published).toBe('0');

        await page.locator('#bfFormDescription').fill('Save after the publication changed');
        await saveQuickMode();
        expect(formRow(formId).published).toBe('0');

        await Promise.all([page.waitForNavigation(), page.locator('joomla-toolbar-button[task="close"]').click()]);
        await expect(page).toHaveURL(/view=forms/);
        expect(await page.locator('#toolbar-new').count()).toBe(1);
    });

    test('a QuickMode save stores the tree values and the options of the mail', async () => {
        db('set', String(formId), 'pages', '9');
        await openQuickMode();
        const pages = await page.evaluate(() => window.BFQMApp.dataObject.children.length);

        await page.fill('#bfFormMailRecipient', 'tree@example.invalid');
        await saveQuickMode();
        let row = formRow(formId);
        expect(Number(row.pages)).toBe(pages);
        expect(row.emailadr).toBe('tree@example.invalid');

        // Edited on the Emails tab, the recipient stays too.
        await page.locator('#tab-email').click();
        await page.fill('#jf_emailadr', 'options@example.invalid');
        await saveQuickMode();
        row = formRow(formId);
        expect(row.emailadr).toBe('options@example.invalid');
        await expect(page.locator('#bfFormMailRecipient')).toHaveValue('options@example.invalid');
    });

    test('a failed Options save says so, stays on the page and can be tried again', async () => {
        await openQuickMode();
        await page.locator('#bfFormDescription').fill('Retry an options save with pending changes');
        const before = Number(formRow(formId).version);
        const token = await page.evaluate(() => {
            const field = [...document.querySelectorAll('#bfOptionsFieldsWrap input[type=hidden]')]
                .find((input) => /^[0-9a-f]{32}$/.test(input.name));
            const name = field.name;
            field.name = 'badtoken';
            return name;
        });

        await page.locator('joomla-toolbar-button[task="save"] button').click();
        await expect(page.locator('joomla-alert[type="danger"], joomla-alert[type="error"]').first()).toBeVisible();
        expect(Number(formRow(formId).version)).toBe(before);

        await page.evaluate((name) => { document.querySelector('[name="badtoken"]').name = name; }, token);
        await saveQuickMode();
        expect(Number(formRow(formId).version)).toBe(before + 1);
    });

    test('a submission on the site makes a record', async () => {
        // The notifications stay off the journey.
        db('set', String(formId), 'emailntf', '0');
        db('set', String(formId), 'mb_emailntf', '0');
        db('set', String(formId), 'published', '1');
        const before = formRow(formId).records;

        await page.goto(`index.php?option=com_breezingformsng&ff_form=${formId}`);
        await page.locator('[name="ff_nm_firstname[]"]').fill('Ada');
        await Promise.all([page.waitForNavigation(), page.evaluate(() => window.ff_validate_submit())]);

        expect(formRow(formId).records).toBe(before + 1);
    });

    test('a save from another tab reloads the page too', async () => {
        await openQuickMode();
        const before = Number(formRow(formId).version);
        await page.locator('#bfFormDescription').fill('Save from another tab');
        await page.locator('#fragment-2-tab').click();
        await saveQuickMode();

        expect(Number(formRow(formId).version)).toBe(before + 1);
        await expect(page.locator('h1.page-title')).toContainText(`(version ${before + 1})`);

        // Back on the first tab, the Save button still answers.
        await page.locator('#fragment-1-tab').click();
        await page.locator('#bfFormDescription').fill('Second save from another tab');
        await saveQuickMode();
        expect(Number(formRow(formId).version)).toBe(before + 2);
    });

    test('a Stripe amount from a field is required, then checked before any record', async () => {
        await openQuickMode();
        await selectNode('section');
        await page.locator('#bfNewElementButton').click();
        await page.waitForFunction(() => {
            const app = window.BFQMApp;
            const items = [];
            app.getItemsFlattened(app.dataObject, items);
            return items.length === 2;
        });

        const added = await page.evaluate(() => {
            const app = window.BFQMApp;
            const items = [];
            app.getItemsFlattened(app.dataObject, items);
            return items.find((item) => item.properties.bfName !== 'firstname').attributes.id;
        });
        await page.locator(`[id="${added}"] > a`).click();
        await page.waitForFunction((id) => window.BFQMApp.selectedTreeElement.attributes.id === id, added);
        await page.locator('#bfElementTypeButton').click();
        await page.locator('#bfElementTypeOption-bfElementTypeStripe').click();
        await expect(page.locator('#bfElementTypeList')).toBeHidden();
        await page.fill('#bfElementLabel', 'Pay');
        await page.fill('#bfElementName', 'paybutton');
        await page.locator('label[for="bfElementTypeStripeAmountSourceField"]').click();

        // No field chosen: the save stops and says so.
        await page.locator('joomla-toolbar-button[task="save"] button').click();
        await expect(page.locator('#system-message-container')).toContainText('paybutton');

        await page.selectOption('#bfElementTypeStripeAmountField', 'firstname');
        await saveQuickMode();

        const submit = async (value) => {
            await page.goto(`index.php?option=com_breezingformsng&ff_form=${formId}`);
            await page.evaluate((amount) => {
                const form = document.querySelector('form[name^="ff_form"], form[id^="ff_form"]');
                const add = (name, content) => {
                    const input = document.createElement('input');
                    input.type = 'hidden';
                    input.name = name;
                    input.value = content;
                    form.appendChild(input);
                };
                form.querySelector('[name="ff_nm_firstname[]"]').value = amount;
                add('ff_payment_method', 'Stripe');
                add('ff_task', 'submit');
                HTMLFormElement.prototype.submit.call(form);
            }, value);
            await expect(page.locator('.alert-warning').first()).toContainText(/amount|montant/i);
        };

        const before = formRow(formId).records;

        for (const value of ['', 'abc', '0.10']) {
            await submit(value);
        }

        // A Begin Submit piece runs first: what it computes replaces what the browser sent.
        db('set', String(formId), 'piece3cond', '2');
        db('set', String(formId), 'piece3code', "\\Joomla\\CMS\\Factory::getApplication()->getInput()->set('ff_nm_firstname', ['abc']);");
        await submit('25.00');

        expect(formRow(formId).records).toBe(before);
    });

    test('the Stripe button without an action script starts the payment, in both amount modes', async () => {
        db('set', String(formId), 'piece3cond', '0');

        const clickPays = async () => {
            await page.goto(`index.php?option=com_breezingformsng&ff_form=${formId}`);
            await page.locator('[name="ff_nm_firstname[]"]').fill('25.00');

            // The form is posted: what Stripe answers is not part of the journey.
            let posted = '';
            await page.route('**/*', (route) => {
                if (route.request().method() === 'POST' && /ff_payment_method/.test(route.request().postData() || '')) {
                    posted = route.request().postData();
                    return route.fulfill({ status: 200, contentType: 'text/html', body: '<!DOCTYPE html><title>Posted</title>' });
                }
                return route.continue();
            });
            const answered = page.waitForEvent('load');
            await page.locator('[name="ff_nm_paybutton[]"]').click();
            await answered;
            expect(posted).toMatch(/name="ff_payment_method"\s+Stripe/);
            await page.unroute('**/*');
        };

        await clickPays();

        await openQuickMode();
        const stripe = await page.evaluate(() => {
            const app = window.BFQMApp;
            const items = [];
            app.getItemsFlattened(app.dataObject, items);
            const button = items.find((item) => item.properties.bfName === 'paybutton');
            return { id: button.attributes.id, actionClick: Number(button.properties.actionClick) };
        });
        expect(stripe.actionClick).toBe(0);
        await page.locator(`[id="${stripe.id}"] > a`).click();
        await page.waitForFunction((id) => window.BFQMApp.selectedTreeElement.attributes.id === id, stripe.id);
        await page.locator('label[for="bfElementTypeStripeAmountSourceFixed"]').click();
        await page.fill('#bfElementTypeStripeAmount', '25.00');
        await saveQuickMode();

        await clickPays();
    });

    test('a QuickMode save keeps the script of the thank-you page', async () => {
        await openQuickMode();
        await page.locator('#bfNewPageButton').click();
        await selectNode('root');
        await page.locator('#bfFormLastPageThankYou').check();
        await saveQuickMode();

        const row = formRow(formId);
        expect(Number(row.script2cond)).toBe(2);
        expect(row.script2code).toContain('ff_switchpage');
    });

    test('an invalid package identifies the uploaded file safely', async () => {
        const filename = 'invalid-<img src=x>.json';
        const cases = [
            ['{', `The file '${filename}' does not contain valid JSON.`],
            [JSON.stringify({ format: 'breezingformsng-package', version: 999, package: 'e2e-invalid' }), `The package version in the file '${filename}' is not supported.`],
            [JSON.stringify({ format: 'breezingformsng-package', version: 2, package: 'e2e-invalid', metadata: 'invalid' }), `The file '${filename}' is not a valid BFNG package.`],
        ];
        for (const [content, message] of cases) {
            await page.goto(`${ADMIN}?option=com_breezingformsng&view=packages&layout=import`);
            await page.setInputFiles('#bf-package-file', {
                name: filename,
                mimeType: 'application/json',
                buffer: Buffer.from(content),
            });
            await Promise.all([
                page.waitForNavigation(),
                page.locator('#bf-package-file').evaluate((input) => input.form.submit()),
            ]);
            const error = page.locator('joomla-alert[type="danger"], .alert-danger').filter({ hasText: filename });
            await expect(error).toContainText(message);
            await expect(error.locator('img')).toHaveCount(0);
        }
    });

    test('a package import warns about the forms it unpublishes', async () => {
        const name = 'e2e-<i>backend</i>-only';
        const row = formRow(formId);
        ['id', 'records', 'history'].forEach((column) => delete row[column]);
        const packageForm = () => JSON.parse(db('package-form', 'e2e-runmode'));
        const importPackage = async (runmode) => {
            await page.goto(`${ADMIN}?option=com_breezingformsng&view=packages&layout=import`);
            await page.setInputFiles('#bf-package-file', {
                name: 'package.json',
                mimeType: 'application/json',
                buffer: Buffer.from(JSON.stringify({
                    format: 'breezingformsng-package',
                    version: 2,
                    package: 'e2e-runmode',
                    forms: [{ data: { ...row, name, published: 1, runmode }, elements: [] }],
                })),
            });
            await Promise.all([
                page.waitForNavigation(),
                page.locator('#bf-package-file').evaluate((input) => input.form.submit()),
            ]);
        };

        await importPackage(0);
        await expect(page.locator('joomla-alert[type="success"], .alert-success')).toContainText("The package 'e2e-runmode' has been imported.");
        expect(packageForm()).toMatchObject({ published: '1', runmode: '0' });

        await importPackage(1);
        expect(packageForm()).toMatchObject({ published: '0', runmode: '0' });
        const warning = page.locator('joomla-alert[type="warning"], .alert-warning').filter({ hasText: 'e2e-<i>backend</i>-only' });
        await expect(warning).toContainText('Published');
        await expect(warning.locator('i')).toHaveCount(0);

        const log = execFileSync('docker', ['exec', CONTAINER, 'cat', '/var/www/html/administrator/logs/com_breezingformsng.php']).toString();
        expect(log).toContain('package e2e-runmode) was saved as "Backend only"');
        expect(log).toContain('published in the package: 1, before the import: 1');
    });

    test('a real editor form executes the requested compatibility plugin mode', async ({ request }) => {
        const mode = process.env.BFNG_COMPAT_MODE ?? 'pure';
        expect(['pure', 'enabled']).toContain(mode);
        const enabled = mode === 'enabled';
        for (const [folder, element] of [['behaviour', 'compat6'], ['system', 'bfcompat']]) {
            const plugin = JSON.parse(db('plugin', folder, element));
            expect(plugin, `${folder}/${element} must be installed`).not.toBeNull();
            expect(Number(plugin.enabled), `${folder}/${element}`).toBe(enabled ? 1 : 0);
        }
        // Use the form actually created/saved in this serial editor journey.
        // A Classic database fixture is deliberately not publicly renderable.
        db('set', String(formId), 'published', '1');
        db('set', String(formId), 'piece1cond', '2');
        db('set', String(formId), 'piece1code', `
            $compat = [
                'joomla_compat_loaded' => defined('JPATH_PLATFORM'),
                'bf_compat_loaded' => class_exists('BFRequest'),
                'legacy_translation' => class_exists('BFRequest') ? BFText::_('JYES') : null,
            ];
            echo '<script type="application/json" id="bfcompat-runtime-state">' . json_encode($compat) . '</script>';
        `);
        const response = await request.get(`index.php?option=com_breezingformsng&ff_form=${formId}`);
        expect(response.status()).toBe(200);
        const html = await response.text();
        expect(html).toContain(`ff_form${formId}`);
        const marker = html.match(/<script type="application\/json" id="bfcompat-runtime-state">(.*?)<\/script>/s);
        expect(marker, 'the stored form piece must actually execute').not.toBeNull();
        expect(JSON.parse(marker[1])).toEqual({
            joomla_compat_loaded: enabled,
            bf_compat_loaded: enabled,
            legacy_translation: enabled ? 'Yes' : null,
        });
    });
});
