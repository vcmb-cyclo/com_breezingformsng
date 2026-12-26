import { test, expect } from '@playwright/test';
import { execFileSync } from 'node:child_process';
import { readFileSync } from 'node:fs';
import { loginAsAdmin } from './login.mjs';

// The separator: set in the editor, kept after a reload, drawn on the public form,
// and never part of a submission.

const CONTAINER = process.env.BFNG_E2E_CONTAINER;
const ADMIN = 'administrator/index.php';

test.use({ viewport: { width: 1536, height: 760 }, deviceScaleFactor: 1.25 });

const db = (...args) => execFileSync('docker', ['exec', '-i', CONTAINER, 'php', '--', ...args], {
    input: readFileSync(new URL('./db.php', import.meta.url)),
}).toString();

const ready = (page) => page.waitForFunction(() => window.BFQMApp?.selectedTreeElement);

async function selectNode(page, type, index = -1) {
    const id = await (await page.waitForFunction(([wanted, at]) => [...document.querySelectorAll('#bfElementExplorer li.jstree-node')]
        .map((node) => node.id)
        .filter((nodeId) => window.BFQMApp.treeModel.getNodeType(window.BFQMApp.treeModel.find(nodeId)) === wanted)
        .at(at) || false, [type, index])).jsonValue();
    await page.locator(`[id="${id}"] > a`).click();
    await page.waitForFunction((wanted) => window.BFQMApp.treeModel.getNodeType(window.BFQMApp.selectedTreeElement) === wanted, type);
}

// The name is typed last: once a field is renamed, typing elsewhere in its panel raises
// an error in the editor, whatever its type.
async function addElement(page, type, label, name, settings = {}, cssClass = '') {
    await selectNode(page, 'section');
    await page.locator('#bfNewElementButton').click();
    await selectNode(page, 'element');
    await page.locator('#bfElementTypeButton').click();
    await page.locator(`#bfElementTypeList .bfng-type-icon--bfElementType${type}`).first().click();
    await page.fill('#bfElementLabel', label);
    for (const [field, value] of Object.entries(settings)) {
        await page.fill(field, value);
    }
    if (cssClass) {
        await expect(page.locator('#bfElementTypeSeparatorCssClass')).toBeHidden();
        await page.locator('#fragment-2-tab').click();
        await page.fill('#bfElementTypeSeparatorCssClass', cssClass);
        await page.locator('#fragment-1-tab').click();
    }
    await page.fill('#bfElementName', name);
}

const SETTINGS = {
    '#bfElementTypeSeparatorBorderWidth': '3',
    '#bfElementTypeSeparatorBorderColor': '#336699',
    '#bfElementTypeSeparatorMarginTop': '24',
    '#bfElementTypeSeparatorMarginBottom': '12',
    '#bfElementTypeSeparatorMarginLeft': '200',
    '#bfElementTypeSeparatorMarginRight': '8',
    '#bfElementTypeSeparatorText': 'Your details',
};

// One run per renderer.
for (const rendering of ['classic', 'bootstrap', 'onepage']) {
    test(`a separator is set, kept and drawn, and stores nothing (${rendering})`, async ({ page, browser }) => {
        const errors = [];
        page.on('pageerror', (error) => errors.push(error.message));
        await page.route('**/plg_system_guidedtours/**', (route) => route.abort());
        await page.goto(ADMIN);
        await loginAsAdmin(page);
        const declineStatistics = page.getByRole('button', { name: 'No', exact: true });
        if (await declineStatistics.isVisible()) {
            await declineStatistics.click();
        }

        await page.goto(`${ADMIN}?option=com_breezingformsng&task=quickmode.display&form=0`);
        await ready(page);
        const name = `separator${rendering}${Date.now()}`;
        await page.fill('#bfFormTitle', name);
        await page.fill('#bfFormName', name);
        await page.locator('#bfNewPageButton').click();
        await selectNode(page, 'page');
        await page.locator('#bfNewSectionButton').click();

        await addElement(page, 'Text', 'First name', 'firstname');
        // The plain line keeps every default.
        await addElement(page, 'Separator', 'Plain line', 'plainline');
        await addElement(page, 'Separator', 'Titled line', 'titledline', SETTINGS, 'my-line');
        await expect(page.locator('#bfElementValidationRequiredSet')).toBeHidden();
        await addElement(page, 'Text', 'City', 'city');

        await selectNode(page, 'root');
        await page.locator('main [data-bs-toggle="tab"]:visible', { hasText: 'Advanced' }).first().click();
        await page.locator('#bfThemeChoice').selectOption(rendering === 'classic' ? 'classic:vcmb_j6' : 'bootstrap:');
        if (rendering === 'onepage') {
            await page.evaluate(() => document.getElementById('bfThemeBootstrapModeYes').click());
        }

        const reloaded = page.waitForEvent('load', { timeout: 45000 });
        await page.locator('joomla-toolbar-button[task="save"] button').click();
        await reloaded;
        await ready(page);
        const formId = Number(new URL(page.url()).searchParams.get('form'));
        expect(formId).toBeGreaterThan(0);

        // Elements in tree order: first name, plain line, titled line, city.
        await selectNode(page, 'element', 2);
        for (const [field, value] of Object.entries(SETTINGS)) {
            await expect(page.locator(field)).toHaveValue(value);
        }
        await expect(page.locator('#bfElementLabel')).toHaveValue('Titled line');
        await expect(page.locator('#bfElementName')).toHaveValue('titledline');
        await page.screenshot({ path: `test-results/separator-editor-${rendering}.png`, fullPage: true });
        await page.locator('#fragment-2-tab').click();
        await expect(page.locator('#bfElementTypeSeparatorCssClass')).toBeVisible();
        await expect(page.locator('#bfElementTypeSeparatorCssClass')).toHaveValue('my-line');
        // The tab fades in.
        await expect(page.locator('.tab-pane.active:has(#bfElementAdvanced)')).toHaveCSS('opacity', '1');
        await page.screenshot({ path: `test-results/separator-advanced-${rendering}.png`, fullPage: true });
        await page.locator('#fragment-1-tab').click();
        expect(errors).toEqual([]);

        const guest = await browser.newContext({ viewport: { width: 1280, height: 720 } });
        try {
            const visitor = await guest.newPage();
            const failures = [];
            visitor.on('pageerror', (error) => failures.push(error.message));
            visitor.on('dialog', (dialog) => dialog.accept());
            await visitor.goto(`index.php?option=com_breezingformsng&ff_form=${formId}`);

            const lines = visitor.getByRole('separator').and(visitor.locator('.bfSeparator'));
            await expect(lines).toHaveCount(2);
            await expect(lines.nth(0)).toBeVisible();
            await expect(lines.nth(0).locator('.bfSeparatorLine')).toHaveCSS('border-top-width', '1px');
            await expect(lines.nth(1)).toContainText('Your details');
            await expect(lines.nth(1).locator('.bfSeparatorLine').first()).toHaveCSS('border-top-color', 'rgb(51, 102, 153)');
            await expect(visitor.getByText('Plain line')).toHaveCount(0);
            await expect(visitor.getByText('Titled line')).toHaveCount(0);
            const width = () => lines.nth(0).locator('.bfSeparatorLine').evaluate((line) => line.getBoundingClientRect().width);
            expect(await width()).toBeGreaterThan(200);
            // The whole row, not only the column of the fields.
            expect(await lines.nth(0).evaluate((line) => line.getBoundingClientRect().width
                / line.parentElement.getBoundingClientRect().width)).toBeGreaterThan(0.95);
            await expect(lines.nth(1)).toHaveClass('bfSeparator my-line');
            await expect(lines.nth(1)).toHaveCSS('margin-top', '24px');
            await expect(lines.nth(1)).toHaveCSS('margin-bottom', '12px');
            await visitor.screenshot({ path: `test-results/separator-light-${rendering}.png`, fullPage: true });

            // A class of the form builder wins over the settings, without !important.
            const custom = await visitor.addStyleTag({ content: `
                .my-line { margin-top: 40px; }
                .my-line .bfSeparatorLine { border-top-style: dashed; border-top-color: rgb(200, 0, 0); }
            ` });
            await expect(lines.nth(1)).toHaveCSS('margin-top', '40px');
            await expect(lines.nth(1)).toHaveCSS('margin-bottom', '12px');
            const titled = lines.nth(1).locator('.bfSeparatorLine').first();
            await expect(titled).toHaveCSS('border-top-style', 'dashed');
            await expect(titled).toHaveCSS('border-top-color', 'rgb(200, 0, 0)');
            await expect(titled).toHaveCSS('border-top-width', '3px');
            await custom.evaluate((style) => style.remove());

            // The test site template has no dark mode: its colours are turned dark here. A line
            // without a colour of its own has to follow the text.
            await visitor.addStyleTag({ content: `
                html, body, body .card, body .container-component, body main, body .bfQuickMode, body .bfPage,
                body .bfQuickMode fieldset, body .bfQuickMode section { background: #16181d !important; color: #e6e8ec !important; }
            ` });
            await expect(lines.nth(0).locator('.bfSeparatorLine')).toHaveCSS('border-top-color', 'rgb(230, 232, 236)');
            await visitor.screenshot({ path: `test-results/separator-dark-${rendering}.png`, fullPage: true });

            await visitor.setViewportSize({ width: 375, height: 812 });
            expect(await visitor.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth)).toBe(true);
            expect(await width()).toBeGreaterThan(100);
            await visitor.screenshot({ path: `test-results/separator-phone-${rendering}.png`, fullPage: true });

            await visitor.getByRole('textbox', { name: /first name/i }).fill('Ada');
            const sending = visitor.waitForRequest((request) => request.method() === 'POST');
            await visitor.locator('#bfSubmitButton, .bfSubmitButton').first().click();
            const posted = (await sending).postData() ?? '';
            expect(posted).not.toContain('titledline');
            expect(posted).not.toContain('plainline');
            await expect.poll(() => Number(db('records-count', String(formId)))).toBe(1);
            const stored = db('form-values', String(formId));
            expect(stored).toContain('Ada');
            expect(stored).not.toContain('titledline');
            expect(stored).not.toContain('plainline');
            expect(stored).not.toContain('Your details');
            expect(failures).toEqual([]);
        } finally {
            await guest.close();
        }

        // A copy of a separator keeps its settings, under a name of its own.
        const separators = () => page.evaluate(() => window.BFQMApp.treeModel.getElements()
            .map((node) => node.properties)
            .filter((properties) => properties.text === 'Your details')
            .map(({ borderWidth, borderColor, marginTop, marginBottom, marginLeft, marginRight, bfName }) => ({
                settings: [borderWidth, borderColor, marginTop, marginBottom, marginLeft, marginRight].join(), bfName,
            })));
        const menu = async (type, index, label) => {
            await selectNode(page, type, index);
            await page.locator('#bfElementExplorer a.jstree-clicked').click({ button: 'right' });
            await page.locator('.vakata-context a', { hasText: label }).click();
        };
        await menu('element', 2, 'Copy');
        await menu('section', -1, 'Paste');
        await expect.poll(async () => (await separators()).length).toBe(2);
        const [original, copy] = await separators();
        expect(copy.settings).toBe(original.settings);
        expect(copy.bfName).not.toBe(original.bfName);
    });
}
