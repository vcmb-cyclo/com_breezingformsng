import { test, expect } from '@playwright/test';
import { loginAsAdmin } from './login.mjs';

test.use({ viewport: { width: 1536, height: 760 }, deviceScaleFactor: 1.25 });

// Tabs through what the editor shows and returns the controls whose keyboard focus leaves no mark.
async function tabThrough(page) {
    await page.evaluate(() => {
        document.activeElement?.blur();
        window.bfShadows = new Map([...document.querySelectorAll('main *')]
            .map((element) => [element, getComputedStyle(element).boxShadow]));
        const main = document.querySelector('main');
        main.setAttribute('tabindex', '-1');
        main.focus();
        main.removeAttribute('tabindex');
    });
    const reached = new Set();
    const unmarked = [];
    for (let step = 0; step < 300; step++) {
        await page.keyboard.press('Tab');
        const control = await page.evaluate(() => {
            const element = document.activeElement;
            if (!element?.closest('main')) {
                return null;
            }
            const style = getComputedStyle(element);
            const name = element.tagName.toLowerCase() + (element.id ? `#${element.id}` : `.${element.className}`);
            // Frames draw their own focus; the picker button of a date or time field has the browser's ring.
            const native = element.tagName === 'IFRAME'
                || (['date', 'time'].includes(element.type) && !element.matches(':focus'));
            const outline = style.outlineStyle !== 'none' && parseFloat(style.outlineWidth) > 0;
            const shadow = style.boxShadow !== 'none' && style.boxShadow !== window.bfShadows.get(element);
            return { name, marked: native || outline || shadow };
        });
        if (!control || (reached.has(control.name) && control.name === [...reached][0])) {
            break;
        }
        reached.add(control.name);
        if (!control.marked) {
            unmarked.push(control.name);
        }
    }
    return { reached: reached.size, unmarked };
}

for (const theme of ['light', 'dark']) {
    test(`every control of the editor shows the keyboard focus, ${theme} theme`, async ({ page }) => {
        await page.route('**/plg_system_guidedtours/**', (route) => route.abort());
        await page.goto('administrator/index.php');
        await loginAsAdmin(page);
        const declineStatistics = page.getByRole('button', { name: 'No', exact: true });
        if (await declineStatistics.isVisible()) {
            await declineStatistics.click();
        }
        await page.goto('administrator/index.php?option=com_breezingformsng&task=quickmode.display&form=0');
        await page.waitForFunction(() => window.BFQMApp?.selectedTreeElement);
        const stamp = `${theme}${Date.now()}`;
        await page.locator('#bfFormName').fill(`FocusJourney${stamp}`);
        await page.locator('#bfFormTitle').fill(`Focus journey ${stamp}`);
        await page.locator('joomla-toolbar-button[task="save"] button').click();
        await page.waitForURL(/[?&]form=[1-9]\d*/);
        await page.waitForFunction(() => window.BFQMApp?.selectedTreeElement);
        await page.evaluate((wanted) => {
            document.documentElement.dataset.bsTheme = wanted;
            document.documentElement.dataset.colorScheme = wanted;
        }, theme);

        const check = async (state) => {
            const result = await tabThrough(page);
            expect(result.reached, state).toBeGreaterThan(3);
            expect(result.unmarked, state).toEqual([]);
        };
        const select = async (type) => {
            const node = await page.waitForFunction((wanted) => [...document.querySelectorAll('#bfElementExplorer li.jstree-node')]
                .map((item) => item.id)
                .find((id) => window.BFQMApp.treeModel.getNodeType(window.BFQMApp.treeModel.find(id)) === wanted), type);
            await page.locator(`[id="${await node.jsonValue()}"] > a`).click();
        };

        await check('form properties');
        await page.locator('main [data-bs-toggle="tab"]:visible', { hasText: 'Advanced' }).first().click();
        await check('form Advanced');
        await page.locator('#tab-general:visible, #fragment-3-tab:visible').click();
        await check('form options');
        const optionTabs = '#menutab [data-bfng-option-tab]:visible, #bfOptionsFieldsWrap [data-bs-toggle="tab"]:visible';
        for (const pane of await page.locator(optionTabs).all()) {
            await pane.click();
            await check(`options ${await pane.innerText()}`);
        }
        await page.locator('main [data-bs-toggle="tab"]:visible', { hasText: 'Properties' }).first().click();

        await page.locator('#bfNewPageButton').click();
        await page.locator('#bfQuickModeRoot > a').click();
        await select('page');
        await check('page properties');
        await page.locator('#bfNewSectionButton').click();
        await select('section');
        await check('section properties');
        await page.locator('#bfNewElementButton').click();
        await select('element');
        await check('element properties');
        await page.locator('main [data-bs-toggle="tab"]:visible', { hasText: 'Advanced' }).first().click();
        await check('element advanced');
    });
}
