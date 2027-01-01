import { test, expect } from '@playwright/test';
import { readFileSync } from 'node:fs';

for (const width of [1260,1490,700,390]) for (const theme of ['light','dark']) {
    test(`release banner ${width} ${theme}`, async ({page}) => {
        await page.setViewportSize({width,height:764});
        const tiles = ['Version|6.1.5-RC8|Production','Created|19 December 2026|','Authors|Gilles Vanden Broeck + BreezingForms|Copyright 2026','License|GNU/GPL v2 or later|License details'].map(v => {
            const [label,value,sub] = v.split('|');
            return `<div class="bf-about-version-tile"><span class="bf-about-version-icon">${label}</span><p class="bf-about-version-value">${value}</p><span class="bf-about-version-sub">${sub}</span></div>`;
        }).join('');
        await page.setContent(`<html data-bs-theme="${theme}"><style>*{box-sizing:border-box}body{margin:16px;font:16px Arial;--bs-border-color:#aaa}.collapse:not(.show){display:none}[data-bs-theme=dark]{background:#222;color:#eee;--bs-body-bg:#333}.card{border:1px solid #ccc}</style><div class="bf-about-top"><div class="bf-about-intro"><div class="bf-about-intro-media" style="width:150px;height:110px">Logo</div><div class="bf-about-intro-content"><p>BreezingForms-NG</p><div class="bf-about-intro-links"><a>VCMB</a><a>GitHub</a></div></div></div><div class="card bf-about-version-accordion"><div class="bf-about-version-header"><button aria-expanded="false" aria-controls="bf-about-version-collapse">Version 6.1.5-RC8</button><span class="bf-about-platform-badges"><span class="bf-about-platform-badge">Joomla 6</span><span class="bf-about-platform-badge">PHP 8.4</span></span></div></div><div id="bf-about-version-collapse" class="collapse"><div class="bf-about-version-accordion-body"><div class="bf-about-version-card"><div class="bf-about-version-grid">${tiles}</div></div></div></div></div></html>`);
        await page.addStyleTag({path:'media/com_breezingformsng/css/dashboard.css'});
        await page.addStyleTag({content:':root{--bs-body-bg:#fff;--bs-emphasis-color:#222;--bs-secondary-color:#555}[data-bs-theme="dark"]{--bs-body-bg:#292d32;--bs-emphasis-color:#eee;--bs-secondary-color:#bbb}'});
        await page.locator('button').evaluate(n => n.onclick = () => {n.setAttribute('aria-expanded',n.getAttribute('aria-expanded') === 'false' ? 'true' : 'false');document.querySelector('.collapse').classList.toggle('show');});
        await page.locator('button').focus();
        await page.keyboard.press('Enter');
        await expect(page.locator('button')).toHaveAttribute('aria-expanded','true');
        const boxes = await page.locator('.bf-about-version-tile').evaluateAll(ns => ns.map(n => {const b=n.getBoundingClientRect();return {y:b.y,w:b.width,h:b.height};}));
        if (width >= 1000) {
            expect(new Set(boxes.map(b=>b.y)).size).toBe(1);
            expect(Math.max(...boxes.map(b=>b.w))-Math.min(...boxes.map(b=>b.w))).toBeLessThan(1);
            expect(Math.max(...boxes.map(b=>b.h))-Math.min(...boxes.map(b=>b.h))).toBeLessThan(1);
        }
        const headerBottom = await page.locator('.bf-about-intro').evaluate(n=>n.getBoundingClientRect().bottom);
        expect(boxes[0].y).toBeGreaterThan(headerBottom);
        expect(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth)).toBe(true);
        await page.screenshot({path:`build/banner-${width}-${theme}.png`,fullPage:true});
        await page.keyboard.press('Enter');
        await expect(page.locator('#bf-about-version-collapse')).toBeHidden();
    });
}

// Layout fixture: real tile definitions, translations and production CSS; Joomla chrome,
// permissions and POST actions are deliberately outside this isolated geometry test.
const source = readFileSync('administrator/components/com_breezingformsng/tmpl/dashboard/tools.php', 'utf8');
for (const language of ['fr-FR','en-GB']) {
const ini = readFileSync(`administrator/components/com_breezingformsng/language/${language}/com_breezingformsng.ini`, 'utf8');
const strings = Object.fromEntries([...ini.matchAll(/^([A-Z0-9_]+)="(.*)"\r?$/gm)].map(m => [m[1], m[2]]));
const groups = ['maintenance', 'package', 'development', 'information', 'utility'];
const names = ['maintenance', 'packages', 'development', 'information', 'utilities'];
const tile = (title, desc) => `<a class="bf-tile"><span class="bf-tile__icon">◆</span><span class="bf-tile__title">${strings[title] || title}</span><span class="bf-tile__desc">${strings[desc] || desc}</span></a>`;
const sections = groups.map((group, i) => {
    const block = source.split(`$${group}Tiles = [`)[1].split('\n];')[0];
    const cards = block.trim().split(/\n {4}(?=\['id' =>)/).map(entry => {
        const title = entry.match(/'(?:title|label)' => '([^']+)'/)[1];
        const desc = entry.match(/'desc' => '([^']+)'/)[1];
        const card = tile(title, desc);
        if (group !== 'development') return card;
        const id = entry.match(/'id' => '([^']+)'/)[1];
        const addLabel = entry.match(/'add' => \[[^\n]*'label' => '([^']+)'/)[1];
        return `<div class="bf-tile-wrap">${card}<a id="${id}-add" class="bf-tile-add" href="#" title="${strings[addLabel]}" aria-label="${strings[addLabel]}"><span class="fa-solid fa-plus" aria-hidden="true"></span></a></div>`;
    });
    if (group === 'information') cards.push(tile('Libraries', 'Runtime libraries used by BreezingForms NG.'));
    return `<section class="card" id="bf-tools-${names[i]}"><div class="card-body"><h2>${names[i]}</h2><div class="bf-tiles">${cards.join('')}</div></div></section>`;
}).join('');
for (const fontSize of [16,18]) for (const [width, height] of [[1260,620],[1490,764],[390,764]]) for (const theme of ['light','dark']) {
    test(`dashboard geometry ${language} ${width} ${theme} font ${fontSize}`, async ({ page }) => {
        await page.setViewportSize({width,height});
        await page.setContent(`<html data-bs-theme="${theme}"><style>*{box-sizing:border-box}body{margin:16px;font:16px Arial;--template-bg-light:#fff;--body-color:#222;--secondary-color:#666;--border-color:#ccc;--border-radius:4px;--template-link-hover-color:#1760a0}.card{border:1px solid #ccc}.card-body{padding:16px}h2{font-size:20px;margin:0 0 16px}.row{gap:16px}</style><div class="row g-3"><div class="col-lg-6">${sections}</div></div></html>`);
        await page.addStyleTag({content:`html{font-size:${fontSize}px}body{font-size:${fontSize}px}`});
        for (const file of ['dashboard.css','admin/mcp-status.css']) await page.addStyleTag({path:`media/com_breezingformsng/css/${file}`});
        await expect(page.locator('#bf-tools-development .bf-tile__title')).toHaveText([
            strings.COM_BREEZINGFORMSNG_TOOLS_TILE_SCRIPTS,
            strings.COM_BREEZINGFORMSNG_TOOLS_TILE_PIECES,
            strings.COM_BREEZINGFORMSNG_INTEGRATOR,
        ]);
        for (const [id, label] of [
            ['scripts', 'COM_BREEZINGFORMSNG_MENUS_NEW_SCRIPT'],
            ['pieces', 'COM_BREEZINGFORMSNG_MENUS_NEW_PIECE'],
            ['integrator', 'COM_BREEZINGFORMSNG_MENUS_NEW_INTEGRATION'],
        ]) {
            const add = page.locator(`#bf-tools-${id}-add`);
            await expect(add).toBeVisible();
            await expect(add).toHaveAccessibleName(strings[label]);
            const buttonBox = await add.boundingBox();
            const titleBox = await add.locator('..').locator('.bf-tile__title').boundingBox();
            expect(titleBox.x + titleBox.width).toBeLessThanOrEqual(buttonBox.x);
        }
        const sizes = await page.locator('.bf-tile').evaluateAll(nodes => nodes.map(n => ({w:n.getBoundingClientRect().width,h:n.getBoundingClientRect().height,y:n.getBoundingClientRect().top,overflow:n.scrollHeight > n.clientHeight})));
        expect(sizes).toHaveLength(15);
        // Maintenance has its own grid of up to four columns.
        const widths = await page.locator('section:not(#bf-tools-maintenance) .bf-tile').evaluateAll(nodes => nodes.map(n => n.getBoundingClientRect().width));
        expect(Math.max(...widths)-Math.min(...widths)).toBeLessThan(1);
        const maintenanceWidths = await page.locator('#bf-tools-maintenance .bf-tile').evaluateAll(nodes => nodes.map(n => n.getBoundingClientRect().width));
        expect(Math.max(...maintenanceWidths)-Math.min(...maintenanceWidths)).toBeLessThan(1);
        for (const row of Map.groupBy(sizes, s => Math.round(s.y)).values()) expect(Math.max(...row.map(s=>s.h))-Math.min(...row.map(s=>s.h))).toBeLessThan(1);
        if (width >= 1260) {
            const maintenance = await page.locator('#bf-tools-maintenance .bf-tile').evaluateAll(nodes => nodes.map(n => Math.round(n.getBoundingClientRect().top)));
            expect(maintenance).toHaveLength(5);
            expect(new Set(maintenance.slice(0, 4)).size).toBe(1);
            expect(maintenance[4]).toBeGreaterThan(maintenance[0]);
        }
        expect(Math.max(...sizes.map(s=>s.h))).toBeLessThan(fontSize * 12);
        expect(await page.locator(".bf-tile").first().evaluate(n=>getComputedStyle(n).minHeight)).toBe("auto");
        expect(sizes.some(s=>s.overflow)).toBe(false);
        expect(await page.evaluate(()=>document.documentElement.scrollWidth <= innerWidth)).toBe(true);
        await page.screenshot({path:`build/dashboard-${language}-${width}-${theme}-${fontSize}.png`,fullPage:true});
    });
}
}
