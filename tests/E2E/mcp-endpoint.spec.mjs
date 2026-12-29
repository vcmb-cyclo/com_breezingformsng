import { test, expect, request } from '@playwright/test';
import { execFileSync } from 'node:child_process';
import { readFileSync } from 'node:fs';
import { loginAsAdmin } from './login.mjs';

const CONTAINER = process.env.BFNG_E2E_CONTAINER;
const ADMIN = 'administrator/index.php';
const MCP = 'api/index.php/v1/breezingformsng/mcp';

function db(...args) {
    return execFileSync('docker', ['exec', '-i', CONTAINER, 'php', '--', ...args], {
        input: readFileSync(new URL('./db.php', import.meta.url)),
    }).toString();
}

const plugin = (...state) => JSON.parse(db('plugin', 'webservices', 'breezingformsng', ...state));
const formRow = (id) => JSON.parse(db('form', String(id)));

test.describe.configure({ mode: 'serial' });

test.describe('MCP endpoint', () => {
    let api;
    let token;
    let page;

    let orderFormId;
    const records = (id) => Number(db('records-count', String(id)));
    // The QuickMode settings of each field, by name.
    const settings = async (id) => Object.fromEntries((await callTool(50, 'bfng_get_form', { id }))
        .structuredContent.elements.map((element) => [element.name, element.quickmode_settings]));

    // The "Enable MCP" switch of the BreezingForms NG options.
    // The MCP status of the Configuration page of BreezingForms NG.
    const status = async () => {
        await page.goto(`${ADMIN}?option=com_breezingformsng&task=dashboard.display&view=dashboard&layout=mcp`);
        const card = page.locator('#bf-mcp-status');
        await expect(card.locator('img.bf-mcp-logo:visible')).toHaveCount(1);
        return card.locator('[data-mcp-state]').getAttribute('data-mcp-state');
    };

    const setMcp = async (enabled) => {
        await page.goto(`${ADMIN}?option=com_config&view=component&component=com_breezingformsng`);
        await page.getByRole('tab', { name: 'AI assistants (MCP)' }).click();
        await page.locator(`#jform_mcp_enabled${enabled ? 1 : 0}`).check({ force: true });
        await Promise.all([page.waitForNavigation(), page.locator('joomla-toolbar-button[task="component.apply"] button').click()]);
        await expect(page.locator('joomla-alert[type="success"], .alert-success')).toBeVisible();
    };

    // As an MCP client sends a message: JSON-RPC over POST.
    const send = (message, headers = {}) => api.post(MCP, {
        data: { jsonrpc: '2.0', ...message },
        headers: {
            Accept: 'application/json, text/event-stream',
            Authorization: `Bearer ${token}`,
            ...headers,
        },
    });

    const callTool = async (id, name, args) => {
        const response = await send({ id, method: 'tools/call', params: { name, arguments: args } });
        expect(response.status()).toBe(200);

        return (await response.json()).result;
    };

    test.beforeAll(async ({ baseURL, browser }) => {
        api = await request.newContext({ baseURL });
        token = db('api-token', process.env.BFNG_E2E_USER);
        page = await browser.newPage();
        await page.route('**/plg_system_guidedtours/**', (route) => route.abort());
        await page.goto(ADMIN);
        await loginAsAdmin(page);
    });

    test.afterAll(async () => {
        await api.dispose();
        await page.close();
    });

    test('MCP is off after installation: the endpoint does not exist', async () => {
        expect(plugin()).toEqual({ enabled: '1' });
        expect(await status()).toBe('disabled');
        // Joomla finds no route; it answers 406 to a client that accepts no JSON:API.
        expect([404, 406]).toContain((await send({ id: 1, method: 'ping' })).status());
    });

    test('enabled in the options, the endpoint asks for a valid API token', async () => {
        await setMcp(true);
        expect(await status()).toBe('enabled');

        const anonymous = await api.post(MCP, {
            data: { jsonrpc: '2.0', id: 1, method: 'ping' },
            headers: { Accept: 'application/json, text/event-stream' },
        });
        expect(anonymous.status()).toBe(401);
        expect(anonymous.headers()['www-authenticate']).toBe('Bearer');

        const forged = await send({ id: 1, method: 'ping' }, { Authorization: 'Bearer c2hhMjU2OjE6eHg=' });
        expect(forged.status()).toBe(401);
    });

    test('a client initializes, lists the tools and reads the forms', async () => {
        const initialize = await send({
            id: 1,
            method: 'initialize',
            params: { protocolVersion: '2025-06-18', capabilities: {}, clientInfo: { name: 'e2e', version: '1' } },
        });
        expect(initialize.status()).toBe(200);
        expect((await initialize.json()).result.protocolVersion).toBe('2025-06-18');

        expect((await send({ method: 'notifications/initialized' })).status()).toBe(202);

        const tools = (await (await send({ id: 2, method: 'tools/list' })).json()).result.tools;
        expect(tools.map((tool) => tool.name)).toEqual([
            'bfng_list_forms', 'bfng_get_form', 'bfng_check_form',
            'bfng_create_form', 'bfng_update_form', 'bfng_manage_form_fields',
            'bfng_trash_form', 'bfng_restore_form', 'bfng_audit_database',
        ]);
        // Reading tools are read only; every form-management tool says that it writes.
        const readOnly = ['bfng_list_forms', 'bfng_get_form', 'bfng_check_form', 'bfng_audit_database'];
        for (const tool of tools) {
            expect(tool.annotations.readOnlyHint, tool.name).toBe(readOnly.includes(tool.name));
        }
        // Removing or rewriting fields is flagged as destructive for the client.
        const destructive = tools.filter((tool) => tool.annotations.destructiveHint).map((tool) => tool.name);
        expect(destructive).toEqual(['bfng_manage_form_fields', 'bfng_trash_form']);

        const formId = Number(db('sample-form', 'e2e_mcp'));
        const list = (await (await send({
            id: 3,
            method: 'tools/call',
            params: { name: 'bfng_list_forms', arguments: { search: 'e2e_mcp' } },
        })).json()).result;
        expect(list.isError).toBe(false);
        expect(list.structuredContent.forms).toEqual([expect.objectContaining({
            id: formId, name: 'e2e_mcp', element_count: 1, editor: 'classic',
        })]);

        const form = (await (await send({
            id: 4,
            method: 'tools/call',
            params: { name: 'bfng_get_form', arguments: { name: 'e2e_mcp' } },
        })).json()).result;
        expect(form.isError).toBe(false);
        expect(form.structuredContent.elements.map((element) => element.name)).toEqual(['email']);
        expect(form.structuredContent.settings.notification_address_set).toBe(true);
        // The integration key and the notification address stay on the site.
        expect(JSON.stringify(form)).not.toMatch(/secret-key|owner@example/);

        // The check of a consistent form: no issue, and a proposal for the e-mail field.
        const check = (await (await send({
            id: 5,
            method: 'tools/call',
            params: { name: 'bfng_check_form', arguments: { name: 'e2e_mcp' } },
        })).json()).result;
        expect(check.isError).toBe(false);
        expect(check.structuredContent.summary).toEqual({ elements: 1, errors: 0, warnings: 0, suggestions: 1 });
        expect(check.structuredContent.suggestions).toEqual([expect.objectContaining({
            element: 'email', validation: 'ff_validemail',
        })]);
        expect(JSON.stringify(check)).not.toMatch(/secret-key|owner@example/);

        const unknown = (await (await send({
            id: 6,
            method: 'tools/call',
            params: { name: 'bfng_check_form', arguments: { name: 'no_such_form' } },
        })).json()).result;
        expect(unknown.isError).toBe(true);

        // The audit of the About screen, read only: its counts, no argument.
        const audit = (await (await send({
            id: 7,
            method: 'tools/call',
            params: { name: 'bfng_audit_database', arguments: {} },
        })).json()).result;
        expect(audit.isError).toBe(false);
        expect(audit.structuredContent.summary.expected_tables).toBeGreaterThan(0);
        expect(audit.structuredContent.summary.missing_tables).toBe(0);
        // Each list is cut at 50 items; truncated names the cut ones, the counts stay complete.
        const { truncated, summary, ...lists } = audit.structuredContent;
        for (const [name, items] of Object.entries(lists)) {
            if (Array.isArray(items)) {
                expect(items.length, name).toBeLessThanOrEqual(50);
            }
        }
        // A cut list is named by its path: "duplicate_forms[].drop" is a list inside the items of another one.
        for (const name of truncated.filter((path) => !path.includes('['))) {
            expect(lists[name], name).toHaveLength(50);
        }
        expect(summary.column_collation_issues).toBeGreaterThanOrEqual(lists.column_collation_issues.length);
        expect(JSON.stringify(audit)).not.toMatch(/secret-key|owner@example/);
        // The report gives identifiers and codes, not the place of the site on the server.
        expect(JSON.stringify(audit)).not.toMatch(/\/var\/www|\/home\//);
    });

    test('a client creates, changes, publishes, restores and trashes a QuickMode form', async () => {
        const name = `e2e_mcp_write_${Date.now()}`;
        const created = await callTool(8, 'bfng_create_form', {
            name,
            title: 'MCP write journey',
            description: 'Created through MCP.',
            page_intro: 'Tell us about your request.',
            fields: [
                {
                    type: 'text', name: 'email', label: 'Email', placeholder: 'you@example.invalid',
                    hint: 'We only use this to reply.', required: true, required_message: 'Email is required.', max_length: 254,
                },
                {
                    type: 'select', name: 'topic', label: 'Topic',
                    options: [{ label: 'Support', value: 'support', selected: true }, { label: 'Sales', value: 'sales' }],
                },
                { type: 'text', name: 'phone', label: 'Phone', widget: 'phone' },
            ],
        });
        expect(created.isError).toBe(false);
        expect(created.structuredContent).toEqual(expect.objectContaining({
            name, title: 'MCP write journey', published: false, field_count: 3,
        }));
        const formId = created.structuredContent.id;
        expect(formId).toBeGreaterThan(0);

        // The real API boundary refuses structured text before the writer can
        // alter the editor tree, rendering metadata, elements or history.
        const beforeInvalid = formRow(formId);
        const beforeElements = JSON.parse(db('form-elements', String(formId)));
        for (const placeholder of [['x'], { unexpected: 'value' }]) {
            const response = await send({ id: 80, method: 'tools/call', params: {
                name: 'bfng_manage_form_fields', arguments: { id: formId, update: [{ name: 'email', placeholder }] },
            } });
            expect(response.status()).toBe(200);
            const refused = await response.json();
            expect(Boolean(refused.error || refused.result?.isError), JSON.stringify(refused)).toBe(true);
            const after = formRow(formId);
            for (const key of ['template_code', 'template_areas', 'version', 'history']) expect(after[key]).toBe(beforeInvalid[key]);
            expect(JSON.parse(db('form-elements', String(formId)))).toEqual(beforeElements);
        }

        const changedFields = await callTool(9, 'bfng_manage_form_fields', {
            id: formId,
            add_pages: 1,
            update_pages: [{ page: 2, intro: 'Describe your request in detail.' }],
            update: [{ name: 'email', label: 'Reply-to email', placeholder: 'reply@example.invalid', widget: 'email' }],
            add: [{
                type: 'textarea', name: 'message', label: 'Message', page: 2,
                default_value: 'Hello', width: '100%', height: '8rem', max_length: 500, required: true,
            }],
            visibility_rules: [{
                target: 'message', source: 'topic', operator: 'equals', value: 'support', visible: true,
            }],
        });
        expect(changedFields.isError).toBe(false);
        expect(changedFields.structuredContent).toEqual(expect.objectContaining({
            id: formId, added: ['message'], updated: ['email'], pages_added: 1, pages_updated: [2],
            visibility_rules_updated: true, visibility_rule_count: 1, field_count: 4,
        }));

        const updated = await callTool(10, 'bfng_update_form', {
            id: formId,
            title: 'Published MCP write journey',
            widthmode: 1,
            width: 90,
            email_notifications: true,
            notification_recipient: 'mcp@example.invalid',
            published: true,
        });
        expect(updated.isError).toBe(false);
        expect(updated.structuredContent).toEqual(expect.objectContaining({
            id: formId, title: 'Published MCP write journey', published: true,
            settings: expect.objectContaining({ width: 90, widthmode: 1, email_notifications: true }),
        }));

        const saved = await callTool(11, 'bfng_get_form', { id: formId });
        expect(saved.isError).toBe(false);
        expect(saved.structuredContent).toEqual(expect.objectContaining({
            id: formId, editor: 'quickmode', published: true, pages: 2,
            settings: expect.objectContaining({ notification_address_set: true, width: 90, widthmode: 1 }),
            quickmode_pages: expect.arrayContaining([{ page: 2, intro_text: 'Describe your request in detail.', intro_is_rich: false, sections: [] }]),
            visibility_rules: [{
                target: 'message', source: 'topic', operator: 'equals', value: 'support', visible: true,
            }],
            visibility_rules_supported: true,
        }));
        expect(saved.structuredContent.elements).toEqual(expect.arrayContaining([
            expect.objectContaining({
                name: 'email', title: 'Reply-to email',
                quickmode_settings: expect.objectContaining({
                    placeholder: 'reply@example.invalid', required: true, widget: 'email',
                }),
            }),
            expect.objectContaining({
                name: 'message', title: 'Message', page: 2,
                quickmode_settings: expect.objectContaining({
                    initial_value: 'Hello', width: '100%', height: '8rem', maximum_length: 500, required: true,
                }),
            }),
            expect.objectContaining({
                name: 'phone', title: 'Phone',
                quickmode_settings: expect.objectContaining({ widget: 'phone' }),
            }),
        ]));
        expect(JSON.stringify(saved)).not.toContain('mcp@example.invalid');
        expect(formRow(formId).history).toBeGreaterThan(0);

        const trashed = await callTool(12, 'bfng_trash_form', { id: formId });
        expect(trashed.structuredContent).toEqual({ id: formId, state: 'trashed' });
        const restored = await callTool(13, 'bfng_restore_form', { id: formId });
        expect(restored.structuredContent).toEqual({ id: formId, state: 'unpublished' });

        const restoredForm = await callTool(14, 'bfng_get_form', { id: formId });
        expect(restoredForm.isError).toBe(false);
        expect(restoredForm.structuredContent.published).toBe(false);

        // The throwaway Joomla is left without a visible form created by this journey.
        const cleanedUp = await callTool(15, 'bfng_trash_form', { id: formId });
        expect(cleanedUp.structuredContent).toEqual({ id: formId, state: 'trashed' });
    });

    test('number fields and required answers are written, then enforced by the browser and the server', async ({ browser }) => {
        const created = await callTool(20, 'bfng_create_form', {
            name: `e2e_mcp_order_${Date.now()}`,
            title: 'MCP order journey',
            fields: [
                { type: 'number', name: 'qty', label: 'Quantity', min: '1', max: '10', step: '1', default_value: '2' },
                {
                    type: 'select', name: 'topic', label: 'Topic', required: true, required_message: 'Pick a topic.',
                    options: [{ label: 'Choose', value: '' }, { label: 'Sales', value: 'sales' }],
                },
                {
                    type: 'radio', name: 'reply', label: 'Reply', required: true, required_message: 'Pick a reply.',
                    options: [{ label: 'Mail', value: 'mail' }, { label: 'Phone', value: 'phone' }],
                },
                { type: 'text', name: 'phone', label: 'Phone', widget: 'phone' },
                { type: 'number', name: 'seats', label: 'Seats', required: true, required_message: 'Give the seats.' },
            ],
        });
        expect(created.isError, JSON.stringify(created)).toBe(false);
        orderFormId = created.structuredContent.id;

        for (const [change, message] of [
            [{ step: '0' }, 'greater than zero'],
            [{ min: '11' }, 'cannot exceed'],
            [{ max: '1' }, 'between the minimum'],
        ]) {
            const refused = await callTool(21, 'bfng_manage_form_fields', { id: orderFormId, update: [{ name: 'qty', ...change }] });
            expect(refused.isError).toBe(true);
            expect(JSON.stringify(refused)).toContain(message);
        }
        const changed = await callTool(22, 'bfng_manage_form_fields', {
            id: orderFormId,
            add_pages: 1,
            add: [{ type: 'number', name: 'age', label: 'Age', page: 2, min: '0', step: '0.5' }],
            update: [{ name: 'qty', max: '20', step: '2' }],
        });
        expect(changed.isError, JSON.stringify(changed)).toBe(false);
        const saved = await settings(orderFormId);
        expect(saved.qty).toEqual(expect.objectContaining({ minimum: '1', maximum: '20', step: '2', initial_value: '2' }));
        expect(saved.age).toEqual(expect.objectContaining({ minimum: '0', maximum: '', step: '0.5' }));
        expect(saved.topic.required).toBe(true);
        expect(saved.reply.required).toBe(true);
        expect(saved.seats.required).toBe(true);
        const published = await callTool(23, 'bfng_update_form', { id: orderFormId, title: 'MCP order journey', published: true });
        expect(published.isError, JSON.stringify(published)).toBe(false);

        // The server, without any script of the page.
        const url = `index.php?option=com_breezingformsng&ff_form=${orderFormId}`;
        const submit = async (values) => {
            const visitor = await request.newContext({ baseURL: process.env.BFNG_E2E_URL });
            const html = await (await visitor.get(url)).text();
            const action = html.match(new RegExp(`<form[^>]*name="ff_form${orderFormId}"[^>]*>`))[0].match(/action="([^"]+)"/)[1];
            const token = html.match(/name="([0-9a-f]{32})"\s+value="1"/)[1];
            const body = await (await visitor.post(action.replaceAll('&amp;', '&'), {
                form: { ff_task: 'submit', ff_form: String(orderFormId), [token]: '1', ...values },
            })).text();
            await visitor.dispose();

            return body;
        };
        // The warning of the server, not the same message held by the script of the form.
        const refusal = (message) => new RegExp(`class="alert alert-warning" role="alert">\\s*${message}`);
        expect(await submit({ 'ff_nm_topic[]': '', 'ff_nm_reply[]': 'mail' })).toMatch(refusal('Pick a topic.'));
        expect(await submit({ 'ff_nm_topic[]': 'sales' })).toMatch(refusal('Pick a reply.'));
        expect(await submit({ 'ff_nm_topic[]': 'sales', 'ff_nm_reply[]': 'mail', 'ff_nm_seats[]': '' }))
            .toMatch(refusal('Give the seats.'));
        expect(records(orderFormId)).toBe(0);
        // A refused submission leaves neither a record nor submitted values behind.
        expect(JSON.parse(db('form-values', String(orderFormId)))).toEqual([]);
        await submit({ 'ff_nm_qty[]': '4', 'ff_nm_topic[]': 'sales', 'ff_nm_reply[]': 'phone', 'ff_nm_seats[]': '0' });
        expect(records(orderFormId)).toBe(1);
        const storedRecord = JSON.parse(db('record', 'last', String(orderFormId)));
        expect(JSON.parse(db('subrecords', String(storedRecord.id)))).toEqual(expect.objectContaining({
            qty: '4', topic: 'sales', reply: 'phone', seats: '0',
        }));

        // The browser: nothing leaves the page while a required choice is empty.
        const visitorPage = await browser.newPage();
        const messages = [];
        visitorPage.on('dialog', async (dialog) => {
            messages.push(dialog.message());
            await dialog.dismiss();
        });
        let posted = 0;
        visitorPage.on('request', (sent) => {
            posted += sent.method() === 'POST' && (sent.postData() ?? '').includes('ff_task') ? 1 : 0;
        });
        await visitorPage.goto(url);
        // Both required choices and the required number are on the first of the two pages.
        await visitorPage.getByRole('button', { name: 'Next', exact: true }).click();
        const shown = async () => `${messages.join(' ')} ${await visitorPage.locator('body').innerText()}`;
        await expect.poll(shown).toContain('Pick a topic.');
        expect(await shown()).toContain('Pick a reply.');
        expect(await shown()).toContain('Give the seats.');
        expect(posted).toBe(0);
        expect(records(orderFormId)).toBe(1);
        await visitorPage.close();
    });

    test('fields and pages are reordered on a form with submissions, which keep their values', async () => {
        const read = async () => (await callTool(30, 'bfng_get_form', { id: orderFormId })).structuredContent;
        const record = JSON.parse(db('record', 'last', String(orderFormId)));
        const values = db('subrecords', String(record.id));
        // QuickMode adds hidden rows of its own for its submit controls.
        const own = (form) => form.elements.filter((element) => !element.name.startsWith('bfFakeName'));
        const before = await read();
        const beforeSettings = await settings(orderFormId);
        const rules = [{ target: 'reply', source: 'topic', operator: 'equals', value: 'sales', visible: true }];
        expect((await callTool(31, 'bfng_manage_form_fields', { id: orderFormId, visibility_rules: rules })).isError).toBe(false);

        const stale = await callTool(32, 'bfng_manage_form_fields', {
            id: orderFormId, expected_version: before.version, page_order: [2, 1],
        });
        expect(stale.isError).toBe(true);
        expect(JSON.stringify(stale)).toContain('now at version');

        const reorder = async (change) => callTool(33, 'bfng_manage_form_fields', {
            id: orderFormId, expected_version: (await read()).version, ...change,
        });
        for (const [change, message] of [
            [{ page_order: [2] }, 'exactly once'],
            [{ page_order: [2, 2] }, 'exactly once'],
            [{ field_order: [{ page: 1, fields: ['qty', 'topic'] }] }, 'exactly once'],
            [{ field_order: [{ page: 1, fields: ['reply', 'topic', 'qty', 'phone', 'seats'] }] }, 'visibility rule'],
        ]) {
            const refused = await reorder(change);
            expect(refused.isError).toBe(true);
            expect(JSON.stringify(refused)).toContain(message);
        }

        const fields = await reorder({ field_order: [{ page: 1, fields: ['phone', 'topic', 'reply', 'seats', 'qty'] }] });
        expect(fields.isError, JSON.stringify(fields)).toBe(false);
        const pages = await reorder({ page_order: [2, 1] });
        expect(pages.isError, JSON.stringify(pages)).toBe(false);

        const after = await read();
        expect(own(after).map((element) => [element.name, element.page])).toEqual([
            ['age', 1], ['phone', 2], ['topic', 2], ['reply', 2], ['seats', 2], ['qty', 2],
        ]);
        expect(own(after).map((element) => element.id).sort()).toEqual(own(before).map((element) => element.id).sort());
        expect(await settings(orderFormId)).toEqual(beforeSettings);
        expect(after.visibility_rules).toEqual(rules);
        expect(db('subrecords', String(record.id))).toBe(values);
        expect(records(orderFormId)).toBe(1);
    });

    test('an account without the edit permission cannot write', async () => {
        const group = '6';
        db('create-user', 'e2e_mcp_manager', 'E2e-Mcp-Manager-123!', group);
        db('api-access', group, '1');
        db('component-rules', JSON.stringify({ 'core.manage': { [group]: 1 }, 'core.edit': { [group]: 0 } }));
        try {
            const headers = { Authorization: `Bearer ${db('api-token', 'e2e_mcp_manager')}` };
            const version = (await callTool(40, 'bfng_get_form', { id: orderFormId })).structuredContent.version;
            const response = await send({
                id: 41,
                method: 'tools/call',
                params: { name: 'bfng_manage_form_fields', arguments: { id: orderFormId, expected_version: version, page_order: [2, 1] } },
            }, headers);
            expect(response.status()).toBe(200);
            const refused = await response.json();
            expect(refused.error ?? refused.result.isError).toBeTruthy();
            const listed = await (await send({ id: 42, method: 'tools/list' }, headers)).json();
            expect(listed.result.tools.map((tool) => tool.name)).not.toContain('bfng_manage_form_fields');
            expect((await callTool(43, 'bfng_get_form', { id: orderFormId })).structuredContent.version).toBe(version);
        } finally {
            db('component-rules', '{}');
            db('api-access', group, '0');
            await callTool(44, 'bfng_trash_form', { id: orderFormId });
        }
    });

    test('an account without the code permission never reads the PHP of a default value', async () => {
        const group = '6';
        const code = '<?php return "e2e-hidden"; ?>';
        const created = await callTool(60, 'bfng_create_form', {
            name: `e2e_mcp_hidden_${Date.now()}`, title: 'MCP hidden code',
            fields: [{ type: 'text', name: 'town', label: 'Town' }, { type: 'textarea', name: 'note', label: 'Note' }],
        });
        expect(created.isError).toBe(false);
        const formId = created.structuredContent.id;
        db('element-value', String(formId), 'town', code);
        db('element-value', String(formId), 'note', code);
        db('create-user', 'e2e_mcp_manager', 'E2e-Mcp-Manager-123!', group);
        db('api-access', group, '1');
        db('component-rules', JSON.stringify({ 'core.manage': { [group]: 1 }, 'breezingformsng.code': { [group]: 0 } }));
        try {
            const headers = { Authorization: `Bearer ${db('api-token', 'e2e_mcp_manager')}` };
            const read = async (id, args) => (await (await send({
                id, method: 'tools/call', params: { name: 'bfng_get_form', arguments: { id: formId, ...args } },
            }, headers)).json()).result;

            const plain = await read(61, {});
            expect(plain.isError).toBe(false);
            expect(JSON.stringify(plain)).not.toContain('e2e-hidden');
            const elements = plain.structuredContent.elements;
            for (const name of ['town', 'note']) {
                const index = elements.findIndex((element) => element.name === name);
                expect(elements[index].quickmode_settings.initial_value).toBeNull();
                expect(plain.structuredContent.hidden_code).toContain(`elements.${index}.quickmode_settings.initial_value`);
            }
            expect((await read(62, { include_code: true })).isError).toBe(true);

            // The Super User still reads it, by asking for the code.
            const full = await callTool(63, 'bfng_get_form', { id: formId, include_code: true });
            expect(JSON.stringify(full)).toContain('e2e-hidden');
        } finally {
            db('component-rules', '{}');
            db('api-access', group, '0');
            await callTool(64, 'bfng_trash_form', { id: formId });
        }
    });

    test('a partial update keeps what it leaves out, and an empty title is refused', async () => {
        const name = `e2e_mcp_partial_${Date.now()}`;
        const created = await callTool(16, 'bfng_create_form', { name, title: 'MCP partial update' });
        expect(created.isError).toBe(false);
        const formId = created.structuredContent.id;

        const published = await callTool(17, 'bfng_update_form', { id: formId, published: true });
        expect(published.isError).toBe(false);
        expect(published.structuredContent).toEqual(expect.objectContaining({
            name, title: 'MCP partial update', published: true,
        }));

        const resized = await callTool(18, 'bfng_update_form', { id: formId, widthmode: 1, width: 80 });
        expect(resized.isError).toBe(false);

        const notified = await callTool(19, 'bfng_update_form', {
            id: formId, email_notifications: true, notification_recipient: 'mcp@example.invalid',
        });
        expect(notified.isError).toBe(false);

        const described = await callTool(20, 'bfng_update_form', { id: formId, description: 'Changed alone.' });
        expect(described.isError).toBe(false);

        // A title of blanks passes the input schema: the writer refuses it.
        const blank = await callTool(21, 'bfng_update_form', { id: formId, title: '   ' });
        expect(blank.isError).toBe(true);
        expect(JSON.stringify(blank)).toContain('Form title must not be empty.');

        const saved = await callTool(22, 'bfng_get_form', { id: formId });
        expect(saved.structuredContent).toEqual(expect.objectContaining({
            name, title: 'MCP partial update', published: true,
            settings: expect.objectContaining({ notification_address_set: true, width: 80, widthmode: 1 }),
        }));

        const cleanedUp = await callTool(23, 'bfng_trash_form', { id: formId });
        expect(cleanedUp.structuredContent).toEqual({ id: formId, state: 'trashed' });
    });

    test('a value taken from the user is set by key, read back by key, and replaced by a text value', async () => {
        const created = await callTool(70, 'bfng_create_form', {
            name: `e2e_mcp_user_value_${Date.now()}`,
            title: 'MCP user value',
            fields: [
                { type: 'text', name: 'mail', label: 'E-mail', default_from_user: 'user.email' },
                { type: 'text', name: 'city', label: 'City' },
            ],
        });
        expect(created.isError).toBe(false);
        const formId = created.structuredContent.id;
        const read = async () => (await callTool(71, 'bfng_get_form', { id: formId })).structuredContent.elements;
        const settingsOf = (elements, name) => elements.find((element) => element.name === name).quickmode_settings;

        // The key comes back as a key: no code is shown to an account without the code permission.
        let elements = await read();
        expect(settingsOf(elements, 'mail')).toEqual(expect.objectContaining({ default_from_user: 'user.email', initial_value: '' }));
        expect(settingsOf(elements, 'city').default_from_user).toBeNull();

        // A change that does not mention the value keeps it; a text value replaces it, and a key replaces a text value.
        expect((await callTool(72, 'bfng_manage_form_fields', { id: formId, update: [{ name: 'mail', label: 'Your e-mail' }] })).isError).toBe(false);
        expect(settingsOf(await read(), 'mail').default_from_user).toBe('user.email');
        expect((await callTool(73, 'bfng_manage_form_fields', { id: formId, update: [{ name: 'mail', default_value: 'Plain' }] })).isError).toBe(false);
        expect(settingsOf(await read(), 'mail')).toEqual(expect.objectContaining({ default_from_user: null, initial_value: 'Plain' }));
        expect((await callTool(74, 'bfng_manage_form_fields', { id: formId, update: [{ name: 'city', default_from_user: 'date.datetime' }] })).isError).toBe(false);
        expect(settingsOf(await read(), 'city').default_from_user).toBe('date.datetime');

        // An unknown key, both settings together or free PHP are refused.
        for (const [index, update] of [
            { name: 'city', default_from_user: 'user.password' },
            { name: 'city', default_from_user: 'user.id', default_value: 'x' },
            { name: 'city', default_from_user: 'user.id"); system("id' },
        ].entries()) {
            const refused = await callTool(75 + index, 'bfng_manage_form_fields', { id: formId, update: [update] });
            expect(refused.isError).toBe(true);
        }

        const cleanedUp = await callTool(80, 'bfng_trash_form', { id: formId });
        expect(cleanedUp.structuredContent).toEqual({ id: formId, state: 'trashed' });
    });

    test('legacy protocol batches are accepted but newer protocol batches are rejected', async () => {
        const batch = [
            { jsonrpc: '2.0', id: 1, method: 'ping' },
            { jsonrpc: '2.0', method: 'notifications/initialized' },
            { jsonrpc: '2.0', id: 2, method: 'tools/list' },
        ];
        const headers = { Accept: 'application/json, text/event-stream', Authorization: `Bearer ${token}` };
        const legacy = await api.post(MCP, { data: batch, headers });
        expect(legacy.status()).toBe(200);
        expect((await legacy.json()).map((entry) => entry.id)).toEqual([1, 2]);
        const recent = await api.post(MCP, { data: batch, headers: { ...headers, 'MCP-Protocol-Version': '2025-11-25' } });
        expect((await recent.json()).error.code).toBe(-32600);
    });

    test('only the endpoint origin is accepted, and a stream is refused', async ({ baseURL }) => {
        const origin = new URL(baseURL);
        expect((await send({ id: 1, method: 'ping' }, { Origin: origin.origin })).status()).toBe(200);
        const otherScheme = new URL(origin.origin);
        otherScheme.protocol = origin.protocol === 'https:' ? 'http:' : 'https:';
        const otherPort = new URL(origin.origin);
        otherPort.port = origin.port === '65534' ? '65533' : '65534';
        for (const invalid of [otherScheme.origin, otherPort.origin, 'null']) {
            expect((await send({ id: 1, method: 'ping' }, { Origin: invalid })).status()).toBe(403);
        }
        expect((await send({ id: 1, method: 'ping' }, { Origin: 'https://attacker.example' })).status()).toBe(403);
        expect((await api.get(MCP, {
            headers: { Accept: 'text/event-stream', Authorization: `Bearer ${token}` },
        })).status()).toBe(405);
    });

    test('a visitor pages through and sends a form created through MCP', async ({ browser, baseURL }) => {
        const name = `e2e_mcp_visitor_${Date.now()}`;
        const title = 'MCP visitor journey';
        const created = await callTool(20, 'bfng_create_form', {
            name, title, fields: [{ type: 'text', name: 'email', label: 'Email', required: true }],
        });
        expect(created.isError).toBe(false);
        const formId = created.structuredContent.id;
        expect((await callTool(21, 'bfng_update_form', { id: formId, title, published: true })).isError).toBe(false);

        const context = await browser.newContext({ baseURL });
        const visitor = await context.newPage();
        const open = () => visitor.goto(`index.php?option=com_breezingformsng&ff_form=${formId}`);
        const records = () => Number(db('records-count', String(formId)));
        const send = visitor.getByRole('button', { name: 'Submit', exact: true });
        const next = visitor.getByRole('button', { name: 'Next', exact: true });
        const previous = visitor.getByRole('button', { name: 'Previous', exact: true });
        const email = visitor.getByRole('textbox', { name: 'Email' });

        // One page: a send button, no paging, and the required field still holds the form back.
        await open();
        await expect(send).toBeVisible();
        await expect(next).toHaveCount(0);
        await expect(previous).toHaveCount(0);
        await send.click();
        await expect(visitor.locator('.bfErrorMessage')).toBeVisible();
        expect(records()).toBe(0);
        await email.fill('visitor@example.invalid');
        await send.click();
        await expect.poll(records).toBe(1);

        // A page added afterwards is reached with the paging buttons; the send button moves to it.
        expect((await callTool(22, 'bfng_manage_form_fields', {
            id: formId, add_pages: 1, add: [{ type: 'textarea', name: 'message', label: 'Message', page: 2 }],
        })).isError).toBe(false);
        await open();
        await expect(send).toBeHidden();
        await email.fill('visitor@example.invalid');
        await next.click();
        const message = visitor.getByRole('textbox', { name: 'Message' });
        await expect(message).toBeVisible();
        await previous.click();
        await expect(email).toHaveValue('visitor@example.invalid');
        await next.click();
        await message.fill('Hello');
        await send.click();
        await expect.poll(records).toBe(2);

        await context.close();
        expect((await callTool(23, 'bfng_trash_form', { id: formId })).isError).toBe(false);
    });

    test('a disabled plugin closes the endpoint', async () => {
        plugin('0');
        expect([404, 406]).toContain((await send({ id: 1, method: 'ping' })).status());
        expect(await status()).toBe('disabled');
        await expect(page.locator('#bf-mcp-status')).toContainText('plugin is disabled');
        plugin('1');
        expect((await send({ id: 1, method: 'ping' })).status()).toBe(200);
    });

    test('MCP turned off in the options removes the endpoint completely', async () => {
        await setMcp(false);
        expect(await status()).toBe('disabled');
        expect([404, 406]).toContain((await send({ id: 1, method: 'ping' })).status());
        expect([404, 406]).toContain((await send({ id: 1, method: 'tools/list' })).status());
    });
});
