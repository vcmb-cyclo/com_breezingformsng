import { test, expect } from '@playwright/test';
import { execFileSync } from 'node:child_process';
import { readFileSync } from 'node:fs';
import { submitLogin } from './login.mjs';

// The file upload of the site as a visitor uses it, with each display engine.

const CONTAINER = process.env.BFNG_E2E_CONTAINER;
const ADMIN = 'administrator/index.php';
const SITE = 'index.php?option=com_breezingformsng';
const ENGINES = ['classic', 'bootstrap', 'onepage'];

const db = (...args) => execFileSync('docker', ['exec', '-i', CONTAINER, 'php', '--', ...args], {
    input: readFileSync(new URL('./db.php', import.meta.url)),
}).toString();
const sh = (command) => execFileSync('docker', ['exec', CONTAINER, 'sh', '-c', command]).toString().trim();

const PNG = Buffer.from('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhWMJagAAAABJRU5ErkJggg==', 'base64');
const file = (name, content = 'payload', mimeType = 'text/plain') => ({ name, mimeType, buffer: Buffer.from(content) });

// All journeys deliberately share the disposable form and its configured
// engine, so they must not change it concurrently.
test.describe.configure({ mode: 'serial' });

test.describe('the upload of files on the site', () => {
    let form;
    let element;
    let pagedForm;
    let firstForm;

    // A QuickMode form of two pages: a file field, then a text field.
    const createForm = async (page, name, twoPages = false) => {
        const selectNode = async (kind, last = false) => {
            const id = await (await page.waitForFunction(([wanted, fromEnd]) => {
                const ids = [...document.querySelectorAll('#bfElementExplorer li.jstree-node')]
                    .map((node) => node.id)
                    .filter((nodeId) => window.BFQMApp.treeModel.getNodeType(window.BFQMApp.treeModel.find(nodeId)) === wanted);
                return (fromEnd ? ids.at(-1) : ids[0]) || false;
            }, [kind, last], { timeout: 30000 })).jsonValue();
            await page.locator(`[id="${id}"] > a`).click();
            await page.waitForFunction((wanted) => window.BFQMApp.treeModel.getNodeType(window.BFQMApp.selectedTreeElement) === wanted, kind);
        };
        const addElement = async (type, elementName) => {
            await page.locator('#bfNewElementButton').click();
            await selectNode('element', true);
            await page.locator('#bfElementTypeButton').click();
            await page.locator(`#bfElementTypeList .bfng-type-icon--bfElementType${type}`).first().click();
            await expect(page.locator('#bfElementTypeList')).toBeHidden();
            await page.fill('#bfElementLabel', elementName);
            await page.fill('#bfElementName', elementName);
        };

        await page.goto(`${ADMIN}?option=com_breezingformsng&task=quickmode.display&form=0`);
        await page.waitForFunction(() => window.BFQMApp && window.BFQMApp.selectedTreeElement);
        await page.fill('#bfFormTitle', name);
        await page.fill('#bfFormName', name);
        await page.locator('#bfNewPageButton').click();
        await selectNode('page');
        await page.locator('#bfNewSectionButton').click();
        await selectNode('section');
        await addElement('File', 'attachment');
        await selectNode('section');
        if (twoPages) {
            await page.locator('#bfQuickModeRoot > a').click();
            await page.locator('#bfNewPageButton').click();
            await selectNode('page', true);
            await page.locator('#bfNewSectionButton').click();
            await selectNode('section', true);
            await addElement('Text', 'comment');
            await selectNode('section', true);
        }

        const reloaded = page.waitForEvent('load', { timeout: 45000 });
        await page.locator('#toolbar-apply').click();
        await reloaded;
        await page.waitForFunction(() => window.BFQMApp && window.BFQMApp.selectedTreeElement);

        const id = Number(new URL(page.url()).searchParams.get('form'));
        expect(id).toBeGreaterThan(0);
        db('set', String(id), 'published', '1');
        db('set', String(id), 'emailntf', '0');
        db('set', String(id), 'mb_emailntf', '0');

        return id;
    };

    const configure = (engine, properties = {}) => db('file-field', String(form), 'attachment', engine, JSON.stringify({
        html5: true,
        flashUploader: false,
        flashUploaderMulti: true,
        flashUploaderBytes: 0,
        allowedFileExtensions: 'txt,png',
        ...properties,
    }));

    const open = async (page) => {
        const errors = [];
        const alerts = [];
        page.on('pageerror', (error) => errors.push(error.message));
        page.on('dialog', (dialog) => { alerts.push(dialog.message()); dialog.accept(); });
        await page.goto(`${SITE}&ff_form=${form}`);
        const pick = page.locator(`[id="bfPickFiles${element}"]`);
        await expect(pick).toBeVisible();
        await page.waitForFunction(() => window.bfUploaders && window.bfUploaders.length > 0);

        return { errors, alerts, pick };
    };

    const choose = async (page, pick, files) => {
        const chooser = page.waitForEvent('filechooser');
        await pick.click({ force: true });
        await (await chooser).setFiles(files);
    };

    const queue = (page) => page.locator(`[id="bfFlashFileQueue${element}"] .bfFileQueueItem`);
    const send = (page) => page.locator('#bfSubmitButton, .bfSubmitButton').filter({ visible: true }).first().click();
    const records = () => Number(db('records-count', String(form)));
    const stored = () => sh("find /var/www/html -type f -path '*upload*' -name '*e2eup*' | sort");
    const temporary = () => sh("find /var/www/html/tmp -type f -name '*e2eup*_flashtmp' | sort");
    const clearStored = () => sh("find /var/www/html -type f -path '*upload*' -name '*e2eup*' -delete");

    test.beforeAll(async ({ browser }) => {
        test.setTimeout(240000);
        const admin = await browser.newPage();
        await admin.route('**/plg_system_guidedtours/**', (route) => route.abort());
        await admin.goto(ADMIN);
        await submitLogin(admin, process.env.BFNG_E2E_USER, process.env.BFNG_E2E_PASSWORD);
        form = await createForm(admin, `e2e_upload_${Date.now()}`);
        element = JSON.parse(db('element', String(form), 'attachment')).id;
        firstForm = form;
        pagedForm = await createForm(admin, `e2e_upload_pages_${Date.now()}`, true);
        await admin.close();
        // The package is installed from the command line, as root: the web server needs its upload directory.
        sh('mkdir -p /var/www/html/media/breezingforms/uploads && chown www-data:www-data /var/www/html/media/breezingforms/uploads');
    });

    // Classic hides its image button; Bootstrap sets the property on a div, OnePage disables a real button.
    const expectClosed = (pick, engine) => (engine === 'classic'
        ? expect(pick).toBeHidden()
        : expect.poll(() => pick.evaluate((node) => node.disabled)).toBe(true));
    const expectOpen = (pick, engine) => (engine === 'classic'
        ? expect(pick).toBeVisible()
        : expect.poll(() => pick.evaluate((node) => Boolean(node.disabled))).toBe(false));

    for (const engine of ENGINES) {
        test(`${engine}: the upload list remains usable in light, dark and phone layouts`, async ({ page }) => {
            configure(engine);

            for (const profile of [
                { name: '14-inch', width: 1280, height: 720, colorScheme: 'light' },
                { name: '15-inch', width: 1536, height: 864, colorScheme: 'light' },
                { name: 'dark', width: 1280, height: 720, colorScheme: 'dark' },
                { name: 'phone', width: 375, height: 812, colorScheme: 'light' },
            ]) {
                await page.setViewportSize({ width: profile.width, height: profile.height });
                await page.emulateMedia({ colorScheme: profile.colorScheme });
                const { pick } = await open(page);
                if (profile.colorScheme === 'dark') {
                    await page.evaluate(() => document.documentElement.setAttribute('data-bs-theme', 'dark'));
                }

                await choose(page, pick, [file('e2eup-a-very-long-name-for-a-narrow-phone-screen.txt')]);
                await expect(queue(page)).toHaveCount(1);
                expect(
                    await page.evaluate(() => document.documentElement.scrollWidth),
                    `${profile.name} must not introduce horizontal scrolling`,
                ).toBeLessThanOrEqual(profile.width);
            }
        });
    }

    for (const engine of ENGINES) {
        test(`${engine}: several files are listed, one is cancelled, the others are stored in chunks with the record`, async ({ page }) => {
            configure(engine);
            clearStored();
            const before = records();
            const { errors, alerts, pick } = await open(page);
            const chunks = [];
            page.on('request', (request) => { if (request.method() === 'POST' && !request.url().includes('ff_form')) chunks.push(request.url()); });

            await choose(page, pick, [file('e2eupbig.txt', 'x'.repeat(250000)), { name: 'e2eupimage.png', mimeType: 'image/png', buffer: PNG }]);
            await choose(page, pick, [file('e2eupdropped.txt')]);
            await expect(queue(page)).toHaveCount(3);
            await expect(queue(page).first()).toContainText('e2eupbig.txt');
            await expect(queue(page).first()).toContainText('244');
            await expect(queue(page).nth(1).locator('[id$="thumb"] img, [id$="thumb"] canvas')).toHaveCount(1);
            expect(chunks, 'nothing is sent before the submission').toHaveLength(0);
            await queue(page).filter({ hasText: 'e2eupdropped' }).locator('[id$="cancel"]').click();
            await expect(queue(page)).toHaveCount(2);

            await send(page);
            if (engine === 'onepage') {
                // The records of a one-page form are not checked here: it stores none, with or without a file.
                await expect.poll(() => alerts.length, { timeout: 30000 }).toBe(1);
            } else {
                await expect.poll(records, { timeout: 30000 }).toBe(before + 1);
            }
            expect(chunks.length, '250 000 bytes make three chunks, plus one for the image').toBe(4);
            const files = engine === 'onepage' ? temporary() : stored();
            expect(files).toContain('e2eupbig');
            expect(files).toContain('e2eupimage');
            expect(files).not.toContain('e2eupdropped');
            expect(sh(`wc -c < "$(find /var/www/html -type f -path '*upload*' -name '*e2eupbig*' | head -1)"`)).toBe('250000');
            if (engine !== 'onepage') {
                expect(alerts).toEqual([]);
            }
            expect(errors.filter((message) => !message.includes('ViewTransition'))).toEqual([]);
        });

        test(`${engine}: a field limited to one file offers no second choice until it is cancelled`, async ({ page }) => {
            configure(engine, { flashUploaderMulti: false });
            const { pick } = await open(page);

            await choose(page, pick, [file('e2eupone.txt')]);
            await expect(queue(page)).toHaveCount(1);
            await expectClosed(pick, engine);
            await queue(page).locator('[id$="cancel"]').click();
            await expect(queue(page)).toHaveCount(0);
            await expectOpen(pick, engine);
        });
    }

    const interceptChunks = (page, handler) => page.route(
        (url) => !url.pathname.includes('ff_form'),
        (route) => (route.request().method() === 'POST' ? handler(route) : route.continue()),
    );

    for (const engine of ENGINES) {
        test(`${engine}: a file of a wrong type or too large is announced, not listed and never sent`, async ({ page }) => {
            configure(engine, { flashUploaderBytes: 10 });
            const { alerts, pick } = await open(page);
            const posts = [];
            page.on('request', (request) => { if (request.method() === 'POST') posts.push(request.url()); });

            await choose(page, pick, [file('e2eupheavy.txt', 'x'.repeat(11)), file('e2eupwrong.pdf', 'x')]);

            await expect.poll(() => alerts.length).toBe(2);
            expect(alerts[0]).toContain('e2eupheavy.txt');
            expect(alerts[1]).toContain('e2eupwrong.pdf');
            await expect(queue(page)).toHaveCount(0);
            expect(posts).toEqual([]);
        });

        test(`${engine}: a failed upload holds the form back, and the next submission sends the file`, async ({ page }) => {
            configure(engine);
            clearStored();
            const before = records();
            const { alerts, pick } = await open(page);
            let refused = 0;
            await interceptChunks(page, (route) => { refused += 1; return route.fulfill({ status: 500, body: 'error' }); });
            const submissions = [];
            page.on('request', (request) => { if (request.method() === 'POST' && request.url().includes('ff_form')) submissions.push(request.url()); });

            await choose(page, pick, [file('e2eupretry.txt')]);
            await send(page);

            await expect.poll(() => alerts.length, { timeout: 30000 }).toBe(1);
            expect(alerts[0]).toContain('e2eupretry.txt');
            expect(refused, 'the first attempt and ten more').toBe(11);
            await expect(queue(page)).toHaveCount(1);
            await expect(page.locator('#bfFileQueue')).toBeHidden();
            await expect(page.locator('#bfSubmitButton')).toBeEnabled();
            expect(submissions).toEqual([]);

            await page.unrouteAll();
            await send(page);
            await expect.poll(() => (engine === 'onepage' ? temporary() : stored()), { timeout: 30000 }).toContain('e2eupretry');
            if (engine !== 'onepage') {
                await expect.poll(records, { timeout: 30000 }).toBe(before + 1);
            }
        });
    }

    test('the server refuses a type the field does not allow, from the first chunk, and keeps nothing', async ({ page }) => {
        configure('classic');
        // The page was built when the field allowed text files; it no longer does.
        const { alerts, pick } = await open(page);
        db('set-element', String(form), 'attachment', 'data2', 'png');
        const before = records();

        await choose(page, pick, [file('e2eupforbidden.txt')]);
        await send(page);

        await expect.poll(() => alerts.length, { timeout: 30000 }).toBe(1);
        expect(alerts[0]).toContain('e2eupforbidden.txt');
        expect(alerts[0]).toContain('png');
        expect(temporary()).not.toContain('e2eupforbidden');
        expect(records()).toBe(before);
    });

    test('a ticket the session does not hold stores nothing and holds the form back', async ({ page, context }) => {
        configure('classic');
        const { alerts, pick } = await open(page);
        const before = records();
        await choose(page, pick, [file('e2eupexpired.txt')]);
        await context.clearCookies();
        await send(page);

        await expect.poll(() => alerts.length, { timeout: 30000 }).toBe(1);
        expect(alerts[0]).toContain('e2eupexpired.txt');
        expect(temporary()).not.toContain('e2eupexpired');
        expect(records()).toBe(before);
    });

    test('a file already sent is deleted from the server when it is taken back after a failure', async ({ page }) => {
        configure('classic');
        clearStored();
        const before = records();
        const { alerts, pick } = await open(page);
        await interceptChunks(page, (route) => ((route.request().postDataBuffer()?.includes('e2eupsecond') ?? false)
            ? route.fulfill({ status: 200, body: 'refused for the test' })
            : route.continue()));

        await choose(page, pick, [file('e2eupfirst.txt'), file('e2eupsecond.txt')]);
        await send(page);
        await expect.poll(() => alerts, { timeout: 30000 }).toEqual(['refused for the test']);
        expect(temporary()).toContain('e2eupfirst');

        await queue(page).filter({ hasText: 'e2eupfirst' }).locator('[id$="cancel"]').click();
        await expect.poll(temporary).not.toContain('e2eupfirst');
        await queue(page).filter({ hasText: 'e2eupsecond' }).locator('[id$="cancel"]').click();
        await send(page);

        await expect.poll(records, { timeout: 30000 }).toBe(before + 1);
        expect(stored()).toBe('');
    });

    test('a required file field holds the form back until a file is chosen', async ({ page }) => {
        configure('classic');
        db('set-element', String(form), 'attachment', 'script3cond', '1');
        db('set-element', String(form), 'attachment', 'script3id', db('script-id', 'ff_flashupload_not_empty'));
        db('set-element', String(form), 'attachment', 'script3msg', 'A file is required');
        const before = records();
        const { alerts, pick } = await open(page);

        await send(page);
        await expect(page.locator('body')).toContainText('A file is required');
        expect(records()).toBe(before);
        alerts.length = 0;

        await choose(page, pick, [file('e2euprequired.txt')]);
        await send(page);
        await expect.poll(records, { timeout: 30000 }).toBe(before + 1);
        db('set-element', String(form), 'attachment', 'script3cond', '0');
    });

    for (const engine of ['classic', 'bootstrap']) {
        test(`${engine}: a file chosen on the first of two pages is sent with the submission of the second`, async ({ page }) => {
            form = pagedForm;
            element = JSON.parse(db('element', String(form), 'attachment')).id;
            configure(engine);
            clearStored();
            const before = records();
            const { errors, pick } = await open(page);

            await choose(page, pick, [file('e2euppaged.txt')]);
            await page.locator('.bfNextButton').filter({ visible: true }).first().click();
            await page.locator('[name="ff_nm_comment[]"]').fill('second page');
            await page.locator('.bfPrevButton').filter({ visible: true }).first().click();
            await expect(queue(page)).toHaveCount(1);
            await page.locator('.bfNextButton').filter({ visible: true }).first().click();
            await send(page);

            await expect.poll(records, { timeout: 30000 }).toBe(before + 1);
            expect(stored()).toContain('e2euppaged');
            expect(errors.filter((message) => !message.includes('ViewTransition'))).toEqual([]);
        });
    }

    test('a removal needs the ticket of the session: without it the file stays', async ({ page }) => {
        form = firstForm;
        element = JSON.parse(db('element', String(form), 'attachment')).id;
        configure('classic');
        clearStored();
        await page.goto(`${SITE}&ff_form=${form}`);
        const ticket = await page.locator('[name="bfFlashUploadTicket"]').inputValue();
        const url = 'index.php?option=com_breezingformsng&view=form';
        const send = (fields) => page.request.post(url, {
            multipart: {
                option: 'com_breezingformsng', view: 'form', flashUpload: 'true', form: String(form),
                itemName: 'attachment', name: 'e2eupkept.txt', bfFlashUploadTicket: ticket, ...fields,
            },
        });
        const chunk = { chunk: '0', Filedata: { name: 'e2eupkept.txt', mimeType: 'text/plain', buffer: Buffer.from('kept') } };

        expect((await send(chunk)).headers()['x-breezingforms-upload']).toBe('ok');
        const refused = await send({ remove: '1', bfFlashUploadTicket: 'f'.repeat(32) });
        expect(refused.headers()['x-breezingforms-upload']).toBeUndefined();
        expect(temporary()).toContain('e2eupkept');

        expect((await send({ remove: '1' })).headers()['x-breezingforms-upload']).toBe('ok');
        expect(temporary()).not.toContain('e2eupkept');
    });
});
