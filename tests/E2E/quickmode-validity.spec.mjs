import { execFileSync } from 'node:child_process';
import { readFileSync } from 'node:fs';
import { expect, test } from '@playwright/test';
import { loginAsAdmin } from './login.mjs';

const ADMIN = 'administrator/index.php';
const EDITOR = `${ADMIN}?option=com_breezingformsng&task=quickmode.display&form=`;
const PAGE_TITLE = 'Renamed validity page';
const FIELD_LABEL = 'Validity test field';
const FULL_MESSAGE = 'The form is full.\nPlease try another time.';
const CONDITIONS = ['before', 'after', 'full'];

function db(...args) {
    return execFileSync('docker', ['exec', '-i', process.env.BFNG_E2E_CONTAINER, 'php', '--', ...args], {
        input: readFileSync(new URL('./db.php', import.meta.url)),
    }).toString();
}

function ready(page) {
    return page.waitForFunction(() => window.BFQMApp?.selectedTreeElement);
}

async function save(page) {
    const reload = page.waitForEvent('load', { timeout: 45000 });
    await page.locator('joomla-toolbar-button[task="save"] button').click();
    await reload;
    await ready(page);
}

async function selectNode(page, nodeId) {
    await page.locator(`[id="${nodeId}"] > a`).click();
    await page.waitForFunction((id) => window.BFQMApp.selectedTreeElement.attributes.id === id, nodeId);
}

async function showValidity(page) {
    await selectNode(page, 'bfQuickModeRoot');
    await page.locator('#fragment-4-tab').click();
    await expect(page.locator('#bfValidityOpenDate')).toBeVisible();
}

function responsePage(page, condition) {
    return page.locator(`[data-bfng-validity-page="${condition}"]`);
}

async function openPreview(page, selector, name) {
    // A cached iframe can finish before Bootstrap accepts a close action.
    const modal = page.locator(selector);
    await modal.evaluate((node) => {
        delete node.dataset.previewReady;
        node.addEventListener('shown.bs.modal', () => {
            node.dataset.previewReady = 'true';
        }, { once: true });
    });
    await page.getByRole('button', { name, exact: true }).click();
    await expect(modal).toHaveAttribute('data-preview-ready', 'true');
}

async function assertPreviews(page, siteMessage) {
    await openPreview(page, '#bfPreviewModal', 'Preview');
    await expect(page.frameLocator('#bfPreviewModal iframe').getByText(FIELD_LABEL, { exact: true })).toBeVisible();
    await page.locator('#bfPreviewModal .btn-close').click();
    await expect(page.locator('#bfPreviewModal')).toBeHidden();

    await openPreview(page, '#bfPreviewModal2', 'Site Preview');
    const site = page.frameLocator('#bfPreviewModal2 iframe');
    await expect(site.locator('.alert[role="status"]').filter({ hasText: siteMessage })).toBeVisible();
    await expect(site.getByText(FIELD_LABEL, { exact: true })).toHaveCount(0);
    await page.locator('#bfPreviewModal2 .btn-close').click();
    await expect(page.locator('#bfPreviewModal2')).toBeHidden();
}

test('QuickMode keeps titled validity pages and separates the administrator and site previews', async ({ page, browser, baseURL }, testInfo) => {
    test.setTimeout(180000);
    await page.route('**/plg_system_guidedtours/**', (route) => route.abort());
    await page.goto(ADMIN);
    await loginAsAdmin(page);
    await page.goto(EDITOR + '0');
    await ready(page);
    await page.fill('#bfFormTitle', 'E2E QuickMode validity');
    await page.fill('#bfFormName', 'e2e_qm_validity');

    await page.locator('#bfNewPageButton').click();
    await selectNode(page, 'bfQuickModePage1');
    await page.locator('#bfNewSectionButton').click();
    await page.waitForFunction(() => window.BFQMApp.treeModel.getNodeType(window.BFQMApp.selectedTreeElement) === 'section');
    await page.locator('#bfNewElementButton').click();
    await page.waitForFunction(() => window.BFQMApp.treeModel.getNodeType(window.BFQMApp.selectedTreeElement) === 'element');
    await page.locator('#bfElementTypeButton').click();
    await page.locator('#bfElementTypeList .bfng-type-icon--bfElementTypeText').first().click();
    await page.fill('#bfElementLabel', FIELD_LABEL);
    await page.fill('#bfElementName', 'validity_field');
    const picker = page.locator('#bfUserValue-bfElementTypeTextValueButton');
    const panel = page.locator('#bfUserValue-bfElementTypeTextValuePanel');
    await expect(page.locator('label[for="bfUserValue-bfElementTypeTextValueButton"]')).toHaveText('Value');
    await expect(picker).toHaveText('Empty – Choose a value');
    await picker.click();
    await panel.locator('.bfng-type-panel__family [data-value="user.name"]').click();
    const confirmValue = panel.getByRole('button', { name: 'Save & Close' });
    await expect(confirmValue).toBeEnabled();
    await panel.getByRole('button', { name: 'Cancel' }).click();
    await expect(picker).toHaveText('Empty – Choose a value');
    await picker.click();
    await panel.locator('.bfng-type-panel__family [data-value="user.name"]').click();
    await confirmValue.click();
    await expect(picker).toHaveText('Name');
    await picker.click();
    await panel.getByRole('option', { name: 'Empty', exact: true }).click();
    await confirmValue.click();
    await expect(page.locator('#bfElementTypeTextValue')).toHaveValue('');
    await selectNode(page, 'bfQuickModeRoot');
    await page.locator('#bfNewPageButton').click();
    await selectNode(page, 'bfQuickModePage2');

    await showValidity(page);
    for (const condition of CONDITIONS) {
        await responsePage(page, condition).selectOption('2');
    }
    await save(page);
    const formId = new URL(page.url()).searchParams.get('form');
    expect(Number(formId)).toBeGreaterThan(0);
    expect(await page.evaluate(() => {
        const nodes = [];
        window.BFQMApp.getItemsFlattened(window.BFQMApp.dataObject, nodes);
        return nodes.find((node) => node.properties?.bfName === 'validity_field')?.properties.value;
    })).toBe('');
    db('set', formId, 'published', '1');
    db('set', formId, 'dblog', '1');
    await page.reload();
    await ready(page);
    const denied = await page.request.get(
        `${ADMIN}?option=com_breezingformsng&tmpl=component&task=quickmode.preview&form=${formId}`
    );
    expect(denied.status()).toBe(403);
    const guest = await browser.newContext({ baseURL });
    try {
        const previewUrl = await page.locator('#bfPreviewModal').getAttribute('data-url');
        const anonymous = await guest.request.get(previewUrl);
        expect(await anonymous.text()).not.toContain(FIELD_LABEL);
    } finally {
        await guest.close();
    }

    // Saving directly from the selected page must persist the edited title.
    await selectNode(page, 'bfQuickModePage2');
    await page.locator('#fragment-1-tab').click();
    await page.fill('#bfPageTitle', PAGE_TITLE);
    await save(page);
    await showValidity(page);
    for (const condition of CONDITIONS) {
        const select = responsePage(page, condition);
        await expect(select).toHaveValue('2');
        await expect(select.locator('option:checked')).toHaveText(PAGE_TITLE);
        const message = select.locator('..').locator('textarea');
        await expect(message).toHaveAttribute('maxlength', '100');
        await select.selectOption('');
    }

    await page.fill('#bfValidityOpenDate', '2099-01-01');
    await page.fill('#bfValidityBeforeMessage', 'The form opens next century.');
    await save(page);
    await assertPreviews(page, 'The form opens next century.');
    await openPreview(page, '#bfPreviewModal', 'Preview');
    const previewFrame = page.frameLocator('#bfPreviewModal iframe');
    const previewForm = previewFrame.locator('form').first();
    await expect(previewForm).toBeVisible();
    const recordsBefore = JSON.parse(db('form', formId)).records;
    const invalidPosts = await previewForm.evaluate(async (form) => {
        const tokenField = [...form.elements].find((field) => /^[a-f0-9]{32}$/.test(field.name) && field.value === '1');
        if (!tokenField) {
            throw new Error('Joomla CSRF field not found');
        }
        const noToken = new FormData(form);
        noToken.delete(tokenField.name);
        const withoutToken = await fetch(form.action, { method: 'POST', body: noToken });
        const forged = new FormData(form);
        forged.set('bf_preview', 'invalid');
        const withForgedTicket = await fetch(form.action, { method: 'POST', body: forged });
        return {
            csrfStatus: withoutToken.status,
            forgedText: await withForgedTicket.text(),
            action: form.action,
            fields: [...new FormData(form).entries()].filter((entry) => typeof entry[1] === 'string'),
        };
    });
    expect(invalidPosts.csrfStatus).toBe(403);
    expect(invalidPosts.forgedText).toContain('The form opens next century.');
    const copiedSession = await browser.newContext({ baseURL });
    try {
        const guestPost = await copiedSession.request.post(invalidPosts.action, {
            form: Object.fromEntries(invalidPosts.fields),
        });
        console.log('GUEST RESPONSE', guestPost.status(), (await guestPost.text()).replace(/<[^>]*>/g, ' ').replace(/\s+/g, ' ').slice(0, 300));
    } finally {
        await copiedSession.close();
    }
    expect(JSON.parse(db('form', formId)).records).toBe(recordsBefore);
    const postResult = await previewForm.evaluate(async (form) => {
        const data = new FormData(form);
        const response = await fetch(form.action, { method: 'POST', body: data });
        return { status: response.status, text: await response.text() };
    });
    expect(postResult.status).toBe(200);
    expect(postResult.text).not.toContain('The form opens next century.');
    expect(JSON.parse(db('form', formId)).records).toBe(recordsBefore + 1);
    await page.locator('#bfPreviewModal .btn-close').click();
    await expect(page.locator('#bfPreviewModal')).toBeHidden();

    await showValidity(page);
    await page.fill('#bfValidityOpenDate', '');
    await page.fill('#bfValidityCloseDate', '2000-01-01');
    const afterMessage = 'The form has closed.'.padEnd(100, '!');
    await page.locator('#bfValidityAfterMessage').evaluate((field, value) => {
        field.value = value + 'overflow';
    }, afterMessage);
    await save(page);
    await assertPreviews(page, afterMessage);

    await showValidity(page);
    await expect(page.locator('#bfValidityAfterMessage')).toHaveValue(afterMessage);
    await page.fill('#bfValidityCloseDate', '');
    await page.fill('#bfValidityMaxRecords', '1');
    await page.fill('#bfValidityFullMessage', FULL_MESSAGE);
    await save(page);
    await showValidity(page);
    await expect(page.locator('#bfValidityFullMessage')).toHaveValue(FULL_MESSAGE);
    db('sample-record', formId, 'validity_field', 'Existing record');
    await assertPreviews(page, 'The form is full. Please try another time.');

    const storageState = await page.context().storageState();
    // Viewport allowances for the browser frame, tabs, toolbar and Windows taskbar.
    for (const [width, height, deviceScaleFactor] of [[1270, 620, 1.5], [1526, 764, 1.25]]) {
        const context = await browser.newContext({
            baseURL,
            storageState,
            viewport: { width, height },
            deviceScaleFactor,
        });
        try {
            const visual = await context.newPage();
            await visual.route('**/plg_system_guidedtours/**', (route) => route.abort());
            await visual.goto(EDITOR + formId);
            await ready(visual);
            await showValidity(visual);
            const rows = visual.locator('.bfng-validity-row');
            const widths = await rows.evaluateAll((elements) => elements.map((row) => {
                const select = row.querySelector('select').getBoundingClientRect();
                const message = row.querySelector('textarea').getBoundingClientRect();
                return { select: select.width, message: message.width, left: select.left };
            }));
            expect(widths).toHaveLength(3);
            for (const row of widths) {
                expect(row.select).toBeGreaterThan(240);
                expect(row.message).toBe(row.select);
                expect(row.left).toBe(widths[0].left);
            }
            await rows.first().evaluate((row) => row.scrollIntoView({ block: 'center' }));
            await testInfo.attach(`validity-${deviceScaleFactor * 100}pct`, {
                body: await visual.screenshot(),
                contentType: 'image/png',
            });
        } finally {
            await context.close();
        }
    }

    // Anti-spam controls stay opt-in and are enforced before records are stored.
    await showValidity(page);
    await page.fill('#bfValidityMaxRecords', '');
    await page.locator('#fragment-2-tab').click();
    await expect(page.locator('#bfAntiSpamHoneypot')).toBeVisible();
    for (const id of ['Honeypot', 'Reply', 'MinFillSeconds', 'MaxPerHour']) {
        const control = page.locator('#bfAntiSpam' + id);
        await expect(control).toHaveAttribute('aria-description', /.+/);
        await expect(control.locator('..')).toHaveAttribute('title', /.+/);
    }
    await expect(page.locator('#bfAntiSpamReply')).toHaveValue('');
    await page.locator('#bfAntiSpamHoneypot').check();
    // The server counts whole seconds and loading the form takes time: with a short minimum,
    // an immediate submission may already be old enough.
    const minFillSeconds = 10;
    await page.fill('#bfAntiSpamMinFillSeconds', String(minFillSeconds));
    await page.fill('#bfAntiSpamMaxPerHour', '1');
    await save(page);

    const submitPublicForm = async (honeypotValue = '', waitForMinimum = false) => {
        await page.goto(`index.php?option=com_breezingformsng&ff_form=${formId}`);
        const form = page.locator('form').first();
        const ticketBeforeNavigation = await page.locator('[name="bfng_antispam_ticket"]').inputValue();
        if (honeypotValue !== '') {
            await page.locator('[name^="company_website_"]').evaluate((field, value) => { field.value = value; }, honeypotValue);
        }
        if (waitForMinimum) {
            await page.waitForTimeout(minFillSeconds * 1000 + 100);
        }
        await page.evaluate(() => window.ff_switchpage(2));
        expect(await page.locator('[name="bfng_antispam_ticket"]').inputValue()).toBe(ticketBeforeNavigation);
        return form.evaluate(async (element) => {
            const response = await fetch(element.action, { method: 'POST', body: new FormData(element) });
            return { status: response.status, text: await response.text() };
        });
    };

    let recordsBeforeAntiSpam = JSON.parse(db('form', formId)).records;
    let refusal = await submitPublicForm('automated entry');
    expect(refusal.status).toBe(200);
    expect(refusal.text).toContain('This submission was refused by the anti-spam checks.');
    expect(JSON.parse(db('form', formId)).records).toBe(recordsBeforeAntiSpam);

    await page.goto(EDITOR + formId);
    await ready(page);
    await selectNode(page, 'bfQuickModeRoot');
    await page.locator('#fragment-2-tab').click();
    await page.fill('#bfAntiSpamReply', 'Message sent.');
    await save(page);
    await selectNode(page, 'bfQuickModeRoot');
    await page.locator('#fragment-2-tab').click();
    await expect(page.locator('#bfAntiSpamReply')).toHaveValue('Message sent.');
    const notice = await submitPublicForm('automated entry');
    expect(notice.status).toBe(200);
    expect(notice.text).toContain('data-bfng-notice>Message sent.</div>');
    expect(notice.text).not.toContain('data-bfng-refusal');
    expect(JSON.parse(db('form', formId)).records).toBe(recordsBeforeAntiSpam);

    refusal = await submitPublicForm('', false);
    expect(refusal.text).toContain('This submission was refused by the anti-spam checks.');
    expect(JSON.parse(db('form', formId)).records).toBe(recordsBeforeAntiSpam);

    const accepted = await submitPublicForm('', true);
    expect(accepted.status).toBe(200);
    recordsBeforeAntiSpam += 1;
    expect(JSON.parse(db('form', formId)).records).toBe(recordsBeforeAntiSpam);

    refusal = await submitPublicForm('', true);
    expect(refusal.text).toContain('This submission was refused by the anti-spam checks.');
    expect(JSON.parse(db('form', formId)).records).toBe(recordsBeforeAntiSpam);
});
