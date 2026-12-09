import { test, expect } from '@playwright/test';
import { loginAsAdmin } from './login.mjs';

test('a save in several requests leaves the page responsive and locks the editor', async ({ page }) => {
    await page.route('**/plg_system_guidedtours/**', (route) => route.abort());
    await page.goto('administrator/index.php');
    await loginAsAdmin(page);
    const declineStatistics = page.getByRole('button', { name: 'No', exact: true });
    if (await declineStatistics.isVisible()) {
        await declineStatistics.click();
    }
    await page.goto('administrator/index.php?option=com_breezingformsng&task=quickmode.display&form=0');
    await page.waitForFunction(() => window.BFQMApp?.selectedTreeElement);

    const stamp = Date.now();
    const description = 'Long description. '.repeat(3000);
    await page.locator('#bfFormName').fill(`SaveJourney${stamp}`);
    await page.locator('#bfFormTitle').fill(`Save journey ${stamp}`);
    await page.locator('#bfFormDescription').fill(description);

    // Hold the first request: a synchronous one would freeze the page here.
    let release;
    const held = new Promise((resolve) => {
        release = resolve;
    });
    const chunks = [];
    await page.route('**/index.php', async (route) => {
        const body = route.request().postData() ?? '';
        if (body.includes('task=quickmode.doAjaxSave')) {
            chunks.push(new URLSearchParams(body).get('chunkIdx'));
            if (chunks.length === 1) {
                await held;
            }
        }
        await route.continue();
    });

    await page.locator('joomla-toolbar-button[task="save"] button').click();
    await expect.poll(() => chunks.length).toBe(1);

    const wrapper = page.locator('#bfQuickModeWrapper');
    expect(await page.evaluate(() => document.getElementById('bfQuickModeWrapper').inert)).toBe(true);
    await expect(page.locator('#bfSaveQueue')).toBeVisible();

    // A second order to save while the first one runs sends nothing.
    await page.evaluate(() => document.querySelector('joomla-toolbar-button[task="save"]').click());
    expect(chunks).toHaveLength(1);

    release();
    await page.waitForURL(/[?&]form=[1-9]\d*/);
    await page.waitForFunction(() => window.BFQMApp?.selectedTreeElement);

    expect(chunks.length).toBeGreaterThan(1);
    expect(chunks).toEqual(chunks.map((_, index) => String(index)));
    await expect(wrapper).not.toHaveAttribute('inert');
    await expect(page.locator('#bfFormDescription')).toHaveValue(description);
});

async function openNewForm(page, name) {
    await page.route('**/plg_system_guidedtours/**', (route) => route.abort());
    await page.goto('administrator/index.php');
    await loginAsAdmin(page);
    const declineStatistics = page.getByRole('button', { name: 'No', exact: true });
    if (await declineStatistics.isVisible()) {
        await declineStatistics.click();
    }
    await page.goto('administrator/index.php?option=com_breezingformsng&task=quickmode.display&form=0');
    await page.waitForFunction(() => window.BFQMApp?.selectedTreeElement);

    const stamp = Date.now();
    await page.locator('#bfFormName').fill(`${name}${stamp}`);
    await page.locator('#bfFormTitle').fill(`${name} ${stamp}`);
}

// Answers the requests of the tree save in place of the server.
async function interceptSave(page, handle) {
    await page.route('**/index.php', async (route) => {
        if ((route.request().postData() ?? '').includes('task=quickmode.doAjaxSave')) {
            await handle(route);
            return;
        }
        await route.continue();
    });
}

const saveButton = (page) => page.locator('joomla-toolbar-button[task="save"] button');
const isLocked = (page) => page.evaluate(() => document.getElementById('bfQuickModeWrapper').inert);

test('a network cut is announced, retried and can be given up', async ({ page }) => {
    await openNewForm(page, 'RetryJourney');

    let cut = true;
    let sent = 0;
    await interceptSave(page, async (route) => {
        sent++;
        await (cut ? route.abort() : route.continue());
    });

    // One request is enough for this form: its message must show all the same.
    await saveButton(page).click();
    const queue = page.locator('#bfSaveQueue');
    await expect(queue).toBeVisible();
    await expect(queue).toContainText('120');
    expect(await isLocked(page)).toBe(true);

    await queue.getByRole('button', { name: 'Cancel' }).click();
    await expect(queue).toBeHidden();
    expect(await isLocked(page)).toBe(false);

    cut = false;
    await saveButton(page).click();
    await page.waitForURL(/[?&]form=[1-9]\d*/);
    expect(sent).toBe(2);
});

test('a refusal of the server unlocks the editor, and the next save starts afresh', async ({ page }) => {
    await openNewForm(page, 'RefusedJourney');

    let refuse = true;
    let release;
    const held = new Promise((resolve) => {
        release = resolve;
    });
    await interceptSave(page, async (route) => {
        if (refuse) {
            await route.fulfill({ status: 500, body: '' });
            return;
        }
        await held;
        await route.continue();
    });

    await saveButton(page).click();
    const queue = page.locator('#bfSaveQueue');
    const messages = page.locator('#system-message-container');
    await expect(messages).toContainText('The save did not finish');
    await expect(queue).toBeHidden();
    expect(await isLocked(page)).toBe(false);

    refuse = false;
    await page.locator('#bfFormDescription').fill('Long description. '.repeat(3000));
    await saveButton(page).click();
    await expect(queue).toContainText('Saving');
    await expect(queue).toContainText(/\(1\/\d+\)/);

    const total = Number((await queue.textContent()).match(/\/(\d+)\)/)[1]);
    let sent = 0;
    page.on('request', (request) => {
        if ((request.postData() ?? '').includes('task=quickmode.doAjaxSave')) {
            sent++;
        }
    });
    release();
    await page.waitForURL(/[?&]form=[1-9]\d*/);
    // The first request left before the counting started.
    expect(total).toBe(sent + 1);
});

test('an error while the options are read leaves the editor usable', async ({ page }) => {
    await openNewForm(page, 'ThrowJourney');
    await saveButton(page).click();
    await page.waitForURL(/[?&]form=[1-9]\d*/);
    await page.waitForFunction(() => window.BFQMApp?.selectedTreeElement);
    // Save is only offered once something changed.
    await page.locator('#bfFormTitle').fill('Changed after the first save');

    await page.evaluate(() => {
        window.URLSearchParams = class {
            constructor() {
                throw new Error('Broken for the test');
            }
        };
    });
    await saveButton(page).click();

    await expect(page.locator('#system-message-container')).toContainText('The save did not finish');
    expect(await isLocked(page)).toBe(false);
});
