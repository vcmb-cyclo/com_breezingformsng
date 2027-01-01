import { test, expect } from '@playwright/test';
import { execFileSync } from 'node:child_process';
import { readFileSync } from 'node:fs';
import { loginAsAdmin } from './login.mjs';

// OnePage sends in the background. Only a stored submission runs the success
// actions. A configured honeypot notice ends the interaction separately.

const CONTAINER = process.env.BFNG_E2E_CONTAINER;
const ADMIN = 'administrator/index.php';
const SENT = 'Form successfully submitted';

const db = (...args) => execFileSync('docker', ['exec', '-i', CONTAINER, 'php', '--', ...args], {
    input: readFileSync(new URL('./db.php', import.meta.url)),
}).toString();
const records = (formId) => Number(db('records-count', String(formId)));
const values = (formId) => db('form-values', String(formId));

// Builds the form in the editor, as an administrator does, and sets it to "one page".
async function createForm(page, { thankYou = false, file = false, minFillSeconds = 0, reply = '' } = {}) {
    await page.route('**/plg_system_guidedtours/**', (route) => route.abort());
    await page.goto(ADMIN);
    await loginAsAdmin(page);
    const declineStatistics = page.getByRole('button', { name: 'No', exact: true });
    if (await declineStatistics.isVisible()) {
        await declineStatistics.click();
    }
    await page.goto(`${ADMIN}?option=com_breezingformsng&task=quickmode.display&form=0`);
    await page.waitForFunction(() => window.BFQMApp?.selectedTreeElement);

    const name = `onepage${Date.now()}`;
    await page.fill('#bfFormTitle', name);
    await page.fill('#bfFormName', name);

    const selectNode = async (type) => {
        const id = await (await page.waitForFunction((wanted) => [...document.querySelectorAll('#bfElementExplorer li.jstree-node')]
            .map((node) => node.id)
            .filter((nodeId) => window.BFQMApp.treeModel.getNodeType(window.BFQMApp.treeModel.find(nodeId)) === wanted)
            .pop() || false, type)).jsonValue();
        await page.locator(`[id="${id}"] > a`).click();
        await page.waitForFunction((wanted) => window.BFQMApp.treeModel.getNodeType(window.BFQMApp.selectedTreeElement) === wanted, type);
    };

    const addElement = async (type, label, elementName) => {
        await selectNode('section');
        await page.locator('#bfNewElementButton').click();
        await selectNode('element');
        await page.locator('#bfElementTypeButton').click();
        await page.locator(`#bfElementTypeList .bfng-type-icon--bfElementType${type}`).first().click();
        await page.fill('#bfElementLabel', label);
        await page.fill('#bfElementName', elementName);
    };

    const addPage = async () => {
        await selectNode('root');
        await page.locator('#bfNewPageButton').click();
        await selectNode('page');
        await page.locator('#bfNewSectionButton').click();
    };

    await addPage();
    await addElement('Text', 'First name', 'firstname');
    if (file) {
        await addElement('File', 'Attachment', 'attachment');
    }
    if (thankYou) {
        await addPage();
        await addElement('Text', 'City', 'city');
        await addPage();
        await addElement('Text', 'Thanks', 'thanks');
    }

    await selectNode('root');
    if (thankYou) {
        await page.locator('#bfFormLastPageThankYou').check();
    }
    await page.locator('main [data-bs-toggle="tab"]:visible', { hasText: 'Advanced' }).first().click();
    await page.locator('#bfThemeChoice').selectOption('bootstrap:');
    // The radio is drawn as a switch: the input itself is hidden.
    await page.evaluate(() => document.getElementById('bfThemeBootstrapModeYes').click());
    if (reply) {
        await page.locator('#bfAntiSpamHoneypot').check();
        await page.fill('#bfAntiSpamReply', reply);
    }
    if (minFillSeconds) {
        await page.locator('#bfAntiSpamMinFillSeconds').evaluate((input, seconds) => {
            input.value = seconds;
            input.dispatchEvent(new Event('change', { bubbles: true }));
        }, String(minFillSeconds));
    }

    const reloaded = page.waitForEvent('load', { timeout: 45000 });
    await page.locator('joomla-toolbar-button[task="save"] button').click();
    await reloaded;
    await page.waitForFunction(() => window.BFQMApp?.selectedTreeElement);
    const formId = Number(new URL(page.url()).searchParams.get('form'));
    expect(formId).toBeGreaterThan(0);

    return formId;
}

// Opens the form as a visitor and records what the page announces.
async function visit(browser, formId, journey) {
    const guest = await browser.newContext();
    try {
        const visitor = await guest.newPage();
        await visitor.route('**/plg_system_guidedtours/**', (route) => route.abort());
        const announced = [];
        const errors = [];
        visitor.on('dialog', async (dialog) => {
            announced.push(dialog.message());
            await dialog.accept();
        });
        visitor.on('pageerror', (error) => errors.push(error.message));
        await visitor.goto(`index.php?option=com_breezingformsng&ff_form=${formId}`);
        await visitor.getByRole('textbox', { name: /first name/i }).fill('Ada');
        await journey(visitor, announced);
        expect(errors).toEqual([]);
    } finally {
        await guest.close();
    }
}

const send = (visitor) => visitor.locator('#bfSubmitButton').click();

// Nothing was sent for good: the visitor keeps the values and can send them again.
async function expectKept(visitor) {
    await expect(visitor.getByRole('textbox', { name: /first name/i })).toHaveValue('Ada');
    await expect(visitor.locator('#bfSubmitButton')).toBeEnabled();
    await expect(visitor.locator('.bfPage').first()).toHaveCSS('opacity', '1');
}

test('a one-page form set in the editor stores the record it announces, once', async ({ page, browser }) => {
    const formId = await createForm(page);
    await visit(browser, formId, async (visitor, announced) => {
        const sending = visitor.waitForRequest((request) => request.method() === 'POST');
        await visitor.locator('#bfSubmitButton').dblclick();

        // The values of the visitor leave with the request, not an empty body.
        expect((await sending).postData() ?? '').toContain('ff_nm_firstname%5B%5D=Ada');
        await expect.poll(() => announced).toEqual([SENT]);
        expect(records(formId), 'a record is stored').toBe(1);
        expect(values(formId)).toContain('Ada');
    });
});

test('a configured final notice is plain text and does not store a record', async ({ page, browser }) => {
    const reply = 'Message sent. <b>OK</b> & merci';
    const formId = await createForm(page, { reply });
    await visit(browser, formId, async (visitor, announced) => {
        await visitor.locator('[name^="company_website_"]').evaluate((field) => { field.value = 'automated'; });
        await send(visitor);
        const notice = visitor.locator('.alert-success[role="status"]').filter({ hasText: reply });
        await expect(notice).toBeVisible();
        await expect(notice.locator('b')).toHaveCount(0);
        expect(announced).toEqual([]);
        expect(records(formId)).toBe(0);
    });
});

test('several pages and a thank-you page: every value is stored', async ({ page, browser }) => {
    const formId = await createForm(page, { thankYou: true });
    await visit(browser, formId, async (visitor, announced) => {
        await visitor.locator('.bfNextButton').first().click();
        await visitor.getByRole('textbox', { name: /city/i }).fill('Brest');
        await send(visitor);

        await expect(visitor.locator('.remodal')).toBeVisible();
        expect(announced).toEqual([]);
        expect(records(formId)).toBe(1);
        expect(values(formId)).toContain('Ada');
        expect(values(formId)).toContain('Brest');
    });
});

test('an optional upload field left empty: the record is stored', async ({ page, browser }) => {
    const formId = await createForm(page, { file: true });
    await visit(browser, formId, async (visitor, announced) => {
        await send(visitor);

        await expect.poll(() => announced, { timeout: 30000 }).toContain(SENT);
        expect(records(formId)).toBe(1);
    });
});

test('an optional upload field with a file: the file is stored with the record', async ({ page, browser }) => {
    const formId = await createForm(page, { file: true });
    // A fresh installation has no folder for the uploads: it is made here, owned by the web server.
    execFileSync('docker', ['exec', CONTAINER, 'install', '-d', '-o', 'www-data', '-g', 'www-data', '/var/www/html/media/breezingforms/uploads']);
    await visit(browser, formId, async (visitor, announced) => {
        let uploads = 0;
        visitor.on('request', (request) => {
            if (request.method() === 'POST'
                && (request.headers()['content-type'] ?? '').startsWith('multipart/form-data')) {
                uploads++;
            }
        });
        const chooser = visitor.waitForEvent('filechooser');
        await visitor.locator('[id^="bfPickFiles"]').first().click();
        await (await chooser).setFiles({ name: 'note.pdf', mimeType: 'application/pdf', buffer: Buffer.from('%PDF-1.4 hello') });
        await expect(visitor.locator('.bfFileQueueItem')).toHaveCount(1);
        await send(visitor);

        await expect.poll(() => announced, { timeout: 30000 }).toContain(SENT);
        expect(uploads).toBeGreaterThan(0);
        expect(records(formId)).toBe(1);
        expect(values(formId)).toContain('note');
    });
});

test('a submission refused by the server is not announced as sent', async ({ page, browser }) => {
    const formId = await createForm(page, { minFillSeconds: 3600 });
    await visit(browser, formId, async (visitor, announced) => {
        await send(visitor);

        await expect.poll(() => announced.length).toBe(1);
        expect(announced[0]).not.toContain(SENT);
        expect(announced[0]).not.toContain('did not confirm');
        await expectKept(visitor);
        expect(records(formId)).toBe(0);

        // The restored button works.
        await send(visitor);
        await expect.poll(() => announced.length).toBe(2);
    });
});

test('a reply that confirms nothing, or an HTTP error, keeps the entries', async ({ page, browser }) => {
    const formId = await createForm(page);
    await visit(browser, formId, async (visitor, announced) => {
        let status = 200;
        await visitor.route('**/*', (route) => (route.request().method() === 'POST'
            ? route.fulfill({ status, contentType: 'text/html', body: '' })
            : route.continue()));

        await send(visitor);
        await expect.poll(() => announced.length).toBe(1);
        expect(announced[0]).toContain('did not confirm');
        await expectKept(visitor);

        status = 403;
        await send(visitor);
        await expect.poll(() => announced.length).toBe(2);
        expect(announced[1]).toContain('Error');
        await expectKept(visitor);
        expect(records(formId)).toBe(0);
    });
});

test('a record stored before a failure is said to be saved', async ({ page, browser }) => {
    const formId = await createForm(page);
    // Mail is switched off on the test site: the notification cannot leave.
    db('set', String(formId), 'emailntf', '2');
    db('set', String(formId), 'emailadr', 'e2e@example.invalid');
    await visit(browser, formId, async (visitor, announced) => {
        await send(visitor);

        await expect.poll(() => announced.length).toBe(1);
        expect(announced[0]).toContain('has been saved');
        expect(records(formId)).toBe(1);
    });
});
