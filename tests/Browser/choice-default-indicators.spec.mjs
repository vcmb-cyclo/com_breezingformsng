import { test, expect } from '@playwright/test';
import { readFileSync } from 'node:fs';

const read = file => readFileSync(`media/com_breezingformsng/js/admin/${file}.js`, 'utf8');
const history = read('quickmode-history').replaceAll('export function ', 'function ');
const indicators = read('quickmode-modification-indicators').replace(/^import .*;\r?\n/gm, '').replace('export function ', 'function ');
const properties = read('quickmode-app-properties').replace(/^import .*;\r?\n/gm, '');
const controller = read('quickmode-tree-controller');
const listeners = controller.slice(controller.indexOf("    JQuery(document.forms.bfForm).on('input'"), controller.indexOf("    JQuery('#bfUndoButton').on('click'"));

test('the element value shows the selected function after reload and keeps custom PHP intact', async ({ page }) => {
    await page.route('**/plg_system_guidedtours/**', (route) => route.abort());
    await page.setContent(`<label for="bfElementTypeRadioGroupDefaultValue">Value</label>
        <div class="bfng-user-value-control">
            <span class="bfng-type-select bfng-user-value-picker">
                <select id="bfUserValue-bfElementTypeRadioGroupDefaultValue" data-bfng-type-panel data-bfng-type-user-values
                    data-bfng-user-value-target="#bfElementTypeRadioGroupDefaultValue" data-bfng-user-value-raw
                    data-cancel-label="Cancel" data-clear-label="Empty" data-prompt-label="Custom value" data-reset-label="Reset"
                    data-confirm-label="Save &amp; Close" title="Choose a function" aria-label="Value">
                    <option value="">Empty – Choose a value</option>
                    <optgroup label="PHP Pieces" data-bfng-user-functions>
                        <option value="piece.gn_get_vcmb_nom">VCMB surname</option>
                    </optgroup>
                </select>
            </span>
            <label class="bfng-value-custom" hidden><input type="checkbox" data-bfng-value-custom>Custom</label>
            <input id="bfElementTypeRadioGroupDefaultValue" type="text">
        </div>`);
    await page.addStyleTag({ path: 'media/com_breezingformsng/css/bfng-admin.css' });
    await page.addScriptTag({ path: 'node_modules/jquery/dist/jquery.min.js' });
    await page.addScriptTag({ content: `window.JQuery=jQuery; window.BFQMConfig={lang:''}; window.Joomla={Text:{_:key=>key}}; const JoomlaEditor={get:()=>null}; ${properties}` });
    await page.addScriptTag({ path: 'media/com_breezingformsng/js/admin/quickmode-type-menu.js' });
    await page.evaluate(() => window.BFQM.installPropertyHandlers(window.fixtureApp = {}));
    const button = page.locator('.bfng-type-menu__button');
    const field = page.locator('#bfElementTypeRadioGroupDefaultValue');
    const custom = page.getByRole('checkbox');
    const expression = '<?php return UserValueResolver::current("piece.gn_get_vcmb_nom", true); ?>';
    await expect(button).toHaveText('Empty – Choose a value');
    await button.click();
    await page.locator('.bfng-type-panel__search').fill('gn_get_vcmb_nom');
    await page.getByRole('option').click();
    await expect(field).toHaveValue('');
    await expect(page.getByRole('option')).toHaveAttribute('aria-selected', 'true');
    const save = page.getByRole('button', { name: 'Save & Close' });
    await save.click();
    await expect(page.getByRole('dialog')).toBeHidden();
    await expect(button).toBeFocused();
    await expect(button).toHaveText('gn_get_vcmb_nom — VCMB surname');
    await expect(field).toBeHidden();
    await custom.check();
    await expect(field).toHaveValue(expression);
    await expect(field).toBeFocused();
    const populate = (value) => page.evaluate((choiceDefaultValue) => {
        window.fixtureApp.populateRadioGroupProperties({ choiceDefaultValue });
    }, value);
    await populate('fixed');
    await expect(field).toBeVisible();
    await expect(field).toHaveValue('fixed');
    await populate(expression);
    await expect(custom).not.toBeChecked();
    await expect(button).toContainText('gn_get_vcmb_nom');
    const embedded = expression.replace('return ', 'return "prefix" . ');
    await populate(embedded);
    await expect(custom).toBeChecked();
    await expect(field).toHaveValue(embedded);
    await custom.uncheck();
    await expect(field).toBeHidden();
    await expect(field).toHaveValue('');
    await expect(button).toHaveText('Empty – Choose a value');
    await custom.check();
    await expect(field).toHaveValue('');
    await field.fill(embedded);
    await expect(button).toHaveText('Custom value');
    await button.click();
    await page.keyboard.press('Enter');
    await expect(field).toHaveValue(embedded);
    await expect(save).toBeDisabled();
    await page.getByRole('option', { name: 'Empty', exact: true }).click();
    await page.getByRole('button', { name: 'Cancel' }).click();
    await expect(field).toHaveValue(embedded);
    await button.click();
    await page.getByRole('button', { name: 'Reset' }).click();
    await expect(page.getByRole('dialog')).toBeHidden();
    await expect(field).toHaveValue('');
    await populate(expression);
    await button.click();
    await page.getByRole('option', { name: 'Empty', exact: true }).click();
    await save.click();
    await expect(field).toHaveValue('');
    await expect(custom).not.toBeChecked();
    await expect(button).toHaveText('Empty – Choose a value');
});

for (const kind of ['RadioGroup', 'CheckboxGroup', 'Select']) {
    test(`manual and picker defaults update count and yellow indicator: ${kind}`, async ({ page }) => {
        const errors = [];
        page.on('pageerror', error => errors.push(error.message));
        await page.setContent(`<form name="bfForm"><div id="bfQuickModeRight"><div class="bfProperties"><div class="bfng-field"><input id="bfElementType${kind}DefaultValue"><select data-bfng-user-value-target="#bfElementType${kind}DefaultValue"><option value="">Choose</option><option value="custom:1">Field</option></select></div></div></div></form>`);
        await page.addScriptTag({ path: 'node_modules/jquery/dist/jquery.min.js' });
        await page.addScriptTag({ content: `window.JQuery=jQuery; JQuery.fn.jstree=()=>null; window.BFQMConfig={lang:''}; window.Joomla={Text:{_:key=>key}}; const JoomlaEditor={get:()=>null}; ${history}\n${indicators}\n${properties}` });
        await page.evaluate(({ kind, listeners }) => {
            const node = { attributes: { id: 'choice' }, properties: { choiceDefaultValue: '' } };
            const app = window.fixtureApp = { dataObject: node, selectedTreeElement: node,
                getNodeClass: () => 'bfQuickModeElementClass',
                saveSelectedElementProperties() { this[`save${kind}Properties`](node.properties, node); } };
            app.history = window.createQuickmodeHistory(app);
            window.installQuickmodeModificationIndicators(app, app.history);
            window.BFQM.installPropertyHandlers(app);
            app.saveSelectedElementProperties = () => app[`save${kind}Properties`](node.properties, node);
            app.refreshModificationIndicators = () => {};
            // Populate all unrelated property fields before establishing the baseline.
            app[`populate${kind}Properties`](node.properties);
            app.history.initialize();
            app.rememberPropertyBaseline();
            Function('appScope', 'history', listeners)(app, app.history);
        }, { kind, listeners });
        const field = page.locator(`#bfElementType${kind}DefaultValue`);
        await field.fill('B');
        await field.blur();
        await expect(field.locator('..')).toHaveClass(/bfng-field-modified/);
        expect(errors).toEqual([]);
        expect(await page.evaluate(() => window.fixtureApp.history.getChangeCount())).toBe(1);
        await page.locator('select').selectOption('custom:1');
        await expect(field).toHaveValue('<?php return UserValueResolver::current("custom:1"); ?>');
        expect(await page.evaluate(() => window.fixtureApp.history.getChangeCount())).toBe(2);
        await expect(field.locator('..')).toHaveClass(/bfng-field-modified/);
        expect(await page.evaluate(() => window.fixtureApp.dataObject.properties.choiceDefaultValue)).toContain('custom:1');
    });
}
