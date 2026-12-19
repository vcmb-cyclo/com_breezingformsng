import { readFileSync } from 'node:fs';
import { test, expect } from '@playwright/test';

const read = path => readFileSync(new URL('../../' + path, import.meta.url), 'utf8');
for (const width of [1260, 1490, 390]) {
    test(`form script and piece indicators at ${width}px`, async ({ page }, testInfo) => {
        const errors = [];
        page.on('pageerror', error => errors.push(error.message));
        await page.setViewportSize({ width, height: 620 });
        await page.route('http://form-indicators.test/**', route => {
            const name = new URL(route.request().url()).pathname;
            if (name === '/editor-api.js') {
                return route.fulfill({ contentType: 'text/javascript', body: 'export const JoomlaEditor={get:id=>window.editors?.[id] || null};' });
            }
            if (name === '/indicators.js' || name === '/history.js') {
                return route.fulfill({ contentType: 'text/javascript', body: read('media/com_breezingformsng/js/admin/quickmode-' + (name === '/history.js' ? 'history' : 'modification-indicators') + '.js') });
            }
            return route.fulfill({ contentType: 'text/html', body: `<!doctype html>
                <script type="importmap">{"imports":{"com_breezingformsng.quickmode-history":"/history.js","editor-api":"/editor-api.js"}}</script>
                <body class="bfng"><div id="bfElementExplorer"><a id="root" class="jstree-anchor" href="#">Form</a></div>
                <button>Scripts <span id="bfFormScriptBadge" class="bfng-tab-count"></span></button>
                <button>Pieces <span id="bfFormPieceBadge" class="bfng-tab-count"></span></button>
                <button>Emails <span id="email-count">9</span></button>
                <div id="bfOptionsFieldsWrap">${['script1', 'script2', 'piece1', 'piece2', 'piece3', 'piece4'].map(slot => `<fieldset>${[0, 1, 2].map(value => `<input type="radio" name="${slot}cond" value="${value}" ${value === 0 ? 'checked' : ''}>`).join('')}<textarea name="${slot}code"></textarea></fieldset>`).join('')}</div>
                <script type="module">
                import {installQuickmodeModificationIndicators} from '/indicators.js';
                window.BFQMConfig={debugMode:false}; window.Joomla={Text:{_:key=>key}};
                const node={properties:{}}; const app=window.app={getNodeClass:()=> 'bfQuickModeRootClass'};
                installQuickmodeModificationIndicators(app,{});
                app.refreshModificationIndicators=()=>app.refreshFormBadges();
                window.update=(slot,condition,code)=>{
                    if(slot){document.querySelector('[name="'+slot+'cond"][value="'+condition+'"]').checked=true;document.querySelector('[name="'+slot+'code"]').value=code;}
                    app.refreshFormBadges();app.syncTreeMarks(document.querySelector('#root'),node);
                }; window.update();
                </script>` });
        });
        await page.goto('http://form-indicators.test/');
        await page.waitForFunction(() => window.update);
        for (const sheet of ['bfng-tokens.css', 'bfng-admin.css', 'admin.css']) {
            await page.addStyleTag({ path: 'media/com_breezingformsng/css/' + sheet });
        }
        for (const slot of ['script1', 'script2', 'piece1', 'piece2', 'piece3', 'piece4']) {
            const letter = slot.startsWith('piece') ? 'P' : 'S';
            const badge = page.locator(letter === 'P' ? '#bfFormPieceBadge' : '#bfFormScriptBadge');
            await page.evaluate(slot => window.update(slot, 2, 'active custom'), slot);
            await expect(badge).toHaveText(letter);
            await page.evaluate(slot => window.update(slot, 1, 'retained custom'), slot);
            await expect(badge).toHaveText(letter + '!');
            await expect(badge).toHaveAttribute('title', /LIBRARY_(PIECE_)?ACTIVE.*CUSTOM_INACTIVE/);
            await expect(badge).toHaveCSS('color', 'rgb(255, 255, 255)');
            await expect(page.locator('#root .bfng-tree-mark')).toHaveCount(0);
            await page.evaluate(slot => window.update(slot, 0, 'retained custom'), slot);
            await expect(badge).toHaveText(letter + '!');
            await page.evaluate(slot => window.update(slot, 0, '  '), slot);
            await expect(badge).toBeHidden();
        }
        await page.evaluate(() => { window.update('script1', 1, ''); window.update('piece4', 1, 'old'); window.BFQMConfig.debugMode=true; window.update(); });
        await expect(page.locator('#root .bfng-tree-mark')).toHaveText(['S', 'P!']);
        await page.locator('#bfFormPieceBadge').hover();
        await page.locator('#bfFormPieceBadge').locator('..').focus();
        expect(await page.locator('#bfFormPieceBadge').locator('..').evaluate(el => getComputedStyle(el, '::after').content)).toContain('CUSTOM_INACTIVE');
        await page.screenshot({ path: testInfo.outputPath('form-indicators-light.png') });
        await page.evaluate(() => document.documentElement.setAttribute('data-bs-theme', 'dark'));
        await expect(page.locator('#bfFormPieceBadge')).toHaveCSS('background-color', 'rgb(192, 86, 0)');
        await expect(page.locator('#email-count')).toHaveText('9');
        await page.screenshot({ path: testInfo.outputPath('form-indicators-dark.png') });
        await page.evaluate(() => {
            const field=document.querySelector('[name="script1code"]'); field.id='live-code';
            window.editors={'live-code':{getValue:()=> 'editor-only hidden code'}};
        });
        await expect(page.locator('#bfFormScriptBadge')).toHaveText('S!');
        await page.evaluate(() => {
            window.editors={}; document.querySelector('#bfOptionsFieldsWrap').remove();
            window.BFQMConfig.formIndicators={script2cond:1,script2code:'saved hidden',piece3cond:2,piece3code:'active'};
            window.update();
        });
        await expect(page.locator('#bfFormScriptBadge')).toHaveText('S!');
        await expect(page.locator('#bfFormPieceBadge')).toHaveText('P');
        expect(errors).toEqual([]);
    });
}
