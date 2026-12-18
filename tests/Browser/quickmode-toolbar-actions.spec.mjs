import { readFileSync } from 'node:fs';
import { test, expect } from '@playwright/test';

const source = readFileSync('media/com_breezingformsng/js/admin/quickmode-app.js', 'utf8');
const start = source.indexOf("JQuery('joomla-toolbar-button').each(function () {");
const end = source.indexOf('\n\n            });', start);
if (start < 0 || end < 0) {
    throw new Error('Cannot locate the form editor toolbar actions');
}
const toolbarActions = source.slice(start, end);
const loadSetup = source.slice(source.indexOf("window.addEventListener('load', function () {"), source.indexOf('registerQuickmodeElementCode(function'));
const readySetup = source.slice(source.indexOf('JQuery(document).ready(function () {'), source.indexOf('function addslashes'));

for (const readyFirst of [true, false]) {
    test(`email restoration waits for the application (${readyFirst ? 'DOM ready first' : 'load first'})`, async ({ page }) => {
        const calls = await page.evaluate(({ loadSetup, readySetup, readyFirst }) => {
            let load;
            let ready;
            const calls = [];
            const jq = (value) => value === document ? { ready: (callback) => { ready = callback; } } : window.JQuery(value);
            const target = { addEventListener: (_name, callback) => { load = callback; }, dispatchEvent() {} };
            function App() {
                this.dataObject = {};
                this.findDataObjectItem = () => null;
                this.history = { initialize: () => calls.push('history') };
                this.showOptionsTab = () => calls.push('options');
            }
            new Function('window', 'JQuery', 'location', 'BF_QuickModeApp', 'makeModalDraggable',
                'var app = null; var loadedSubmittedScript = {};\n' + loadSetup + readySetup)(
                target, jq, { hash: '#fragment-3' }, App, () => {}
            );
            if (readyFirst) { ready(); load(); } else { load(); ready(); }
            return calls;
        }, { loadSetup, readySetup, readyFirst });
        expect(calls).toEqual(['history', 'options']);
    });
}

test.beforeEach(async ({ page }) => {
    await page.setContent(`
        <form id="adminForm" name="adminForm"><input name="form" value="42"></form>
        <div id="bfQuickModeWrapper"></div>
        <div id="bfPreviewModal"></div><div id="bfPreviewModal2"></div>
        ${['save', 'close', 'preview', 'preview_site', 'versions'].map((task) =>
            `<joomla-toolbar-button task="${task}"><button type="button">${task}</button></joomla-toolbar-button>`).join('')}
    `);
    await page.evaluate(() => {
        window.calls = { native: 0, save: 0, confirm: 0, modals: [] };
        // Joomla's child button runs its native task before a bubbling listener.
        document.querySelectorAll('joomla-toolbar-button button').forEach((button) => {
            button.addEventListener('click', () => { window.calls.native++; });
        });
        window.JQuery = window.jQuery = (value) => {
            const nodes = typeof value === 'string' ? [...document.querySelectorAll(value)] : [value];
            return {
                each(callback) { nodes.forEach((node) => callback.call(node)); },
                attr(name) { return nodes[0].getAttribute(name); },
                get(index) { return nodes[index]; },
                prop() {},
            };
        };
        window.Joomla = { getOptions: () => 'token', renderMessages() {}, Text: { _: (key) => key } };
        window.app = { saveButton: () => true, fieldNamesAreUnique: () => true,
            stripeAmountFieldsAreSet: () => true, dataObject: {} };
        window.quickmodeSave = { reset() {}, isSaving: () => false, start: () => { window.calls.save++; } };
        window.bfngValidity = { limitWithoutRecords: () => false };
        window.bfngQuickModeUnsaved = { isDirty: () => true };
        window.bfngConfirmDiscard = () => { window.calls.confirm++; return Promise.resolve(false); };
        window.bootstrap = { Modal: { getOrCreateInstance: (element) => ({
            show: () => window.calls.modals.push(element.id),
        }) } };
    });
    await page.addScriptTag({ content: toolbarActions });
});

for (const task of ['save', 'close', 'preview', 'preview_site']) {
    test(`${task} captures the click before Joomla submits the native task`, async ({ page }) => {
        await page.locator(`joomla-toolbar-button[task="${task}"] button`).click();
        const calls = await page.evaluate(() => window.calls);
        expect(calls.native).toBe(0);
        if (task === 'save') expect(calls.save).toBe(1);
        if (task === 'close') expect(calls.confirm).toBe(1);
        if (task === 'preview') expect(calls.modals).toEqual(['bfPreviewModal']);
        if (task === 'preview_site') expect(calls.modals).toEqual(['bfPreviewModal2']);
    });
}

test('unrelated toolbar actions retain the native handler', async ({ page }) => {
    await page.locator('joomla-toolbar-button[task="versions"] button').click();
    expect(await page.evaluate(() => window.calls.native)).toBe(1);
});

test('a disabled or locked editor does not submit either save path', async ({ page }) => {
    await page.evaluate(() => { document.querySelector('[task="save"]').disabled = true; });
    await page.locator('[task="save"] button').click();
    await page.evaluate(() => {
        document.querySelector('[task="save"]').disabled = false;
        document.getElementById('bfQuickModeWrapper').inert = true;
    });
    await page.locator('[task="save"] button').click();
    expect(await page.evaluate(() => [window.calls.native, window.calls.save])).toEqual([0, 0]);
});

test('the previous bubbling listener lets the native child submit before the BF save', async ({ page }) => {
    // Replace the element so only the same handler in its former bubbling phase remains.
    await page.evaluate(() => {
        const old = document.querySelector('[task="save"]');
        const replacement = old.cloneNode(true);
        old.replaceWith(replacement);
        replacement.querySelector('button').addEventListener('click', () => { window.calls.native++; });
    });
    await page.addScriptTag({ content: toolbarActions.replace('}, true);', '}, false);') });
    await page.locator('[task="save"] button').click();
    expect(await page.evaluate(() => [window.calls.native, window.calls.save])).toEqual([1, 1]);
});

for (const dirty of [false, true]) {
    test(`${dirty ? 'confirmed' : 'clean'} Close uses the checked-in form URL without native submit`, async ({ page }) => {
        await page.evaluate((dirty) => {
            const old = document.querySelector('[task="close"]');
            const replacement = old.cloneNode(true);
            old.replaceWith(replacement);
            replacement.querySelector('button').addEventListener('click', () => { window.calls.native++; });
            window.bfngQuickModeUnsaved = {
                isDirty: () => dirty,
                discard: () => { window.calls.discard = true; },
            };
            window.bfngConfirmDiscard = () => Promise.resolve(true);
        }, dirty);
        // Capture the navigation destination without replacing the document under assertion.
        await page.addScriptTag({ content: toolbarActions.replaceAll('location.href = closeUrl', 'window.closeTarget = closeUrl') });
        await page.locator('[task="close"] button').click();
        await expect.poll(() => page.evaluate(() => window.closeTarget))
            .toBe('index.php?option=com_breezingformsng&task=quickmode.close&form=42&token=1');
        expect(await page.evaluate(() => window.calls.native)).toBe(0);
        if (dirty) expect(await page.evaluate(() => window.calls.discard)).toBe(true);
    });
}
