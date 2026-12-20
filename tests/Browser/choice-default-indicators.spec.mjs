import { test, expect } from '@playwright/test';
import { readFileSync } from 'node:fs';

const read = file => readFileSync(`media/com_breezingformsng/js/admin/${file}.js`, 'utf8');
const history = read('quickmode-history').replaceAll('export function ', 'function ');
const indicators = read('quickmode-modification-indicators').replace(/^import .*;\r?\n/gm, '').replace('export function ', 'function ');
const properties = read('quickmode-app-properties').replace(/^import .*;\r?\n/gm, '');
const controller = read('quickmode-tree-controller');
const listeners = controller.slice(controller.indexOf("    JQuery(document.forms.bfForm).on('input'"), controller.indexOf("    JQuery('#bfUndoButton').on('click'"));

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
