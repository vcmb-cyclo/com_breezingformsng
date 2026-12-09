import { test, expect } from '@playwright/test';
import { loginAsAdmin } from './login.mjs';

test.use({ viewport: { width: 1536, height: 760 }, deviceScaleFactor: 1.25, hasTouch: true });

const HINT = 'We only use it to reply to you';

async function openAdmin(page) {
    await page.route('**/plg_system_guidedtours/**', (route) => route.abort());
    await page.goto('administrator/index.php');
    await loginAsAdmin(page);
    const declineStatistics = page.getByRole('button', { name: 'No', exact: true });
    if (await declineStatistics.isVisible()) {
        await declineStatistics.click();
    }
}

async function createFormWithHint(page, type = 'Text') {
    await page.goto('administrator/index.php?option=com_breezingformsng&task=quickmode.display&form=0');
    await page.waitForFunction(() => window.BFQMApp?.selectedTreeElement);
    const stamp = Date.now();
    await page.locator('#bfFormName').fill(`HelpJourney${stamp}`);
    await page.locator('#bfFormTitle').fill(`Help journey ${stamp}`);
    await page.locator('#bfNewPageButton').click();
    await page.locator('#bfQuickModeRoot > a').click();
    const select = async (type) => {
        const node = await page.waitForFunction((wanted) => [...document.querySelectorAll('#bfElementExplorer li.jstree-node')]
            .map((item) => item.id)
            .find((id) => window.BFQMApp.treeModel.getNodeType(window.BFQMApp.treeModel.find(id)) === wanted), type);
        await page.locator(`[id="${await node.jsonValue()}"] > a`).click();
    };
    await select('page');
    await page.locator('#bfNewElementButton').click();
    await select('element');
    if (type !== 'Text') {
        // The type list is drawn as a panel: the select behind it is set directly.
        await page.evaluate((wanted) => window.jQuery('#bfElementType').val(`bfElementType${wanted}`).trigger('change'), type);
    }
    await page.locator(`#bfElementType${type}Hint`).fill(HINT);
    await page.locator('#bfElementLabel').fill('Email');
    await save(page);
}

async function save(page) {
    const reloaded = page.waitForEvent('load', { timeout: 60000 });
    await page.locator('joomla-toolbar-button[task="save"] button').click();
    await reloaded;
    await page.waitForURL(/[?&]form=[1-9]\d*/);
    await page.waitForFunction(() => window.BFQMApp?.selectedTreeElement);
    // A setting changed before the editor knows its saved state would leave Save disabled.
    await expect(page.locator('[data-bfng-baseline="ready"]')).toHaveCount(1, { timeout: 20000 });
}

// What a finger touches: the mark the theme shows, or the text of the label when there is none.
async function touchTarget(button) {
    return await button.evaluate((node) => node.classList.contains('bfng-help--unseen'))
        ? button.locator('xpath=following-sibling::bfng-name[1]')
        : button;
}

// Opens by focus, closes with Escape, opens by Enter, then opens and closes by tapping.
async function checkHelp(page, button, text) {
    const target = await touchTarget(button);
    const bubble = page.locator('.tooltip.show');
    await button.focus();
    await expect(bubble).toContainText(text);
    await expect(button).toHaveAttribute('aria-expanded', 'true');
    await page.keyboard.press('Escape');
    await expect(bubble).toHaveCount(0);
    await page.keyboard.press('Enter');
    await expect(bubble).toContainText(text);
    await page.keyboard.press('Escape');
    await button.blur();
    await expect(bubble).toHaveCount(0);
    await target.tap();
    await expect(bubble).toContainText(text);
    await target.tap();
    await expect(bubble).toHaveCount(0);
}

test('every help of the form editor opens by keyboard and by touch', async ({ page }) => {
    test.setTimeout(240000);
    await openAdmin(page);
    await createFormWithHint(page);

    // Every label with a help text got its button.
    await expect.poll(() => page.locator('#bfQuickModeWrapper .bfng-help').count()).toBeGreaterThan(100);
    expect(await page.evaluate(() => [...document.querySelectorAll('#bfQuickModeWrapper label[title], [data-bfng-help]')]
        .filter((label) => !label.querySelector(':scope > .bfng-help'))
        .filter((label) => label.title.trim().toLowerCase() !== label.textContent.replace(/\s+/g, ' ').trim().toLowerCase())
        .map((label) => label.outerHTML.slice(0, 200)))).toEqual([]);

    const openShown = async (state) => {
        const buttons = page.locator('.bfng-help:visible');
        const count = await buttons.count();
        expect(count, state).toBeGreaterThan(0);
        // The state is read on the button itself: when a bubble closes, the pointer may rest on another label.
        for (let index = 0; index < count; index++) {
            const button = buttons.nth(index);
            const expanded = (value, step) => expect(button, `${state} ${index} ${step}`).toHaveAttribute('aria-expanded', value);
            await button.focus();
            await expanded('true', 'focus');
            await expect(page.locator('.tooltip.show'), `${state} ${index} one bubble`).toHaveCount(1);
            await button.blur();
            await expanded('false', 'blur');
            const target = await touchTarget(button);
            await target.tap();
            await expanded('true', 'tap');
            await target.tap();
            await expanded('false', 'second tap');
        }
    };

    // The editor has no mark of its own: no label is moved or widened by the button.
    const boxes = () => page.evaluate(() => [...document.querySelectorAll('#bfQuickModeWrapper :is(label, [data-bfng-help])')]
        .map((node) => node.getBoundingClientRect())
        .map((box) => [box.x, box.y, box.width, box.height].map(Math.round).join(' ')));
    await expect(page.locator('#bfQuickModeWrapper .bfng-help:not(.bfng-help--unseen)')).toHaveCount(0);
    const withButtons = await boxes();
    const style = await page.addStyleTag({ content: 'button.bfng-help.bfng-help--unseen[type="button"][aria-expanded] { display: none !important; }' });
    expect(await boxes()).toEqual(withButtons);
    await style.evaluate((node) => node.remove());
    // Reached by the keyboard, the help frames the text of its label.
    await page.locator('label[for="bfFormTitle"] .bfng-help').focus();
    await page.keyboard.press('Shift+Tab');
    await page.keyboard.press('Tab');
    await expect(page.locator('label[for="bfFormTitle"] bfng-name')).toHaveCSS('outline-style', 'solid');
    await page.screenshot({ path: 'test-results/field-help-editor-focus.png' });
    await page.locator('label[for="bfFormTitle"] .bfng-help').blur();

    await openShown('form properties');
    await page.locator('main [data-bs-toggle="tab"]:visible', { hasText: 'Advanced' }).first().click();
    await openShown('form advanced');
    await page.locator('main [data-bs-toggle="tab"]:visible', { hasText: 'Options' }).first().click();
    await openShown('form options');

    await page.locator('main [data-bs-toggle="tab"]:visible', { hasText: 'Properties' }).first().click();
    const name = page.locator('label[for="bfFormName"] .bfng-help');
    await checkHelp(page, name, /\S/);
    await expect(page.locator('#bfFormName')).toHaveAccessibleName(/^(?!Help).+/);
});

for (const [engine, choose] of Object.entries({
    bootstrap: async (page) => page.locator('#bfThemeChoice').selectOption('bootstrap:'),
    onepage: async (page) => {
        await page.locator('#bfThemeChoice').selectOption('bootstrap:');
        // The radio is drawn as a switch: the input itself is hidden.
        await page.evaluate(() => document.getElementById('bfThemeBootstrapModeYes').click());
    },
    // Named: the order of the theme folders differs from one server to another.
    classic: async (page) => page.locator('#bfThemeChoice').selectOption('classic:glossy_blue'),
})) {
    test(`the help of a field opens by keyboard and by touch on the site, ${engine}`, async ({ page }) => {
        await openAdmin(page);
        await createFormWithHint(page);
        await page.locator('main [data-bs-toggle="tab"]:visible', { hasText: 'Advanced' }).first().click();
        await choose(page);
        // A new form already uses the Bootstrap theme: there is nothing to save.
        if (engine !== 'bootstrap') {
            await save(page);
        }
        const id = new URL(page.url()).searchParams.get('form');

        const problems = [];
        page.on('pageerror', (error) => problems.push(error.message));
        await page.setViewportSize({ width: 375, height: 760 });
        await page.goto(`index.php?option=com_breezingformsng&view=form&ff_form=${id}`);
        const button = page.getByRole('button', { name: 'Help: Email' });
        await expect(button).toBeVisible();
        // The mark of the theme stays as large as it was: the button adds nothing around it.
        expect(await button.evaluate((node) => {
            const mark = node.firstElementChild.getBoundingClientRect();
            const box = node.getBoundingClientRect();

            return Math.abs(box.width - mark.width);
        })).toBeLessThanOrEqual(1);
        await checkHelp(page, button, HINT);
        await expect(page.getByRole('textbox', { name: 'Email', exact: true })).toHaveAccessibleDescription(new RegExp(HINT));
        await (await touchTarget(button)).tap();
        await expect(page.locator('.tooltip.show')).toBeVisible();
        await page.screenshot({ path: `test-results/field-help-${engine}-375.png` });
        expect(problems).toEqual([]);
    });
}

test('the help of a group of radio buttons opens from its legend, and the group keeps its name', async ({ page }) => {
    await openAdmin(page);
    await createFormWithHint(page, 'RadioGroup');
    const id = new URL(page.url()).searchParams.get('form');
    await page.goto(`index.php?option=com_breezingformsng&view=form&ff_form=${id}`);
    await checkHelp(page, page.getByRole('button', { name: 'Help: Email' }), HINT);
    const group = page.getByRole('group', { name: 'Email', exact: true });
    await expect(group).toHaveAccessibleDescription(new RegExp(HINT));
});

test('a classic theme that writes the help under the field keeps the field named', async ({ page }) => {
    await openAdmin(page);
    await createFormWithHint(page);
    await page.locator('main [data-bs-toggle="tab"]:visible', { hasText: 'Advanced' }).first().click();
    await page.locator('#bfThemeChoice').selectOption('classic:vcmb_j6');
    await save(page);
    const id = new URL(page.url()).searchParams.get('form');

    await page.goto(`index.php?option=com_breezingformsng&view=form&ff_form=${id}`);
    await expect(page.locator('.bfHint', { hasText: HINT })).toBeVisible();
    await expect(page.getByRole('textbox', { name: 'Email', exact: true })).toHaveAccessibleDescription(new RegExp(HINT));
});
