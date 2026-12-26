import { test, expect, request } from '@playwright/test';
import { execFileSync } from 'node:child_process';
import { readFileSync } from 'node:fs';
import { submitLogin } from './login.mjs';

// Functional checks of the protections a source test can only see written: each
// request below is really sent, and what the site did with it is read back from
// its database and its files.

const CONTAINER = process.env.BFNG_E2E_CONTAINER;
const ADMIN = 'administrator/index.php';
const SITE = 'index.php?option=com_breezingformsng';

const db = (...args) => execFileSync('docker', ['exec', '-i', CONTAINER, 'php', '--', ...args], {
    input: readFileSync(new URL('./db.php', import.meta.url)),
}).toString();
const dbJson = (...args) => JSON.parse(db(...args));
const sh = (command) => execFileSync('docker', ['exec', CONTAINER, 'sh', '-c', command]).toString().trim();

const MANAGER = 'e2e_manager';
const PASSWORD = 'E2e-Manager-123!';
const MANAGER_GROUP = 6;
const TOKEN = /name="([0-9a-f]{32})" value="1"/;

test.describe.configure({ mode: 'serial' });

test.describe('security, as the site really answers', () => {
    let admin;
    let textForm;
    let fileForm;
    let record;
    let originalRules;

    const login = async (page, username, password) => {
        await page.goto(ADMIN);
        await submitLogin(page, username, password);
    };

    // A QuickMode form with one element of the given type, published, without notifications.
    const createForm = async (page, name, type, elementName) => {
        const selectNode = async (kind) => {
            const id = await (await page.waitForFunction((wanted) => [...document.querySelectorAll('#bfElementExplorer li.jstree-node')]
                .map((node) => node.id)
                .find((nodeId) => window.BFQMApp.treeModel.getNodeType(window.BFQMApp.treeModel.find(nodeId)) === wanted) || false, kind, { timeout: 30000 })).jsonValue();
            await page.locator(`[id="${id}"] > a`).click();
            await page.waitForFunction((wanted) => window.BFQMApp.treeModel.getNodeType(window.BFQMApp.selectedTreeElement) === wanted, kind);
        };

        await page.goto(`${ADMIN}?option=com_breezingformsng&task=quickmode.display&form=0`);
        await page.waitForFunction(() => window.BFQMApp && window.BFQMApp.selectedTreeElement);
        await page.fill('#bfFormTitle', name);
        await page.fill('#bfFormName', name);
        await page.locator('#bfNewPageButton').click();
        await selectNode('page');
        await page.locator('#bfNewSectionButton').click();
        await selectNode('section');
        await page.locator('#bfNewElementButton').click();
        await selectNode('element');
        await page.locator('#bfElementTypeButton').click();
        await page.locator(`#bfElementTypeOption-bfElementType${type}`).click();
            await expect(page.locator('#bfElementTypeList')).toBeHidden();
        await page.fill('#bfElementLabel', elementName);
        await page.fill('#bfElementName', elementName);
        if (type === 'File') {
            // The chunked upload, which the ticket protects, is the HTML5 uploader of the element.
            await page.evaluate(() => {
                const box = document.getElementById('bfElementFileAdvancedHtml5Uploader');
                box.checked = true;
                box.dispatchEvent(new Event('change', { bubbles: true }));
            });
        }
        await selectNode('section');

        const reloaded = page.waitForEvent('load', { timeout: 45000 });
        await page.locator('joomla-toolbar-button[task="save"] button').click();
        await reloaded;
        await page.waitForFunction(() => window.BFQMApp && window.BFQMApp.selectedTreeElement);

        const id = Number(new URL(page.url()).searchParams.get('form'));
        expect(id).toBeGreaterThan(0);
        db('set', String(id), 'published', '1');
        db('set', String(id), 'emailntf', '0');
        db('set', String(id), 'mb_emailntf', '0');
        const token = await page.evaluate(() => Joomla.getOptions('csrf.token'));
        await page.request.get(`${ADMIN}?option=com_breezingformsng&task=quickmode.close&form=${id}&${token}=1`);

        return id;
    };

    // The form of the site as a visitor gets it: its action, its fields and the token of its session.
    const openForm = async (api, id) => {
        const html = await (await api.get(`${SITE}&ff_form=${id}`)).text();
        const form = html.match(new RegExp(`<form[^>]*name="ff_form${id}"[^>]*>`))?.[0];
        expect(form, 'the form is on the page').toBeTruthy();

        return {
            action: form.match(/action="([^"]+)"/)[1],
            token: html.match(TOKEN)?.[1],
            html,
        };
    };

    const records = (id) => Number(db('records-count', String(id)));

    const saveTree = async (page, id, mutate, expectedStatus = 200) => {
        await page.goto(`${ADMIN}?option=com_breezingformsng&task=quickmode.display&form=${id}`);
        await page.waitForFunction(() => window.BFQMApp && window.BFQMApp.selectedTreeElement);
        const tree = JSON.parse(Buffer.from(dbJson('form', String(id)).template_code, 'base64').toString());
        mutate(tree);
        const options = await page.evaluate(() => ({
            csrf: Joomla.getOptions('csrf.token'),
            revision: Joomla.getOptions('com_breezingformsng.quickmode-save').revision,
        }));
        const response = await page.request.post(ADMIN, {
            form: {
                option: 'com_breezingformsng', task: 'quickmode.doAjaxSave', form: String(id),
                chunksLength: '1', chunkIdx: '0', chunk: Buffer.from(JSON.stringify(tree)).toString('base64'),
                rndAdd: `security${Date.now()}`, formRevision: options.revision, recordVersion: '1', [options.csrf]: '1',
            },
        });
        await page.request.get(`${ADMIN}?option=com_breezingformsng&task=quickmode.close&form=${id}&${options.csrf}=1`);
        expect(response.status(), await response.text()).toBe(expectedStatus);
    };

    const saveProperties = (page, id, elementName, properties, expectedStatus = 200) => saveTree(page, id, (tree) => {
        const update = (node) => {
            if (node.properties?.bfName === elementName) Object.assign(node.properties, properties);
            for (const child of node.children ?? []) update(child);
        };
        update(tree);
    }, expectedStatus);

    test.beforeAll(async ({ browser }) => {
        originalRules = db('read-component-rules');
        // Two QuickMode forms are built through the editor.
        test.setTimeout(240000);
        admin = await browser.newPage();
        await admin.route('**/plg_system_guidedtours/**', (route) => route.abort());
        await login(admin, process.env.BFNG_E2E_USER, process.env.BFNG_E2E_PASSWORD);

        textForm = await createForm(admin, 'e2e_sec_text', 'Text', 'firstname');
        fileForm = await createForm(admin, 'e2e_sec_file', 'File', 'attachment');
    });

    test.afterAll(async () => {
        db('component-rules', originalRules);
        await admin.close();
    });

    test('list-shaped properties are refused for every node kind without changing the saved form', async ({ baseURL }) => {
        test.setTimeout(120000);
        const before = dbJson('form', String(textForm));
        const elements = dbJson('form-elements', String(textForm));
        for (const kind of ['root', 'page', 'section', 'element']) {
            await saveTree(admin, textForm, (tree) => {
                const replace = (node) => {
                    if (node.properties?.type === kind) node.properties = ['x'];
                    for (const child of node.children ?? []) replace(child);
                };
                replace(tree);
            }, 400);
            const after = dbJson('form', String(textForm));
            for (const key of ['template_code', 'template_areas', 'version', 'history']) expect(after[key]).toBe(before[key]);
            expect(dbJson('form-elements', String(textForm))).toEqual(elements);
        }
        const guest = await request.newContext({ baseURL });
        try {
            expect((await openForm(guest, textForm)).html).toContain('ff_nm_firstname');
        } finally {
            await guest.dispose();
        }
    });

    test('history restores a valid form and rolls back malformed historical properties', async () => {
        test.setTimeout(120000);
        const history = dbJson('form-history', String(textForm))[0];
        expect(history).toBeTruthy();
        const originalData = history.version_data;
        const restore = async () => {
            await admin.goto(`${ADMIN}?option=com_breezingformsng&task=quickmode.display&form=${textForm}`);
            await admin.waitForFunction(() => window.BFQMApp && window.BFQMApp.selectedTreeElement);
            const csrf = await admin.evaluate(() => Joomla.getOptions('csrf.token'));
            await admin.request.get(`${ADMIN}?option=com_breezingformsng&task=quickmode.close&form=${textForm}&${csrf}=1`);
            return admin.request.get(`${ADMIN}?option=com_breezingformsng&task=form.loadhistory&version_id=${history.version_id}&${csrf}=1`, { maxRedirects: 0 });
        };
        await saveProperties(admin, textForm, 'firstname', { placeholder: 'Changed since the historical version' });
        await restore();
        const restoredTree = JSON.parse(Buffer.from(dbJson('form', String(textForm)).template_code, 'base64').toString());
        expect(JSON.stringify(restoredTree)).not.toContain('Changed since the historical version');
        try {
            for (const properties of [['x'], { type: 'root', description: ['invalid'] }]) {
                const columns = JSON.parse(originalData);
                const tree = JSON.parse(Buffer.from(columns.template_code, 'base64').toString());
                tree.properties = properties;
                columns.template_code = Buffer.from(JSON.stringify(tree)).toString('base64');
                columns.title = 'Must be rolled back';
                db('history-data', String(history.version_id), JSON.stringify(columns));
                const before = dbJson('form', String(textForm));
                const elements = dbJson('form-elements', String(textForm));
                await restore();
                const after = dbJson('form', String(textForm));
                for (const key of ['title', 'template_code', 'template_areas', 'version', 'history']) expect(after[key]).toBe(before[key]);
                expect(dbJson('form-elements', String(textForm))).toEqual(elements);
            }
        } finally {
            db('history-data', String(history.version_id), originalData);
            const csrf = await admin.evaluate(() => Joomla.getOptions('csrf.token'));
            await admin.request.get(`${ADMIN}?option=com_breezingformsng&task=quickmode.close&form=${textForm}&${csrf}=1`);
        }
    });

    test('QuickMode refuses a save after another edit and rolls back its checkout', async () => {
        const formId = String(textForm);
        const url = `${ADMIN}?option=com_breezingformsng&task=quickmode.display&form=${formId}`;
        await admin.goto(url);
        await admin.waitForFunction(() => window.BFQMApp && window.BFQMApp.selectedTreeElement);
        const before = dbJson('form', formId);
        const newTitle = 'e2e_sec_text_current';

        // Simulate a newer revision already saved and checked in.
        db('set', formId, 'title', newTitle);
        try {
            await admin.fill('#bfFormTitle', 'e2e_sec_text_stale');
            const response = admin.waitForResponse((answer) => answer.request().method() === 'POST'
                && answer.request().postData()?.includes('task=quickmode.doAjaxSave')
                && answer.status() === 409);
            await admin.locator('joomla-toolbar-button[task="save"] button').click();
            await response;

            const current = dbJson('form', formId);
            expect(current.title).toBe(newTitle);
            expect(current.template_code).toBe(before.template_code);
            expect(current.version).toBe(before.version);
            expect(Number(current.checked_out ?? 0)).toBe(0);
        } finally {
            db('set', formId, 'title', before.title);
        }
    });

    test.describe('the CSRF token of the site submission', () => {
        let api;

        test.beforeAll(async ({ baseURL }) => {
            api = await request.newContext({ baseURL });
        });

        test.afterAll(async () => {
            await api.dispose();
        });

        const submit = async (fields, form) => api.post(form.action, {
            form: { ff_task: 'submit', ff_form: String(textForm), 'ff_nm_firstname[]': 'Ada', ...fields },
        });

        test('a submission with the token of its page makes a record', async () => {
            const form = await openForm(api, textForm);
            expect(form.token).toBeTruthy();
            const before = records(textForm);

            const response = await submit({ [form.token]: '1' }, form);

            expect(response.status()).toBe(200);
            expect(records(textForm)).toBe(before + 1);
            record = dbJson('record', 'last', String(textForm));
        });

        test('a submission without a token is rejected and stores nothing', async () => {
            const form = await openForm(api, textForm);
            const before = records(textForm);

            const response = await submit({}, form);

            expect(response.status()).toBe(403);
            expect(records(textForm)).toBe(before);
        });

        test('a submission with an invalid token is rejected and stores nothing', async () => {
            const form = await openForm(api, textForm);
            const before = records(textForm);

            for (const token of ['0'.repeat(32), form.token.split('').reverse().join('')]) {
                const response = await submit({ [token]: '1' }, form);
                expect(response.status(), token).toBe(403);
            }
            expect(records(textForm)).toBe(before);
        });

        test('the token of another session is rejected', async ({ baseURL }) => {
            const other = await request.newContext({ baseURL });
            const stranger = await openForm(other, textForm);
            await other.dispose();
            const form = await openForm(api, textForm);
            const before = records(textForm);

            const response = await submit({ [stranger.token]: '1' }, form);

            expect(response.status()).toBe(403);
            expect(records(textForm)).toBe(before);
        });
    });

    test.describe('a user the permissions of the component do not allow', () => {
        let page;
        let csrf;
        const integratorFixtures = [];

        const ajax = (task, fields) => page.evaluate(async ([url, data]) => {
            const body = new FormData();
            Object.entries(data).forEach(([key, value]) => body.append(key, value));
            const response = await fetch(url, { method: 'POST', body, credentials: 'same-origin' });

            return { status: response.status, text: (await response.text()).slice(0, 300) };
        }, [`/${ADMIN}?option=com_breezingformsng&task=${task}`, fields]);

        test.beforeAll(async ({ browser }) => {
            db('create-user', MANAGER, PASSWORD, String(MANAGER_GROUP));
            page = await browser.newPage();
            await page.route('**/plg_system_guidedtours/**', (route) => route.abort());
            await login(page, MANAGER, PASSWORD);
            csrf = await page.evaluate(() => Joomla.getOptions('csrf.token'));
        });

        test.afterAll(async () => {
            for (const ruleId of integratorFixtures) {
                db('delete-integrator-rule', String(ruleId));
            }
            db('component-rules', originalRules);
            await page.close();
        });

        test('without the right to manage the component, its screens are denied', async () => {
            db('component-rules', '{}');
            expect(csrf).toMatch(/^[0-9a-f]{32}$/);

            for (const view of ['records', 'forms', 'about']) {
                const response = await page.goto(`${ADMIN}?option=com_breezingformsng&view=${view}`);
                expect(response.status(), view).toBe(403);
                await expect(page.locator('main, body')).not.toContainText('Audit information');
            }
        });

        test('an editor without Manage Code cannot store executable values or server attachment paths', async ({ baseURL }) => {
            db('component-rules', JSON.stringify({
                'core.manage': { [MANAGER_GROUP]: 1 }, 'core.edit': { [MANAGER_GROUP]: 1 },
                'core.edit.state': { [MANAGER_GROUP]: 1 }, 'breezingformsng.code': { [MANAGER_GROUP]: 0 },
            }));
            const before = dbJson('form', String(textForm));
            const php = '<?php return "BFNG-UNAUTHORISED-MARKER"; ?>';
            const properties = { value: php, value_translationfr: php, choiceDefaultValue: php, mailbackfile: '/etc/os-release' };
            try {
                await saveProperties(page, textForm, 'firstname', properties);
                const current = dbJson('form', String(textForm));
                const tree = Buffer.from(current.template_code, 'base64').toString();
                expect(tree).not.toContain('BFNG-UNAUTHORISED-MARKER');
                expect(tree).not.toContain('/etc/os-release');
                const elements = dbJson('form-elements', String(textForm));
                expect(elements[0].data1).toBe('');
                expect(elements[0].mailbackfile).toBe('');
                const guest = await request.newContext({ baseURL });
                try {
                    const form = await openForm(guest, textForm);
                    expect(form.html).not.toContain('BFNG-UNAUTHORISED-MARKER');
                } finally {
                    await guest.dispose();
                }

                // Positive control: an authorised editor may still set a dynamic default.
                await saveProperties(admin, textForm, 'firstname', { value: '<?php return "BFNG-AUTHORISED"; ?>' });
                await saveProperties(page, textForm, 'firstname', { value: php });
                expect(dbJson('form-elements', String(textForm))[0].data1).toBe('<?php return "BFNG-AUTHORISED"; ?>');
            } finally {
                await saveProperties(admin, textForm, 'firstname', { value: '', choiceDefaultValue: '', value_translationfr: '', mailbackfile: '' });
                db('set', String(textForm), 'published', before.published);
                db('component-rules', '{}');
            }
        });

        test('two saves through a file element cannot promote a stored path to executable PHP', async ({ baseURL }) => {
            db('component-rules', JSON.stringify({
                'core.manage': { [MANAGER_GROUP]: 1 }, 'core.edit': { [MANAGER_GROUP]: 1 },
                'core.edit.state': { [MANAGER_GROUP]: 1 }, 'breezingformsng.code': { [MANAGER_GROUP]: 0 },
            }));
            const php = '<?php return "BFNG-TYPE-TRANSITION-MARKER"; ?>';
            const find = (node, name) => node.properties?.bfName === name ? node
                : (node.children ?? []).map((child) => find(child, name)).find(Boolean);
            let original;
            try {
                await saveTree(page, textForm, (tree) => {
                    original = structuredClone(find(tree, 'firstname').properties);
                    const copy = structuredClone(find(tree, 'firstname'));
                    copy.attributes.id = 'securityTypeProbe';
                    Object.assign(copy.properties, { bfType: 'bfFile', bfName: 'securityTypeProbe', label: 'Security type probe', dbId: 0,
                        uploadDirectory: php, allowedFileExtensions: 'pdf', timestamp: false, html5: false,
                        attachToUserMail: false, attachToAdminMail: false });
                    delete copy.properties.value;
                    const insert = (node) => {
                        if ((node.children ?? []).some((child) => child.properties?.bfName === 'firstname')) {
                            node.children.push(copy);
                            return true;
                        }
                        return (node.children ?? []).some(insert);
                    };
                    expect(insert(tree)).toBe(true);
                });
                const inserted = dbJson('form-elements', String(textForm)).find((row) => row.name === 'securityTypeProbe');
                expect(inserted.type).toBe('File Upload');
                expect(inserted.data1).toBe('');
                expect(Buffer.from(dbJson('form', String(textForm)).template_code, 'base64').toString()).not.toContain('BFNG-TYPE-TRANSITION-MARKER');

                await saveTree(page, textForm, (tree) => {
                    const node = find(tree, 'securityTypeProbe');
                    node.properties = { ...original, bfName: 'securityTypeProbe', label: 'Security type probe', dbId: node.properties.dbId, value: php };
                });
                const updated = dbJson('form-elements', String(textForm)).find((row) => row.name === 'securityTypeProbe');
                expect(updated.type).toBe('Text');
                expect(updated.data1).toBe('');
                const guest = await request.newContext({ baseURL });
                try {
                    expect((await openForm(guest, textForm)).html).not.toContain('BFNG-TYPE-TRANSITION-MARKER');
                } finally {
                    await guest.dispose();
                }
            } finally {
                await saveTree(admin, textForm, (tree) => {
                    const remove = (node) => {
                        if (node.children) node.children = node.children.filter((child) => child.properties?.bfName !== 'securityTypeProbe');
                        for (const child of node.children ?? []) remove(child);
                    };
                    remove(tree);
                });
                db('component-rules', '{}');
            }
        });

        test('structured text values are rejected atomically and leave the public form usable', async ({ baseURL }) => {
            test.setTimeout(180000);
            db('component-rules', JSON.stringify({
                'core.manage': { [MANAGER_GROUP]: 1 }, 'core.edit': { [MANAGER_GROUP]: 1 },
                'breezingformsng.code': { [MANAGER_GROUP]: 0 },
            }));
            const before = dbJson('form', String(textForm));
            const elements = dbJson('form-elements', String(textForm));
            try {
                const invalidProperties = ['value', 'value_translationfr', 'choiceDefaultValue', 'uploadDirectory', 'list', 'group', 'image',
                    'placeholder', 'hint', 'placeholder_translationfr', 'hint_translationfr',
                    'size', 'labelPosition', 'width', 'description', 'futureTextProperty'];
                for (const key of invalidProperties) {
                    for (const value of [['unexpected'], { unexpected: 'value' }]) {
                        await saveProperties(page, textForm, 'firstname', { [key]: value }, 400);
                        const after = dbJson('form', String(textForm));
                        expect(after.template_code).toBe(before.template_code);
                        expect(after.template_areas).toBe(before.template_areas);
                        expect(after.version).toBe(before.version);
                        expect(dbJson('form-elements', String(textForm))).toEqual(elements);
                    }
                }
                await saveTree(page, textForm, (tree) => {
                    tree.children[0].properties = ['x'];
                }, 400);
                expect(dbJson('form', String(textForm)).template_code).toBe(before.template_code);
                expect(dbJson('form-elements', String(textForm))).toEqual(elements);
                const guest = await request.newContext({ baseURL });
                try {
                    expect((await openForm(guest, textForm)).html).toContain('ff_nm_firstname');
                } finally {
                    await guest.dispose();
                }
            } finally {
                db('component-rules', '{}');
            }
        });

        test('without the right to manage the component, a state change is denied and changes nothing', async () => {
            db('component-rules', '{}');

            const answer = await ajax('records.setState', { record_id: String(record.id), state: '2', [csrf]: '1' });

            expect(answer.status).toBe(403);
            expect(dbJson('record', String(record.id)).state).toBe('1');
        });

        test('the audit summary requires a valid token and component permission', async () => {
            db('component-rules', '{}');

            const withoutToken = await ajax('dashboard.auditSummary', {});
            const invalidToken = await ajax('dashboard.auditSummary', { ['0'.repeat(32)]: '1' });
            const denied = await ajax('dashboard.auditSummary', { [csrf]: '1' });

            expect(withoutToken.status).toBe(403);
            expect(invalidToken.status).toBe(403);
            expect(denied.status).toBe(403);
            expect(denied.text).not.toContain('issues_total');

            db('component-rules', JSON.stringify({ 'core.manage': { [MANAGER_GROUP]: 1 } }));
            const manageOnly = await ajax('dashboard.auditSummary', { [csrf]: '1' });

            expect(manageOnly.status).toBe(403);

            db('component-rules', JSON.stringify({
                'core.manage': { [MANAGER_GROUP]: 1 },
                'breezingformsng.configuration': { [MANAGER_GROUP]: 1 },
            }));
            const allowed = await ajax('dashboard.auditSummary', { [csrf]: '1' });

            expect(allowed.status).toBe(200);
            const payload = JSON.parse(allowed.text);
            expect(payload.data).toEqual(expect.objectContaining({ issues: expect.any(Number), errors: expect.any(Number) }));
            expect(payload.data).not.toHaveProperty('report');
            expect(payload.data).not.toHaveProperty('tables');
        });

        test('allowed to manage but not to change states, a record cannot be archived', async () => {
            db('component-rules', JSON.stringify({ 'core.manage': { [MANAGER_GROUP]: 1 }, 'core.edit.state': { [MANAGER_GROUP]: 0 } }));

            const list = await page.goto(`${ADMIN}?option=com_breezingformsng&view=records`);
            expect(list.status()).toBe(200);

            const answer = await ajax('records.setState', { record_id: String(record.id), state: '2', [csrf]: '1' });

            expect(answer.status).toBe(403);
            expect(dbJson('record', String(record.id)).state).toBe('1');
        });

        test('form options and the QuickMode lock require the form ACLs', async () => {
            db('component-rules', JSON.stringify({
                'core.manage': { [MANAGER_GROUP]: 1 },
                'core.edit': { [MANAGER_GROUP]: 0 },
                'core.edit.state': { [MANAGER_GROUP]: 0 },
            }));

            const before = dbJson('form', String(textForm));
            const deniedSave = await ajax('forms.saveOptions', {
                id: String(textForm), title: 'e2e_unauthorized_title', [csrf]: '1',
            });
            const deniedDebug = await ajax('forms.setDebug', {
                id: String(textForm), state: '1', [csrf]: '1',
            });

            expect(deniedSave.status).toBe(403);
            expect(deniedDebug.status).toBe(403);
            expect(dbJson('form', String(textForm)).title).toBe(before.title);
            expect(dbJson('form', String(textForm)).debug_mode).toBe(before.debug_mode);

            db('set', String(textForm), 'checked_out', '0');
            await page.goto(`${ADMIN}?option=com_breezingformsng&task=quickmode.display&form=${textForm}`);

            expect(new URL(page.url()).searchParams.get('view')).toBe('forms');
            expect(Number(dbJson('form', String(textForm)).checked_out ?? 0)).toBe(0);

            // A valid edit session can render the editor, but a cross-site GET
            // cannot acquire the lock because rendering no longer mutates state.
            db('component-rules', JSON.stringify({
                'core.manage': { [MANAGER_GROUP]: 1 },
                'core.edit': { [MANAGER_GROUP]: 1 },
                'core.edit.state': { [MANAGER_GROUP]: 0 },
            }));
            const editor = await page.goto(`${ADMIN}?option=com_breezingformsng&task=quickmode.display&form=${textForm}`);

            expect(editor.status()).toBe(200);
            expect(Number(dbJson('form', String(textForm)).checked_out ?? 0)).toBe(0);

            const allowedEdit = await ajax('forms.saveOptions', {
                id: String(textForm), title: before.title, published: '0', [csrf]: '1',
            });

            expect(allowedEdit.status).toBe(200);
            expect(Number(dbJson('form', String(textForm)).published)).toBe(Number(before.published));
        });

        test('Integrator state and permanent deletion each require their Joomla ACL right', async () => {
            const ruleId = Number(db('create-integrator-rule', String(textForm)));
            integratorFixtures.push(ruleId);
            expect(ruleId).toBeGreaterThan(0);

            db('component-rules', JSON.stringify({
                'core.manage': { [MANAGER_GROUP]: 1 },
                'breezingformsng.code': { [MANAGER_GROUP]: 1 },
                'core.edit.state': { [MANAGER_GROUP]: 0 },
                'core.delete': { [MANAGER_GROUP]: 0 },
            }));

            const list = await page.goto(`${ADMIN}?option=com_breezingformsng&view=integrator`);
            expect(list.status()).toBe(200);

            const deniedToggle = await ajax('integrator.setPublished', {
                id: String(ruleId), state: '0', [csrf]: '1',
            });
            const deniedTrash = await ajax('integrator.trash', {
                'cid[]': String(ruleId), [csrf]: '1',
            });

            expect(deniedToggle.status).toBe(403);
            expect(deniedTrash.status).toBe(403);
            expect(db('integrator-rule-state', String(ruleId))).toBe('1');

            // Seed the trash directly, then prove the user still cannot empty it.
            db('set-integrator-rule-state', String(ruleId), '-2');
            const deniedDelete = await ajax('integrator.remove', {
                'cid[]': String(ruleId), [csrf]: '1',
            });

            expect(deniedDelete.status).toBe(403);
            expect(db('integrator-rule-state', String(ruleId))).toBe('-2');

            // About's bulk action must enforce the same right as the list, also for who may configure.
            db('component-rules', JSON.stringify({
                'core.manage': { [MANAGER_GROUP]: 1 },
                'breezingformsng.code': { [MANAGER_GROUP]: 1 },
                'breezingformsng.configuration': { [MANAGER_GROUP]: 1 },
                'core.edit.state': { [MANAGER_GROUP]: 0 },
                'core.delete': { [MANAGER_GROUP]: 0 },
            }));
            await ajax('dashboard.emptyItemsTrash', { trash_type: 'integrator', [csrf]: '1' });
            expect(db('integrator-rule-state', String(ruleId))).toBe('-2');
        });

        test('a record of a visitor is not opened for edition without the right to edit', async () => {
            db('component-rules', JSON.stringify({ 'core.manage': { [MANAGER_GROUP]: 1 }, 'core.edit': { [MANAGER_GROUP]: 0 } }));

            await page.goto(`${ADMIN}?option=com_breezingformsng&task=record.edit&id=${record.id}`);

            await expect(page.locator('form#adminForm [name^="jform"], #record-section-values')).toHaveCount(0);
        });

        test('the same user, once allowed, does change the state: the denials above come from the permissions', async () => {
            const rights = {
                'core.manage': { [MANAGER_GROUP]: 1 },
                'core.edit.state': { [MANAGER_GROUP]: 1 },
            };
            db('component-rules', JSON.stringify(rights));
            const denied = await ajax('records.setState', { record_id: String(record.id), state: '2', [csrf]: '1' });
            expect(denied.status).toBe(403);
            expect(dbJson('record', String(record.id)).state).toBe('1');

            db('component-rules', JSON.stringify({
                ...rights,
                'breezingformsng.viewrecords': { [MANAGER_GROUP]: 1 },
            }));

            const answer = await ajax('records.setState', { record_id: String(record.id), state: '2', [csrf]: '1' });

            expect(answer.status).toBe(200);
            expect(dbJson('record', String(record.id)).state).toBe('2');
            await ajax('records.setState', { record_id: String(record.id), state: '1', [csrf]: '1' });
            expect(dbJson('record', String(record.id)).state).toBe('1');
        });
    });

    test.describe('the upload of a file on the site', () => {
        let api;
        let form;
        const upload = (fields, name = 'report.txt') => api.post(`${SITE}&flashUpload=1`, {
            multipart: {
                form: String(fileForm),
                itemName: 'attachment',
                offset: '0',
                name,
                ...fields,
                Filedata: { name, mimeType: 'text/plain', buffer: Buffer.from('payload') },
            },
        });
        const tmpFiles = () => sh("find /var/www/html/tmp -type f -name '*_flashtmp' 2>/dev/null | sort");
        const strays = () => sh("find /var /tmp /var/www -xdev -type f \\( -name '*evil*' -o -name '*passwd*' \\) -not -path '/var/www/html/tmp/*' -not -path '/var/lib/*' -not -path '/var/cache/*' -not -path '*/vendor/*' 2>/dev/null | sort");

        test.beforeAll(async ({ baseURL }) => {
            api = await request.newContext({ baseURL });
            form = await openForm(api, fileForm);
        });

        test.afterAll(async () => {
            sh("rm -rf /var/www/html/tmp/*_flashtmp /var/www/html/tmp/*/*_flashtmp /var/www/html/tmp/*/chunks 2>/dev/null || true");
            await api.dispose();
        });

        test('the page of the form issues the ticket of its session', async () => {
            expect(form.html).toMatch(/name="bfFlashUploadTicket" value="[0-9a-f]{32}"/);
        });

        test('an upload with a ticket the session never got is refused and stores nothing', async () => {
            const before = tmpFiles();

            const response = await upload({ bfFlashUploadTicket: 'f'.repeat(32) });

            // The request is ignored as it was before: an empty answer, and no file.
            expect(response.status()).toBe(200);
            expect(await response.text()).toBe('');
            expect(tmpFiles()).toBe(before);
        });

        test('an upload with a ticket that is no ticket is refused and stores nothing', async () => {
            const before = tmpFiles();

            for (const ticket of ['../../../evil', 'x'.repeat(32), '']) {
                await upload({ bfFlashUploadTicket: ticket });
            }

            expect(tmpFiles()).toBe(before);
            expect(strays()).toBe('');
        });

        test('an element name made of a path is refused and stores nothing', async () => {
            const ticket = form.html.match(/name="bfFlashUploadTicket" value="([0-9a-f]{32})"/)[1];
            const before = tmpFiles();

            for (const itemName of ['../../evil', '..\\..\\evil', 'a/b']) {
                await upload({ bfFlashUploadTicket: ticket, itemName });
            }

            expect(tmpFiles()).toBe(before);
            expect(strays()).toBe('');
        });

        test('a file named as a path stays in the temporary folder, under a neutral name', async () => {
            const ticket = form.html.match(/name="bfFlashUploadTicket" value="([0-9a-f]{32})"/)[1];
            const before = strays();

            for (const name of ['../../../../evil.pdf', '..\\..\\evil.pdf', '/etc/passwd.pdf', 'evil.php%00.pdf']) {
                const response = await upload({ bfFlashUploadTicket: ticket }, name);
                expect(response.status(), name).toBe(200);
            }

            // Nothing outside the temporary folder of the uploads, whatever the name asked for.
            expect(strays()).toBe(before);
            const stored = tmpFiles().split('\n').filter(Boolean);
            expect(stored.length).toBeGreaterThan(0);
            for (const file of stored) {
                expect(file).toMatch(/^\/var\/www\/html\/tmp\/breezingformsng\/uploads\/[^/\\]+_flashtmp$/);
                expect(file).not.toContain('..');
                // Whatever the name, the file cannot be run as a script.
                expect(file).not.toMatch(/\.php$/);
            }
            // The path and the null byte are gone from the names: only their file name is left.
            expect([...new Set(stored.map((file) => file.split('/').pop().split('_attachment_')[0]))].sort())
                .toEqual(['evil.pdf', 'evilphp00.pdf', 'passwd.pdf']);
        });

        test('a script, or a type the field does not list, is refused from the first chunk and stores nothing', async () => {
            const ticket = form.html.match(/name="bfFlashUploadTicket" value="([0-9a-f]{32})"/)[1];
            const before = tmpFiles();

            for (const name of ['../../../../evil.php', '/etc/passwd', 'notes.txt']) {
                const response = await upload({ bfFlashUploadTicket: ticket }, name);
                expect(response.headers()['x-breezingforms-upload'], name).toBeUndefined();
                expect(await response.text(), name).not.toBe('');
            }

            expect(tmpFiles()).toBe(before);
            expect(strays()).toBe('');
        });

        test('HTML5 uploads protect a fresh final directory before making submitted files available', async ({ baseURL }) => {
            const folder = `bfng-security-${fileForm}`;
            const previousDirectory = dbJson('form-elements', String(fileForm)).find((row) => row.name === 'attachment').data1;
            try {
                await saveProperties(admin, fileForm, 'attachment', { html5: true, uploadDirectory: `{mospath}/media/${folder}|` });
                form = await openForm(api, fileForm);
                const ticket = form.html.match(/name="bfFlashUploadTicket" value="([0-9a-f]{32})"/)[1];
                const uploaded = await upload({ bfFlashUploadTicket: ticket }, 'private-document.pdf');
                expect(uploaded.headers()['x-breezingforms-upload']).toBeDefined();
                const before = records(fileForm);
                const submitted = await api.post(form.action, {
                    form: { ff_task: 'submit', ff_form: String(fileForm), bfFlashUploadTicket: ticket, [form.token]: '1' },
                });
                expect(submitted.status()).toBe(200);
                expect(records(fileForm)).toBe(before + 1);
                const files = sh(`find /var/www/html/media/${folder} -maxdepth 1 -type f -name '*.pdf'`);
                expect(files).toContain('.pdf');
                expect(sh(`cat /var/www/html/media/${folder}/.htaccess`)).toContain('Require all denied');
                const guest = await request.newContext({ baseURL });
                try {
                    for (const path of [...files.split('\n'), `/var/www/html/media/${folder}/index.html`]) {
                        expect((await guest.get(path.replace('/var/www/html/', ''))).status()).toBe(403);
                    }
                } finally {
                    await guest.dispose();
                }
            } finally {
                await saveProperties(admin, fileForm, 'attachment', { uploadDirectory: previousDirectory });
            }
        });
    });

    test.describe('the payment of a Stripe form', () => {
        test('a webhook for a form without a Stripe element is refused', async ({ baseURL }) => {
            const api = await request.newContext({ baseURL });
            const before = records(textForm);

            const response = await api.post(`${SITE}&stripeWebhook=1&form_id=${textForm}`, {
                headers: { 'Content-Type': 'application/json', 'Stripe-Signature': 't=1,v1=00' },
                data: { id: 'evt_1', type: 'checkout.session.completed' },
            });

            expect(response.status()).toBe(400);
            expect(records(textForm)).toBe(before);
            expect(dbJson('record', String(record.id)).paypal_tx_id).toBe('');
            await api.dispose();
        });

        test('a payment is stored once: its replay changes nothing', async () => {
            const result = dbJson('pay-twice', String(record.id));

            expect(result.first).toBe(true);
            expect(result.second).toBe(false);
            expect(result.paypal_tx_id).toBe('Stripe: pi_first');
            expect(result.paypal_payment_date).toBe('2026-01-01 10:00:00');
            expect(dbJson('record', String(record.id)).paypal_tx_id).toBe('Stripe: pi_first');
        });
    });

    test.describe('a package whose references do not hold together', () => {
        const form = (sourceId, name) => ({
            source_id: sourceId,
            data: { name, title: name, published: 1, pages: 1 },
            elements: [],
        });
        // The package column holds 30 characters.
        const packageOf = (kind, parts) => {
            const name = `e2e-${kind}-${String(Date.now()).slice(-7)}`;

            return { format: 'breezingformsng-package', version: 3, package: name, ...parts(name) };
        };
        const written = (payload) => ({
            forms: dbJson('forms-count', payload.package).package,
            rules: Number(db('rules-count', payload.package)),
        });
        // As a user sends it: the page reads the file and asks the server for a
        // preview first, and answers Import once that is done. Its answer to the
        // preview is part of what is sent, so the import waits for it.
        const throughThePage = async (payload) => {
            await admin.goto(`${ADMIN}?option=com_breezingformsng&view=packages&layout=import`);
            await admin.setInputFiles('#bf-package-file', {
                name: 'integrity.json',
                mimeType: 'application/json',
                buffer: Buffer.from(JSON.stringify(payload)),
            });
            await expect(admin.locator('joomla-toolbar-button[task="packages.import"] button')).toBeEnabled({ timeout: 20000 });
            await Promise.all([
                admin.waitForNavigation(),
                admin.locator('#bf-package-file').evaluate((input) => input.form.submit()),
            ]);

            return (await admin.locator('joomla-alert').first().innerText()).replace(/\s+/g, ' ');
        };

        // As a script sends it, without the page: the server alone decides.
        const directly = async (payload, filename = 'integrity.json') => {
            await admin.goto(`${ADMIN}?option=com_breezingformsng&view=packages&layout=import`);

            return admin.evaluate(async ({ contents, filename }) => {
                const form = document.getElementById('bf-package-import');
                const data = new FormData(form);
                data.set('package_file', new File([contents], filename));
                const html = await (await fetch(form.action, { method: 'POST', body: data, credentials: 'same-origin' })).text();

                return html.match(/"joomla\.messages":(\[.*?\]),"system\.paths"/s)?.[1] ?? '';
            }, { contents: typeof payload === 'string' ? payload : JSON.stringify(payload), filename });
        };

        const findKind = (node, kind) => node.properties?.type === kind ? node
            : (node.children ?? []).map((child) => findKind(child, kind)).find(Boolean);
        const malformedTrees = [
            ['plain text instead of a tree', () => 'this is not a tree'],
            ['empty template', () => ''],
            ['JSON number instead of a tree', () => 42],
            ['JSON boolean instead of a tree', () => true],
            ['JSON null instead of a tree', () => null],
            ['list properties', (tree) => { tree.properties = ['x']; }],
            ['structured description', (tree) => { tree.properties.description = ['invalid']; }],
            ['missing element properties', (tree) => { delete findKind(tree, 'element').properties; }],
            ['section children as text', (tree) => { findKind(tree, 'section').children = 'x'; }],
            ['page children as an object', (tree) => { findKind(tree, 'page').children = { a: 'x' }; }],
            ['non-node child', (tree) => { findKind(tree, 'section').children = ['x']; }],
            ['null children', (tree) => { findKind(tree, 'section').children = null; }],
            ['missing node id', (tree) => { delete findKind(tree, 'element').attributes.id; }],
        ];

        test('JSON import refuses malformed nodes before creating or replacing any form', async () => {
            test.setTimeout(180000);
            const stored = dbJson('form', String(textForm));
            const elements = dbJson('form-elements', String(textForm));
            const before = dbJson('forms-count').all;
            for (const [problem, mutate] of malformedTrees) {
                const tree = JSON.parse(Buffer.from(stored.template_code, 'base64').toString());
                const mutated = mutate(tree);
                const template = mutated === undefined ? tree : mutated;
                const payload = packageOf('shape', (name) => ({ forms: [
                    form(1, name),
                    { ...form(2, stored.name), data: { ...form(2, stored.name).data,
                        title: 'Must not replace the saved form', template_code: template,
                        template_areas: stored.template_areas, template_code_processed: stored.template_code_processed,
                    }, elements: elements.map(({ id, ...element }) => ({ source_id: Number(id), ...element })) },
                ] }));
                const messages = await directly(payload);
                expect(messages, problem).toContain("The file 'integrity.json' is not a valid BFNG package.");
                expect(dbJson('forms-count').all, problem).toBe(before);
                expect(dbJson('form', String(textForm)), problem).toEqual(stored);
                expect(dbJson('form-elements', String(textForm)), problem).toEqual(elements);
                expect(written(payload), problem).toEqual({ forms: 0, rules: 0 });
            }
            expect((await openForm(admin.request, textForm)).html).toContain('ff_nm_firstname');
        });

        test('legacy XML imports a valid editor form and refuses malformed nodes before creating anything', async () => {
            test.setTimeout(120000);
            const stored = dbJson('form', String(textForm));
            const elements = dbJson('form-elements', String(textForm));
            const xmlText = (value) => String(value ?? '').replaceAll('\\', '\\\\')
                .replaceAll('&', '&amp;').replaceAll('<', '&lt;').replaceAll('>', '&gt;');
            const xml = (name, mutate) => {
                const tree = JSON.parse(Buffer.from(stored.template_code, 'base64').toString());
                tree.properties.name = name;
                tree.properties.title = name;
                const mutated = mutate(tree);
                const result = mutated === undefined ? tree : mutated;
                const code = typeof result === 'string' ? result : JSON.stringify(result);
                const template = Buffer.from(Buffer.from(code).toString('base64')).toString('base64');
                const processed = Buffer.from(stored.template_code_processed).toString('base64');
                const rows = elements.map((element) => `<element id="${element.id}">${Object.entries(element)
                    .filter(([key]) => !['id', 'form'].includes(key))
                    .map(([key, value]) => `<${key}>${xmlText(value)}</${key}>`).join('')}</element>`).join('');
                return `<?xml version="1.0"?><FacileFormsPackage id="${name}" type="autoincrement" version="1.7.5">
                    <name>${name}</name><form id="1"><name>${name}</name><title>${name}</title><package>${name}</package>
                    <published>1</published><emailntf>0</emailntf><pages>1</pages>
                    <template_code>${template}</template_code><template_code_processed>${processed}</template_code_processed>
                    <template_areas>${xmlText(stored.template_areas)}</template_areas>${rows}</form></FacileFormsPackage>`;
            };
            const validName = `e2e_xml_${Date.now()}`;
            expect(await directly(xml(validName, () => {}), 'legacy.xml')).toContain('imported');
            const imported = dbJson('package-form', validName);
            expect(Number(imported.id)).toBeGreaterThan(0);
            expect(dbJson('form-elements', String(imported.id))).toHaveLength(elements.length);
            const validTree = JSON.parse(Buffer.from(dbJson('form', String(imported.id)).template_code, 'base64').toString());
            expect(validTree.properties.name).toBe(validName);
            expect((await openForm(admin.request, imported.id)).html).toContain('ff_nm_firstname');
            const before = dbJson('forms-count').all;
            for (const [index, [problem, mutate]] of malformedTrees.entries()) {
                const name = `e2e_xml_bad_${index}_${String(Date.now()).slice(-7)}`;
                const messages = await directly(xml(name, mutate), 'legacy.xml');
                expect(messages, problem).toContain("The file 'legacy.xml' is not a valid BFNG package.");
                expect(dbJson('forms-count').all).toBe(before);
                expect(dbJson('package-form', name)).toBeNull();
                expect(dbJson('form', String(textForm)), problem).toEqual(stored);
                expect(dbJson('form-elements', String(textForm)), problem).toEqual(elements);
            }
        });

        const inconsistent = {
            'an editor tree with list-shaped properties': (name) => ({ forms: [{ ...form(1, name), data: {
                ...form(1, name).data,
                template_code: { attributes: { id: 'root' }, properties: ['x'], children: [] },
            } }] }),
            'an editor tree with a structured text value': (name) => ({ forms: [{ ...form(1, name), data: {
                ...form(1, name).data,
                template_code: { attributes: { id: 'root' }, properties: { type: 'root', title: ['unexpected'] }, children: [] },
            } }] }),
            'two forms sharing a source id': (name) => ({ forms: [form(1, `${name}_a`), form(1, `${name}_b`)] }),
            'two entries of Integrator rules for one form': (name) => ({
                forms: [form(1, name)],
                integrator: [{ form_source_id: 1, rules: [] }, { form_source_id: 1, rules: [] }],
            }),
            'a rule that is no rule': (name) => ({ forms: [form(1, name)], integrator: [{ form_source_id: 1, rules: ['not a rule'] }] }),
        };

        test('a consistent package is imported, by the page and by a script', async () => {
            for (const send of [throughThePage, directly]) {
                const payload = packageOf('ok', (name) => ({ forms: [form(1, name)] }));

                await send(payload);

                expect(written(payload)).toEqual({ forms: 1, rules: 0 });
            }
        });

        for (const [problem, parts] of Object.entries(inconsistent)) {
            test(`${problem}: rejected by the page, and nothing is left behind`, async () => {
                const payload = packageOf('bad', parts);
                const before = dbJson('forms-count').all;

                const message = await throughThePage(payload);

                expect(message).toContain("The file 'integrity.json' is not a valid BFNG package.");
                expect(written(payload)).toEqual({ forms: 0, rules: 0 });
                expect(dbJson('forms-count').all).toBe(before);
            });
        }

        for (const [problem, parts] of Object.entries({
            ...inconsistent,
            'Integrator rules of a form the file does not hold': (name) => ({
                forms: [form(1, name)],
                integrator: [{ form_source_id: 99, rules: [] }],
            }),
        })) {
            test(`${problem}: rejected by the server alone, and nothing is left behind`, async () => {
                const payload = packageOf('bad', parts);
                const before = dbJson('forms-count').all;

                const messages = await directly(payload);

                expect(messages).toContain("The file 'integrity.json' is not a valid BFNG package.");
                expect(written(payload)).toEqual({ forms: 0, rules: 0 });
                expect(dbJson('forms-count').all).toBe(before);
            });
        }

        // The page lets the user import part of a file: Integrator rules of a form that is
        // not chosen are skipped. Rules of a form the file does not hold look the same, so
        // through the page the form is imported and the rules, which cannot be used, are not.
        test('through the page, Integrator rules of a form the file does not hold are skipped, not written', async () => {
            const payload = packageOf('orp', (name) => ({ forms: [form(1, name)], integrator: [{ form_source_id: 99, rules: [] }] }));

            const message = await throughThePage(payload);

            expect(message).toContain('has been imported');
            expect(written(payload)).toEqual({ forms: 1, rules: 0 });
        });
    });
    test.describe('the code of a form, for a user who may edit forms but not code', () => {
        let page;
        let csrf;
        const CODE_WARNING = 'The changes to the form’s code';
        const CODE = ['script1code', 'script2code', 'piece1code', 'piece2code', 'piece3code', 'piece4code'];
        const STORED = Object.fromEntries(CODE.map((column) => [column, `// stored ${column}`]));
        const rules = (code) => JSON.stringify({
            'core.manage': { [MANAGER_GROUP]: 1 },
            'core.edit': { [MANAGER_GROUP]: 1 },
            'breezingformsng.code': { [MANAGER_GROUP]: code },
        });
        const codeOf = () => {
            const form = dbJson('form', String(textForm));

            return Object.fromEntries(CODE.map((column) => [column, form[column]]));
        };
        // The save of the options page, as the browser sends it.
        const saveOptions = (fields) => page.evaluate(async ([url, data]) => {
            const body = new FormData();
            Object.entries(data).forEach(([key, value]) => body.append(key, value));
            const response = await fetch(url, { method: 'POST', body, credentials: 'same-origin' });

            return { status: response.status, text: (await response.text()).slice(0, 300) };
        }, [`/${ADMIN}?option=com_breezingformsng&task=forms.saveOptions`, {
            id: String(textForm), name: 'e2e_sec_text', title: dbJson('form', String(textForm)).title, [csrf]: '1', ...fields,
        }]);

        test.beforeAll(async ({ browser }) => {
            db('create-user', MANAGER, PASSWORD, String(MANAGER_GROUP));
            page = await browser.newPage();
            await page.route('**/plg_system_guidedtours/**', (route) => route.abort());
            await login(page, MANAGER, PASSWORD);
            csrf = await page.evaluate(() => Joomla.getOptions('csrf.token'));
        });

        test.beforeEach(() => {
            for (const [column, code] of Object.entries(STORED)) {
                db('set', String(textForm), column, code);
            }
            db('set', String(textForm), 'checked_out', '0');
        });

        test.afterAll(async () => {
            for (const column of CODE) {
                db('set', String(textForm), column, '');
            }
            db('component-rules', originalRules);
            await page.close();
        });

        test('a changed piece or script is not stored, and the page says so', async () => {
            db('component-rules', rules(0));

            const answer = await saveOptions({
                piece1code: '<?php echo "evil";', script1code: 'alert("evil")', title: 'e2e_code_title',
            });

            expect(answer.status).toBe(200);
            expect(JSON.parse(answer.text).success).toBe(true);
            expect(codeOf()).toEqual(STORED);
            // The rest of the options is saved, and the next page tells what was left out.
            expect(dbJson('form', String(textForm)).title).toBe('e2e_code_title');
            await page.goto(`${ADMIN}?option=com_breezingformsng&view=forms`);
            await expect(page.locator('joomla-alert[type="warning"]', { hasText: CODE_WARNING })).toHaveCount(1);
            db('set', String(textForm), 'title', 'e2e_sec_text');
        });

        test('the same code posted again is no change: no warning, nothing lost', async () => {
            db('component-rules', rules(0));

            // The options page posts the six code fields, as stored.
            const answer = await saveOptions(STORED);

            expect(answer.status).toBe(200);
            expect(codeOf()).toEqual(STORED);
            await page.goto(`${ADMIN}?option=com_breezingformsng&view=forms`);
            await expect(page.locator('joomla-alert', { hasText: CODE_WARNING })).toHaveCount(0);
        });

        // FormsController::postedOptions() gives every code field the value null when it is not posted:
        // FormCodeGuard::apply() must read that as no change, not as a change to "".
        test('a save that does not post the code at all leaves it alone without a warning', async () => {
            db('component-rules', rules(0));

            const answer = await saveOptions({});

            expect(answer.status).toBe(200);
            expect(codeOf()).toEqual(STORED);
            await page.goto(`${ADMIN}?option=com_breezingformsng&view=forms`);
            await expect(page.locator('joomla-alert', { hasText: CODE_WARNING })).toHaveCount(0);
        });

        test('with the permission to edit code, the same request stores it', async () => {
            db('component-rules', rules(1));

            const answer = await saveOptions({ piece1code: '// changed piece', script1code: '// changed script' });

            expect(answer.status).toBe(200);
            expect(codeOf()).toEqual({ ...STORED, piece1code: '// changed piece', script1code: '// changed script' });
            await page.goto(`${ADMIN}?option=com_breezingformsng&view=forms`);
            await expect(page.locator('joomla-alert', { hasText: CODE_WARNING })).toHaveCount(0);
        });
    });

    test.describe('the upload field of a submission', () => {
        const UPLOADS = '/var/www/html/media/breezingforms/uploads';
        let api;
        let form;
        let createdUploads = false;
        // The name of a file is stripped of its hyphens when stored: the patterns look for the stem.
        const stored = (stem) => sh(`find /var/www /tmp -type f -name '*${stem}*' 2>/dev/null | sort`);
        const send = (file, mimeType = 'application/octet-stream') => api.post(form.action, {
            multipart: {
                ff_task: 'submit',
                ff_form: String(fileForm),
                [form.token]: '1',
                bfFlashUploadTicket: form.html.match(/name="bfFlashUploadTicket" value="([0-9a-f]{32})"/)?.[1] ?? '',
                'ff_nm_attachment[]': { name: file, mimeType, buffer: Buffer.from('e2e payload') },
            },
        });

        test.beforeAll(async ({ baseURL }) => {
            api = await request.newContext({ baseURL });
            // A new installation has no upload folder yet: the administrator creates the one of {ff_uploads}.
            createdUploads = sh(`test -d ${UPLOADS} && echo present || (mkdir -p ${UPLOADS} && chown www-data:www-data ${UPLOADS} && echo created)`) === 'created';
            db('set-element', String(fileForm), 'attachment', 'data2', '');
        });

        test.afterAll(async () => {
            sh(`rm -f ${UPLOADS}/e2eshell* ${UPLOADS}/*e2eplain* ${UPLOADS}/*e2eshell*`);
            if (createdUploads) {
                sh(`rm -rf ${UPLOADS}`);
            }
            await api.dispose();
        });

        test.beforeEach(async () => {
            form = await openForm(api, fileForm);
        });

        test('an ordinary file is accepted when the field allows any type, and is stored', async () => {
            const before = records(fileForm);

            const response = await send('e2e-plain.txt', 'text/plain');

            expect(response.status()).toBe(200);
            expect(await response.text()).not.toContain('has an invalid extension');
            expect(records(fileForm)).toBe(before + 1);
            expect(stored('e2eplain')).toContain(`${UPLOADS}/`);
        });

        test('a script, alone or hidden behind a second extension, is refused and nothing is stored', async () => {
            for (const name of ['e2e-shell.php', 'e2e-shell.php.jpg', 'e2e-shell.phtml', 'e2e-shell.PHP', 'e2e-shell.php5.txt']) {
                form = await openForm(api, fileForm);
                const before = records(fileForm);

                const response = await send(name);

                expect(response.status(), name).toBe(200);
                expect(await response.text(), name).toContain('has an invalid extension');
                expect(stored('e2eshell'), name).toBe('');
                expect(sh(`find ${UPLOADS} -type f | sort`), name).not.toMatch(/shell/);
                expect(records(fileForm), name).toBe(before);
            }
        });

        test('a script is also refused when the field lists the extensions it allows', async () => {
            db('set-element', String(fileForm), 'attachment', 'data2', 'jpg, png');
            try {
                for (const name of ['e2e-shell.php', 'e2e-shell.php.jpg']) {
                    form = await openForm(api, fileForm);
                    const before = records(fileForm);

                    const response = await send(name, 'image/jpeg');

                    expect(await response.text(), name).toContain('has an invalid extension');
                    expect(stored('e2eshell'), name).toBe('');
                    expect(records(fileForm), name).toBe(before);
                }
                form = await openForm(api, fileForm);
                const accepted = await send('e2e-plain.jpg', 'image/jpeg');
                expect(await accepted.text()).not.toContain('has an invalid extension');
            } finally {
                db('set-element', String(fileForm), 'attachment', 'data2', '');
                sh(`rm -f ${UPLOADS}/*e2eplain*`);
            }
        });
    });

    test.describe('the links of a double opt-in', () => {
        let api;
        // The mail carries the base64 of a 20 character token, as SubmissionEngine builds it.
        const TOKEN_OF_THE_MAIL = Buffer.from('aB3dE5fG7hJ9kL1mN3pQ').toString('base64');
        const OTHER_TOKEN = 'Zz9yX8wV7uT6sR5qP4oN';
        const link = (kind, id, token) => `index.php?option=com_breezingformsng&${kind}=true&id=${id}&token=${token}`;
        const THANKS = {
            opt_in: 'Thank you for verifying your submission',
            opt_out: 'Thank you for opting out',
        };
        const NOT_FOUND = 'Resource not found';
        const BUTTON = {
            opt_in: 'Verify my submission',
            opt_out: 'Withdraw my verification',
        };

        // The form token Joomla puts in the confirmation form: a hidden field named by 32 hexadecimal characters.
        const formToken = (html) => /<input[^>]*type="hidden"[^>]*name="([0-9a-f]{32})"[^>]*value="1"/.exec(html)?.[1] ?? null;

        // The button of the confirmation page: the POST a browser sends, with the fields of the form it was given.
        const press = async (kind, id, token, html, withFormToken = true) => {
            const fields = { [kind]: 'true', id: String(id), token };
            const csrf = formToken(html);
            if (withFormToken && csrf) {
                fields[csrf] = '1';
            }
            return (await api.post('index.php?option=com_breezingformsng', { form: fields })).text();
        };

        test.beforeAll(async ({ baseURL }) => {
            api = await request.newContext({ baseURL });
        });

        test.afterAll(async () => {
            await api.dispose();
        });

        test('an empty or a malformed token shows no form and confirms nothing, for a record without a token as for one with a token', async () => {
            const withoutToken = Number(db('opt-record', String(textForm), ''));
            const withToken = Number(db('opt-record', String(textForm), TOKEN_OF_THE_MAIL));
            const pristine = dbJson('opt-state', String(withoutToken));
            const pristineWithToken = dbJson('opt-state', String(withToken));
            expect(pristine).toEqual({ opted: '0', opt_ip: '', opt_date: null, opt_token: '' });

            for (const kind of ['opt_in', 'opt_out']) {
                for (const token of ['', 'wrongwrong', '0', "' OR ''='"]) {
                    for (const id of [withoutToken, withToken]) {
                        const text = await (await api.get(link(kind, id, encodeURIComponent(token)))).text();

                        expect(text, `${kind} ${id} [${token}]`).not.toContain(THANKS[kind]);
                        expect(text, `${kind} ${id} [${token}]`).not.toContain(BUTTON[kind]);
                        expect(text, `${kind} ${id} [${token}]`).toContain(NOT_FOUND);
                    }
                }
            }
            // A link without any token parameter at all.
            for (const kind of ['opt_in', 'opt_out']) {
                const text = await (await api.get(`index.php?option=com_breezingformsng&${kind}=true&id=${withoutToken}`)).text();
                expect(text).not.toContain(THANKS[kind]);
                expect(text).not.toContain(BUTTON[kind]);
            }

            expect(dbJson('opt-state', String(withoutToken))).toEqual(pristine);
            expect(dbJson('opt-state', String(withToken))).toEqual(pristineWithToken);
        });

        test('opening the link only shows the confirmation page: nothing changes until its button is pressed', async () => {
            const id = Number(db('opt-record', String(textForm), TOKEN_OF_THE_MAIL));
            const pristine = dbJson('opt-state', String(id));
            const unknownId = id + 100000;

            for (const kind of ['opt_in', 'opt_out']) {
                const page = await (await api.get(link(kind, id, TOKEN_OF_THE_MAIL))).text();

                expect(page, kind).toContain(BUTTON[kind]);
                expect(page, kind).toContain('method="post"');
                expect(page, kind).not.toContain(THANKS[kind]);
                expect(formToken(page), kind).not.toBeNull();
                expect(dbJson('opt-state', String(id)), kind).toEqual(pristine);

                // The page does not tell whether the record exists: a well-formed link to nothing shows the same form.
                const unknown = await (await api.get(link(kind, unknownId, OTHER_TOKEN))).text();
                expect(unknown, kind).toContain(BUTTON[kind]);
                expect(unknown, kind).not.toContain(NOT_FOUND);
            }
        });

        test('pressing the button without the form token of the page changes nothing', async () => {
            const id = Number(db('opt-record', String(textForm), TOKEN_OF_THE_MAIL));
            const pristine = dbJson('opt-state', String(id));
            const page = await (await api.get(link('opt_in', id, TOKEN_OF_THE_MAIL))).text();

            const answer = await press('opt_in', id, TOKEN_OF_THE_MAIL, page, false);

            expect(answer).not.toContain(THANKS.opt_in);
            expect(dbJson('opt-state', String(id))).toEqual(pristine);
        });

        // The token is compared in SQL with BINARY: the case insensitive collation of the column must not let the
        // token of the mail, lower cased, confirm the record. The tokens hold upper and lower case letters.
        test('a token that differs from the one of the mail by its letter case confirms nothing', async () => {
            const id = Number(db('opt-record', String(textForm), TOKEN_OF_THE_MAIL));
            const wrong = TOKEN_OF_THE_MAIL.toLowerCase();
            const page = await (await api.get(link('opt_in', id, wrong))).text();

            const answer = await press('opt_in', id, wrong, page);

            expect(answer).not.toContain(THANKS.opt_in);
            expect(answer).toContain(NOT_FOUND);
            expect(dbJson('opt-state', String(id)).opted).toBe('0');
        });

        test('the button of the mail link confirms the record, and the one of the opt-out link withdraws it', async () => {
            const id = Number(db('opt-record', String(textForm), TOKEN_OF_THE_MAIL));
            const other = Number(db('opt-record', String(textForm), OTHER_TOKEN));

            const inPage = await (await api.get(link('opt_in', id, TOKEN_OF_THE_MAIL))).text();
            expect(dbJson('opt-state', String(id)).opted).toBe('0');
            const confirmed = await press('opt_in', id, TOKEN_OF_THE_MAIL, inPage);

            expect(confirmed).toContain(THANKS.opt_in);
            const state = dbJson('opt-state', String(id));
            expect(state.opted).toBe('1');
            expect(state.opt_ip).not.toBe('');
            expect(state.opt_date).not.toBeNull();

            // Another record's token does not withdraw this one.
            const wrongPage = await (await api.get(link('opt_out', id, OTHER_TOKEN))).text();
            expect(await press('opt_out', id, OTHER_TOKEN, wrongPage)).not.toContain(THANKS.opt_out);
            expect(dbJson('opt-state', String(id)).opted).toBe('1');
            expect(dbJson('opt-state', String(other)).opted).toBe('0');

            // Opening the opt-out link changes nothing either.
            const outPage = await (await api.get(link('opt_out', id, TOKEN_OF_THE_MAIL))).text();
            expect(dbJson('opt-state', String(id)).opted).toBe('1');

            const withdrawn = await press('opt_out', id, TOKEN_OF_THE_MAIL, outPage);

            expect(withdrawn).toContain(THANKS.opt_out);
            expect(dbJson('opt-state', String(id)).opted).toBe('0');
        });
    });

    test.describe('a package imported by a user who may configure the component but not edit code', () => {
        let page;
        const rules = (code) => JSON.stringify({
            'core.manage': { [MANAGER_GROUP]: 1 },
            'core.edit': { [MANAGER_GROUP]: 1 },
            'core.create': { [MANAGER_GROUP]: 1 },
            'breezingformsng.configuration': { [MANAGER_GROUP]: 1 },
            'breezingformsng.code': { [MANAGER_GROUP]: code },
        });
        const library = (sourceId, name) => ({
            source_id: sourceId,
            data: { published: 1, name, title: name, description: '', type: 'Untyped', code: '// e2e code' },
        });
        const packageWithCode = (kind) => {
            const name = `e2e-${kind}-${String(Date.now()).slice(-7)}`;

            return {
                format: 'breezingformsng-package',
                version: 3,
                package: name,
                scripts: [library(1, `${name}_script`)],
                pieces: [library(1, `${name}_piece`)],
                forms: [{
                    source_id: 1,
                    data: {
                        name, title: name, published: 1, pages: 1,
                        script1cond: 1, script1id: 1, script1code: 'alert("evil")',
                        piece1cond: 1, piece1id: 1, piece1code: '<?php echo "evil";',
                        piece3code: '// piece three', script2code: '// script two',
                    },
                    elements: [],
                }],
            };
        };
        // As a script sends it, without the page: the server alone decides.
        const importAs = async (payload) => {
            await page.goto(`${ADMIN}?option=com_breezingformsng&view=packages&layout=import`);

            return page.evaluate(async (json) => {
                const form = document.getElementById('bf-package-import');
                const data = new FormData(form);
                data.set('package_file', new File([json], 'code.json', { type: 'application/json' }));
                const html = await (await fetch(form.action, { method: 'POST', body: data, credentials: 'same-origin' })).text();

                return html.match(/"joomla\.messages":(\[.*?\]),"system\.paths"/s)?.[1] ?? '';
            }, JSON.stringify(payload));
        };

        test.beforeAll(async ({ browser }) => {
            db('create-user', MANAGER, PASSWORD, String(MANAGER_GROUP));
            page = await browser.newPage();
            await page.route('**/plg_system_guidedtours/**', (route) => route.abort());
            await login(page, MANAGER, PASSWORD);
        });

        test.afterAll(async () => {
            db('component-rules', originalRules);
            await page.close();
        });

        test('the scripts, the pieces and the code of the forms of the package are left out', async () => {
            db('component-rules', rules(0));
            const payload = packageWithCode('nocode');

            const messages = await importAs(payload);

            expect(messages).toContain('has been imported');
            const written = dbJson('package-code', payload.package);
            expect(written.scripts).toBe(0);
            expect(written.pieces).toBe(0);
            // The form itself is imported, without any of its code.
            expect(written.forms).toHaveLength(1);
            // The columns of a new form hold NULL or an empty string: no code either way.
            expect(Object.fromEntries(Object.entries(written.forms[0]).map(([column, value]) => [column, value ?? ''])))
                .toEqual({
                    name: payload.package, script1code: '', script2code: '', piece1code: '', piece2code: '', piece3code: '', piece4code: '',
                });
        });

        test('the same package, imported with the permission to edit code, brings its code', async () => {
            db('component-rules', rules(1));
            const payload = packageWithCode('code');

            const messages = await importAs(payload);

            expect(messages).toContain('has been imported');
            const written = dbJson('package-code', payload.package);
            expect(written.scripts).toBe(1);
            expect(written.pieces).toBe(1);
            expect(written.forms[0]).toEqual(expect.objectContaining({
                script1code: 'alert("evil")', piece1code: '<?php echo "evil";', piece3code: '// piece three', script2code: '// script two',
            }));
        });
    });
});
