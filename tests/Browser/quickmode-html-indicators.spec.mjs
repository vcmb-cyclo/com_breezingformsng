import { readFileSync } from 'node:fs';
import { test, expect } from '@playwright/test';

const root = new URL('../../', import.meta.url);
const file = path => readFileSync(new URL(path, root), 'utf8');
const importMap = JSON.stringify({ imports: {
    'com_breezingformsng.quickmode-history': '/history.js',
    'editor-api': '/editor-api.js',
} });

for (const [type, key, suffix] of [
    ['page', 'pageIntro', ''],
    ['page', 'pageIntro_translationfr-FR', '_translationfr-FR'],
    ['section', 'description', ''],
    ['section', 'description_translationfr-FR', '_translationfr-FR'],
]) {
    test(`saving ${key} through the modal bridge marks Edit and reverting clears it`, async ({ page }) => {
        const scripts = {
            '/jquery.js': file('node_modules/jquery/dist/jquery.min.js'),
            '/history.js': file('media/com_breezingformsng/js/admin/quickmode-history.js'),
            '/indicators.js': file('media/com_breezingformsng/js/admin/quickmode-modification-indicators.js'),
            '/editor.js': file('media/com_breezingformsng/js/admin/quickmode-editor.js'),
            '/editor-api.js': 'export const JoomlaEditor = { get: () => window.fixtureEditor };',
        };
        await page.route('http://html-editor.test/**', async route => {
            const path = new URL(route.request().url()).pathname;
            if (scripts[path]) {
                await route.fulfill({ contentType: 'text/javascript', body: scripts[path] });
                return;
            }
            if (path === '/editor') {
                await route.fulfill({ contentType: 'text/html', body: `<!doctype html>
                    <script type="importmap">${importMap}</script>
                    <form class="bfng-html-editor" onsubmit="return false">
                        <textarea id="fixture-source"></textarea>
                        <input type="submit" disabled value="Save" onclick="return saveText()">
                    </form>
                    <script>
                        window.Joomla = {getOptions: () => ({langSuffix: ${JSON.stringify(suffix)}})};
                        window.fixtureEditor = {
                            getType: () => 'tinymce',
                            getRawInstance: () => ({initialized: true}),
                            getValue: () => document.getElementById('fixture-source').value,
                            setValue: value => { document.getElementById('fixture-source').value = value.trim(); }
                        };
                    </script><script type="module" src="/editor.js"></script>` });
                return;
            }
            await route.fulfill({ contentType: 'text/html', body: `<!doctype html>
                <script type="importmap">${importMap}</script><script src="/jquery.js"></script>
                <div id="bfQuickModeWrapper" class="bfng"><div id="bfQuickModeRight">
                    <div class="bfng-field"><a id="edit-html" class="btn btn-outline-primary bfng-page-edit"
                        data-bf-html-property="${key}" href="#editor">Edit</a></div>
                </div></div><div id="bfElementExplorer"></div>
                <script type="module">
                    import {createQuickmodeHistory} from '/history.js';
                    import {installQuickmodeModificationIndicators} from '/indicators.js';
                    window.JQuery = window.jQuery;
                    JQuery.fn.jstree = () => null;
                    const selected = {attributes: {id: 'node1'}, properties: {type: '${type}', ${JSON.stringify(key)}: ${JSON.stringify('<p>Saved</p>\n')}}};
                    const app = window.BFQMApp = {dataObject: selected, selectedTreeElement: selected,
                        getNodeClass: () => '${type === 'page' ? 'bfQuickModePageClass' : 'bfQuickModeSectionClass'}',
                        savePageProperties() {}, saveSectionProperties() {},
                        populatePageProperties() {}, populateSectionProperties() {}};
                    app.history = createQuickmodeHistory(app);
                    installQuickmodeModificationIndicators(app, app.history);
                    app.history.initialize();
                    window.fixtureReady = true;
                </script>` });
        });
        await page.goto('http://html-editor.test/');
        await page.waitForFunction(() => window.fixtureReady);
        await page.addStyleTag({ path: 'media/com_breezingformsng/css/bfng-admin.css' });
        await page.evaluate(() => {
            const frame = document.createElement('iframe');
            frame.id = 'editor';
            frame.src = '/editor';
            document.body.append(frame);
        });
        const editor = page.frameLocator('#editor');
        const save = editor.getByRole('button', { name: 'Save', exact: true });
        const source = editor.locator('#fixture-source');
        await expect(save).toBeEnabled();
        const link = page.locator('#edit-html');
        await expect(source).toHaveValue('<p>Saved</p>');
        await save.click();
        await expect(link).not.toHaveClass(/bfng-field-modified/);
        expect(await page.evaluate(property => window.BFQMApp.selectedTreeElement.properties[property], key)).toBe('<p>Saved</p>\n');
        await source.fill('<p>Edited</p>');
        await save.click();
        await expect(link).toHaveClass(/bfng-field-modified/);
        await expect(link).toHaveCSS('background-color', 'rgb(255, 242, 0)');
        expect(await page.evaluate(() => window.BFQMApp.history.index)).toBe(1);
        await source.fill('<p>Saved</p>');
        await save.click();
        await expect(link).not.toHaveClass(/bfng-field-modified/);
        await source.fill('<p>Saved again</p>');
        await save.click();
        await expect(link).toHaveClass(/bfng-field-modified/);
        await page.evaluate(() => window.BFQMApp.history.initialize());
        await expect(link).not.toHaveClass(/bfng-field-modified/);
    });
}
