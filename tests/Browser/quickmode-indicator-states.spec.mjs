import { readFileSync } from 'node:fs';
import { test, expect } from '@playwright/test';

const root = new URL('../../', import.meta.url);
const read = path => readFileSync(new URL(path, root), 'utf8');

for (const viewport of [{ width: 1280, height: 600 }, { width: 1536, height: 744 }, { width: 390, height: 700 }]) {
    test(`indicator states and hidden custom code at ${viewport.width}px`, async ({ page }, testInfo) => {
        const errors = [];
        page.on('pageerror', error => errors.push(error.message));
        await page.setViewportSize(viewport);
        await page.route('http://indicators.test/**', route => {
            const name = new URL(route.request().url()).pathname;
            if (name === '/editor-api.js') {
                return route.fulfill({ contentType: 'text/javascript', body: 'export const JoomlaEditor={get:()=>null};' });
            }
            const scripts = {
                '/indicators.js': 'media/com_breezingformsng/js/admin/quickmode-modification-indicators.js',
                '/history.js': 'media/com_breezingformsng/js/admin/quickmode-history.js',
            };
            return scripts[name] ? route.fulfill({ contentType: 'text/javascript', body: read(scripts[name]) })
                : route.fulfill({ contentType: 'text/html', body: `<!doctype html>
                <script type="importmap">{"imports":{"com_breezingformsng.quickmode-history":"/history.js","editor-api":"/editor-api.js"}}</script>
                <body class="bfng"><div id="bfElementExplorer"><a id="tree" class="jstree-anchor" href="#">Element</a></div>
                <button>Validation <span id="bfValidationBadge" class="bfng-tab-count"></span></button>
                <button>Scripts <span id="bfScriptBadge" class="bfng-tab-count"></span></button>
                <button>Advanced <span id="bfStorageBadge" class="bfng-tab-count"></span></button>
                <script type="module">
                import {installQuickmodeModificationIndicators} from '/indicators.js';
                window.BFQMConfig = {debugMode: false};
                window.Joomla = {Text: {_: key => key}};
                const node = {properties: {}};
                const app = window.app = {selectedTreeElement:node, getNodeClass:()=> 'bfQuickModeElementClass'};
                installQuickmodeModificationIndicators(app, {});
                app.refreshModificationIndicators=()=>{app.refreshScriptBadge();app.refreshValidationBadge();app.refreshStorageBadge();};
                window.update = properties => {
                    node.properties = properties;
                    app.refreshScriptBadge(); app.refreshValidationBadge(); app.refreshStorageBadge();
                    app.syncTreeMarks(document.querySelector('#tree'),node);
                };
                window.update({});
                </script>` });
        });
        await page.goto('http://indicators.test/');
        await page.waitForFunction(() => window.update);
        for (const sheet of ['bfng-tokens.css', 'bfng-admin.css', 'admin.css']) {
            await page.addStyleTag({ path: 'media/com_breezingformsng/css/' + sheet });
        }
        await expect(page.locator('#bfScriptBadge')).toBeHidden();
        await expect(page.locator('#bfValidationBadge')).toBeHidden();
        await page.evaluate(() => window.update({ initCondition: 1, initCode: 'old()', validationCondition: 1, validationCode: 'oldValidation()', logging: true }));
        await expect(page.locator('#bfScriptBadge')).toHaveText('S!');
        await expect(page.locator('#bfValidationBadge')).toHaveText('V!');
        await expect(page.locator('#bfScriptBadge')).toHaveClass(/bfng-indicator-warning/);
        await expect(page.locator('#tree .bfng-tree-mark')).toHaveCount(0);
        expect(errors).toEqual([]);
        await page.evaluate(() => { window.BFQMConfig.debugMode = true; window.update(window.app.selectedTreeElement.properties); });
        await expect(page.locator('#tree .bfng-tree-mark')).toHaveText(['V!', 'S!']);
        await expect(page.locator('#bfStorageBadge')).toBeHidden();
        for (const selector of ['#bfScriptBadge', '#bfValidationBadge', '#tree .bfng-tree-mark--script', '#tree .bfng-tree-mark--validation']) {
            await expect(page.locator(selector)).toHaveCSS('background-color', 'rgb(192, 86, 0)');
            await expect(page.locator(selector)).toHaveCSS('color', 'rgb(255, 255, 255)');
            await expect(page.locator(selector)).toHaveCSS('font-weight', '400');
        }
        await expect(page.locator('#tree .bfng-tree-mark--storage')).toHaveCount(0);
        await expect(page.locator('#tree .bfng-tree-mark--script')).toHaveAttribute('title', /LIBRARY_ACTIVE.*CUSTOM_INACTIVE/);
        await page.locator('#tree').focus();
        await expect(page.locator('#tree')).toBeFocused();
        await expect(page.locator('#tree')).toHaveAttribute('data-bf-indicator-tooltip', /CUSTOM_INACTIVE/);
        expect(await page.locator('#tree').evaluate(el => getComputedStyle(el, '::after').content)).toContain('CUSTOM_INACTIVE');
        await page.screenshot({ path: testInfo.outputPath('indicators-keyboard-light.png') });
        await page.locator('#bfScriptBadge').hover();
        await expect(page.locator('#bfScriptBadge')).toHaveAttribute('title', /CUSTOM_INACTIVE/);
        await page.evaluate(() => document.documentElement.setAttribute('data-bs-theme', 'dark'));
        await expect(page.locator('#bfScriptBadge')).toBeVisible();
        await expect(page.locator('#bfScriptBadge')).toHaveCSS('background-color', 'rgb(192, 86, 0)');
        await page.locator('#bfScriptBadge').locator('..').focus();
        expect(await page.locator('#bfScriptBadge').locator('..').evaluate(el => getComputedStyle(el, '::after').content)).toContain('CUSTOM_INACTIVE');
        await page.screenshot({ path: testInfo.outputPath('indicators-keyboard-dark.png') });
        await page.evaluate(() => window.update({ initCondition: 2, initCode: 'active()', required: true, logging: false }));
        await expect(page.locator('#bfScriptBadge')).toHaveText('S');
        await expect(page.locator('#bfValidationBadge')).toHaveText('V');
        await expect(page.locator('#bfScriptBadge')).not.toHaveClass(/bfng-indicator-warning/);
        await expect(page.locator('#tree .bfng-tree-mark--storage')).toHaveText('L!');
        await expect(page.locator('#bfStorageBadge')).toHaveText('L!');
        for (const selector of ['#tree .bfng-tree-mark--storage', '#bfStorageBadge']) {
            await expect(page.locator(selector)).toHaveCSS('background-color', 'rgb(192, 86, 0)');
            await expect(page.locator(selector)).toHaveCSS('text-decoration-line', 'none');
            await expect(page.locator(selector)).toHaveClass(/bfng-indicator-warning/);
            await expect(page.locator(selector)).toHaveAttribute('aria-label', /STORAGE_INACTIVE/);
        }
        await expect(page.locator('#tree .bfng-tree-mark--validation')).toHaveCSS('background-color', 'rgb(79, 184, 136)');
        await expect(page.locator('#tree .bfng-tree-mark--script')).toHaveCSS('background-color', 'rgb(110, 168, 226)');
        await page.evaluate(() => document.documentElement.setAttribute('data-bs-theme', 'light'));
        await expect(page.locator('#tree .bfng-tree-mark--validation')).toHaveCSS('background-color', 'rgb(31, 122, 82)');
        await expect(page.locator('#tree .bfng-tree-mark--script')).toHaveCSS('background-color', 'rgb(47, 112, 185)');
        await expect(page.locator('#tree .bfng-tree-mark--storage')).toHaveCSS('background-color', 'rgb(192, 86, 0)');
        await page.evaluate(() => {
            const explorer = document.querySelector('#bfElementExplorer');
            for (const [title, properties, marker] of [
                ['Active script and stored value', { initCondition: 1, logging: true }, 'bfng-tree-modified'],
                ['Retained inactive script', { initCondition: 0, initCode: 'old()', logging: true }, 'bfng-tree-modified-parent'],
            ]) {
                const row = document.createElement('a');
                row.className = 'jstree-anchor ' + marker;
                row.textContent = title;
                row.style.display = 'table';
                explorer.append(row);
                window.app.syncTreeMarks(row, { properties });
            }
        });
        await page.screenshot({ path: testInfo.outputPath('indicators-mixed-states-light.png') });
        await page.evaluate(() => { window.BFQMConfig.debugMode = false; window.update(window.app.selectedTreeElement.properties); });
        await expect(page.locator('#tree .bfng-tree-mark')).toHaveCount(0);
        await expect(page.locator('#bfStorageBadge')).toBeHidden();
        await expect(page.locator('#tree')).toHaveAttribute('data-bf-indicator-tooltip', '');
        await expect(page.locator('#tree')).toHaveAttribute('title', '');
        await page.locator('#tree').focus();
        expect(await page.locator('#tree').evaluate(el => getComputedStyle(el, '::after').display)).toBe('none');
        await page.evaluate(() => window.update({ initCondition: 0, initCode: '   ', validationCode: '' }));
        await expect(page.locator('#bfScriptBadge')).toBeHidden();
        await expect(page.locator('#tree .bfng-tree-mark')).toHaveCount(0);
    });
}
