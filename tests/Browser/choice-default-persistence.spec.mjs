import { test, expect } from '@playwright/test';
import { readFileSync } from 'node:fs';

const source = readFileSync('media/com_breezingformsng/js/admin/quickmode-app-properties.js', 'utf8')
    .replace("import { JoomlaEditor } from 'editor-api';", 'const JoomlaEditor = {};');

for (const type of ['RadioGroup', 'CheckboxGroup', 'Select']) {
    test(`choice default survives editor save and reload for ${type}`, async ({ page }) => {
        await page.route('**/plg_system_guidedtours/**', (route) => route.abort());
        await page.setContent('<main></main>');
        await page.evaluate(() => {
            window.BFQMConfig = { lang: '-fr-FR' };
            // A small DOM adapter exercises the production property handlers;
            // unrelated editor controls remain present and saveable as inputs.
            window.JQuery = (selector) => {
                if (typeof selector !== 'string') {
                    return { on() {} };
                }
                let element = document.querySelector(selector);
                if (!element) {
                    element = document.createElement('textarea');
                    element.id = selector.slice(1);
                    document.querySelector('main').append(element);
                }
                return {
                    on() { return this; },
                    val(value) {
                        if (!arguments.length) { return element.value; }
                        element.value = value ?? '';
                        return this;
                    },
                    prop(name, value) {
                        if (arguments.length === 1) { return Boolean(element[name]); }
                        element[name] = value;
                        return this;
                    },
                };
            };
        });
        await page.addScriptTag({ content: source });
        const result = await page.evaluate((kind) => {
            const app = {};
            window.BFQM.installPropertyHandlers(app);
            const initial = { bfName: 'Civilite', label: 'Civilité', group: '1;A;A\n0;B;B',
                list: '1;A;A\n0;B;B', wrap: true, multiple: true, readonly: true,
                choiceDefaultValue: '<?php return profile(); ?>' };
            app[`populate${kind}Properties`](initial);
            const item = {};
            app[`save${kind}Properties`]({}, item);
            const stored = JSON.parse(JSON.stringify(item.properties));
            document.querySelector('main').replaceChildren();
            app[`populate${kind}Properties`](stored);
            return { stored, visible: document.querySelector(`#bfElementType${kind}DefaultValue`).value };
        }, type);
        expect(result.visible).toBe('<?php return profile(); ?>');
        expect(result.stored.choiceDefaultValue).toBe(result.visible);
        expect(result.stored[type === 'Select' ? 'list' : 'group']).toBe('1;A;A\n0;B;B');
        expect(result.stored.readonly).toBe(true);
        expect(result.stored[type === 'Select' ? 'multiple' : 'wrap']).toBe(true);
    });
}
