import { test, expect } from '@playwright/test';

const option = (value, label, keywords = '') => `<option value="${value}" class="bfng-type-icon--${value}"
    data-keywords="${keywords}">${label}</option>`;
const MARKUP = `<!doctype html><html><head><meta charset="utf-8"></head><body><div id="bfQuickModeWrapper">
    <label for="bfElementType">Type</label>
    <span class="bfng-type-select" id="bfElementTypeIcon">
        <select id="bfElementType" data-bfng-type-panel data-search-label="Search a type" data-recent-label="Recent"
            data-empty-label="No type found." data-close-label="Close the type list">
            <option value="" disabled selected>Choose</option>
            <optgroup label="Input">${option('text', 'Text', 'mail name')}${option('phone', 'Phone')}${option('date', 'Date')}</optgroup>
            <optgroup label="Choice">${option('radio', 'Radio group', 'single choice')}${option('select', 'Select')}</optgroup>
            <optgroup label="Payment">${option('stripe', 'Stripe', 'card cb')}</optgroup>
            <optgroup label="Actions">${option('submit', 'Submit button')}${option('summary', 'Récapitulatif')}</optgroup>
        </select>
    </span></div></body></html>`;

const open = async (page, width = 1200) => {
    await page.setViewportSize({ width, height: 700 });
    await page.route('http://panel.test/', (route) => route.fulfill({ contentType: 'text/html; charset=utf-8', body: MARKUP }));
    await page.goto('http://panel.test/');
    await page.addStyleTag({ path: 'media/com_breezingformsng/css/field-type-icons.css' });
    await page.addStyleTag({ path: 'media/com_breezingformsng/css/bfng-admin.css' });
    await page.addScriptTag({ path: 'media/com_breezingformsng/js/admin/quickmode-type-menu.js' });
    await page.evaluate(() => {
        window.changes = [];
        document.getElementById('bfElementType').addEventListener('change', (event) => window.changes.push(event.target.value));
    });
};

const button = (page) => page.locator('#bfElementTypeButton');
const panel = (page) => page.locator('.bfng-type-panel');
const search = (page) => page.getByRole('combobox', { name: 'Search a type' });
const group = (page, name) => page.getByRole('group', { name });
const active = (page) => page.locator('.bfng-type-menu__option.is-active');

test('closes with the cross at the top right of the panel', async ({ page }) => {
    await open(page);
    await button(page).click();

    const cross = page.getByRole('button', { name: 'Close the type list' });
    await expect(cross).toBeVisible();
    const panelBox = await panel(page).boundingBox();
    const crossBox = await cross.boundingBox();
    expect(crossBox.x + crossBox.width).toBeGreaterThan(panelBox.x + panelBox.width - 40);
    expect(crossBox.y).toBeLessThan(panelBox.y + 40);

    await cross.click();
    await expect(panel(page)).toBeHidden();
    await expect(button(page)).toBeFocused();
    expect(await page.evaluate(() => window.changes)).toEqual([]);
});

test('shows Input and Choice beside the two separately headed stacked families', async ({ page }) => {
    await open(page);
    await button(page).click();

    await expect(panel(page)).toBeVisible();
    await expect(search(page)).toBeFocused();
    await expect(group(page, 'Input').getByRole('option')).toHaveText(['Text', 'Phone', 'Date']);
    await expect(page.getByRole('option', { name: 'Choose' })).toHaveCount(0);
    await expect(group(page, 'Recent')).toHaveCount(0);

    const tops = await Promise.all(['Input', 'Choice', 'Payment', 'Actions']
        .map(async (name) => Math.round((await group(page, name).boundingBox()).y)));
    expect(new Set(tops.slice(0, 3)).size).toBe(1);
    expect(tops[3]).toBeGreaterThan(tops[2]);
    expect(Math.round((await group(page, 'Payment').boundingBox()).x))
        .toBe(Math.round((await group(page, 'Actions').boundingBox()).x));
});

for (const display of [
    { width: 1280, height: 720, scale: 1.5 },
    { width: 1536, height: 864, scale: 1.25 },
]) {
test(`keeps thirteen input types visible at ${display.width}px and ${display.scale}×`, async ({ browser }) => {
    const context = await browser.newContext({ deviceScaleFactor: display.scale });
    const page = await context.newPage();
    await open(page, display.width);
    await page.setViewportSize({ width: display.width, height: display.height });
    await page.evaluate(() => {
        const family = document.querySelector('#bfElementType optgroup');
        for (let i = 4; i <= 13; i++) {
            family.appendChild(new Option('Input ' + i, 'input' + i));
        }
        localStorage.setItem('bfng-type-recent', JSON.stringify(['text', 'phone', 'date']));
    });
    await button(page).click();
    await expect(group(page, 'Recent').getByRole('option')).toHaveCount(3);
    await expect(group(page, 'Input').getByRole('option')).toHaveCount(13);
    const boxes = await group(page, 'Input').getByRole('option').evaluateAll((options) =>
        options.map((item) => ({ x: Math.round(item.getBoundingClientRect().x), bottom: item.getBoundingClientRect().bottom })));
    expect(new Set(boxes.map((box) => box.x)).size).toBe(2);
    expect(await panel(page).evaluate((element) => element.scrollHeight <= element.clientHeight)).toBe(true);
    const panelBox = await panel(page).boundingBox();
    expect(Math.max(...boxes.map((box) => box.bottom))).toBeLessThanOrEqual(panelBox.y + panelBox.height);
    await context.close();
});
}

test('stacks the columns and stays on a narrow screen', async ({ page }) => {
    await open(page, 375);
    await button(page).click();

    const box = await panel(page).boundingBox();
    expect(box.x).toBeGreaterThanOrEqual(0);
    expect(box.x + box.width).toBeLessThanOrEqual(375);
    expect(box.y + box.height).toBeLessThanOrEqual(700);
    expect((await group(page, 'Actions').boundingBox()).y).toBeGreaterThan((await group(page, 'Input').boundingBox()).y);
    await page.getByRole('option', { name: 'Submit button' }).click();
    await expect(button(page)).toHaveText('Submit button');
});

test('opens above the sticky Atum header while keeping search and keyboard usable', async ({ browser }) => {
    const context = await browser.newContext({ deviceScaleFactor: 1.5 });
    const page = await context.newPage();
    await open(page, 1280);
    await page.setViewportSize({ width: 1280, height: 720 });
    await page.addStyleTag({ content: `
        #atum-header { position: fixed; top: 0; left: 0; width: 100%; height: 180px; z-index: 19000; background: navy; }
        #bfQuickModeWrapper { position: sticky; top: 420px; margin-top: 420px; z-index: 1; }
    ` });
    await page.evaluate(() => {
        const header = document.createElement('header');
        header.id = 'atum-header';
        document.body.prepend(header);
        const family = document.querySelector('#bfElementType optgroup');
        for (let i = 4; i <= 13; i++) {
            family.appendChild(new Option('Input ' + i, 'input' + i));
        }
        localStorage.setItem('bfng-type-recent', JSON.stringify(['text', 'phone', 'date']));
    });
    await button(page).click();
    await expect(search(page)).toBeFocused();
    const box = await search(page).boundingBox();
    expect(box.y).toBeLessThan(180);
    expect(await page.evaluate(({ x, y }) => document.elementFromPoint(x, y)?.classList.contains('bfng-type-panel__search'), {
        x: box.x + 10, y: box.y + box.height / 2,
    })).toBe(true);
    await page.keyboard.press('ArrowDown');
    await expect(active(page)).toHaveText('Phone');
    await search(page).fill('stripe');
    await page.keyboard.press('Enter');
    await expect(button(page)).toHaveText('Stripe');
    await context.close();
});

test('searches names and synonyms, whatever the accents', async ({ page }) => {
    await open(page);
    await button(page).click();

    await search(page).fill('cb');
    await expect(page.getByRole('option')).toHaveText(['Stripe']);
    await expect(group(page, 'Input')).toHaveCount(0);
    await search(page).fill('recap');
    await expect(page.getByRole('option')).toHaveText(['Récapitulatif']);
    await search(page).fill('zzz');
    await expect(page.getByRole('option')).toHaveCount(0);
    await expect(page.getByText('No type found.')).toBeVisible();
    await page.keyboard.press('Enter');
    expect(await page.evaluate(() => window.changes)).toEqual([]);
});

test('works with the keyboard', async ({ page }) => {
    await open(page);
    await button(page).focus();
    await page.keyboard.press('ArrowDown');
    await expect(active(page)).toHaveText('Text');
    await page.keyboard.press('ArrowDown');
    await expect(active(page)).toHaveText('Phone');
    await page.keyboard.press('ArrowRight');
    await expect(active(page)).toHaveText('Select');
    await page.keyboard.press('ArrowLeft');
    await expect(active(page)).toHaveText('Phone');
    await expect(search(page)).toHaveAttribute('aria-activedescendant', await active(page).getAttribute('id'));
    await page.keyboard.press('Escape');
    await expect(panel(page)).toBeHidden();
    await expect(button(page)).toBeFocused();

    await page.keyboard.press('Enter');
    await page.keyboard.type('radio');
    await page.keyboard.press('Enter');
    await expect(button(page)).toBeFocused();
    await expect(button(page)).toHaveText('Radio group');
    expect(await page.evaluate(() => window.changes)).toEqual(['radio']);

    await page.keyboard.press('Enter');
    await page.keyboard.press('Tab');
    await expect(panel(page)).toBeHidden();
});

test('keeps the three last choices at hand', async ({ page }) => {
    await open(page);

    for (const name of ['Text', 'Phone', 'Stripe', 'Select', 'Phone']) {
        await button(page).click();
        await group(page, 'Input').or(group(page, 'Choice')).or(group(page, 'Payment'))
            .getByRole('option', { name, exact: true }).click();
    }

    await button(page).click();
    await expect(group(page, 'Recent').getByRole('option')).toHaveText(['Phone', 'Select', 'Stripe']);
    await search(page).fill('te');
    await expect(group(page, 'Recent')).toHaveCount(0);
});

test('marks the user value referenced by the PHP default in the enhanced selector', async ({ page }) => {
    await page.setContent(`<!doctype html><html><body>
        <input id="defaultValue" value="">
        <label for="userValues">Available values</label>
        <span class="bfng-type-select bfng-user-value-picker">
            <select id="userValues" data-bfng-type-panel data-bfng-type-user-values
                data-bfng-user-value-target="#defaultValue" data-current-value-label="Current default value"
                data-search-label="Search a value" data-recent-label="Recent" data-empty-label="None found">
                <option value="">Available values</option>
                <optgroup label="Custom fields" data-bfng-user-custom-fields>
                    <option value="field.civilite">Civilité</option>
                    <option value="field.ville">Ville</option>
                </optgroup>
            </select>
        </span>
    </body></html>`);
    await page.addStyleTag({ path: 'media/com_breezingformsng/css/bfng-admin.css' });
    await page.addScriptTag({ path: 'media/com_breezingformsng/js/admin/quickmode-type-menu.js' });
    await page.locator('#defaultValue').fill('<?php return \\Vcmb\\Component\\BreezingformsNG\\Site\\Service\\User\\UserValueResolver::current("field.civilite"); ?>');
    await page.locator('#userValuesButton').click();

    const current = page.locator('#userValuesPanel [role="option"][data-value="field.civilite"]');
    await expect(current).toHaveClass(/bfng-type-menu__option--current-user-value/);
    await expect(current).toHaveAttribute('aria-selected', 'true');
    await expect(current).toHaveAttribute('aria-label', 'Civilité — Current default value');
    await expect(page.locator('#userValuesPanel [role="option"][data-value="field.ville"]'))
        .not.toHaveClass(/bfng-type-menu__option--current-user-value/);

    await page.keyboard.press('Escape');
    await page.locator('#defaultValue').fill("<?php return UserValueResolver::current('field.ville'); ?>");
    await page.locator('#userValuesButton').click();
    const currentVille = page.locator('#userValuesPanel [role="option"][data-value="field.ville"]');
    await expect(currentVille).toHaveClass(/bfng-type-menu__option--current-user-value/);
    await expect(currentVille).toHaveAttribute('aria-label', 'Ville — Current default value');
    await expect(page.locator('#userValuesPanel [role="option"][data-value="field.civilite"]'))
        .not.toHaveClass(/bfng-type-menu__option--current-user-value/);
});

test('library functions of Available values take a column of their own, only when one is listed', async ({ page }) => {
    await page.setViewportSize({ width: 1280, height: 720 });
    await page.setContent(`<!doctype html><html><body>
        <span class="bfng-type-select bfng-user-value-picker">
            <select id="userValues" data-bfng-type-panel data-bfng-type-user-values data-search-label="Search a value">
                <option value="">Available values</option>
                <optgroup label="User information"><option value="user.name">Name</option></optgroup>
                <optgroup label="Functions" data-bfng-user-functions>
                    <option value="piece.gn_get_vcmb_club">VCMB -> Club</option>
                    <option value="piece.gn_get_vcmb_nom">VCMB -> NOM</option>
                </optgroup>
                <optgroup label="Custom fields" data-bfng-user-custom-fields>
                    <option value="field.civilite">Civilité</option>
                </optgroup>
            </select>
        </span>
    </body></html>`);
    await page.addStyleTag({ path: 'media/com_breezingformsng/css/bfng-admin.css' });
    await page.addScriptTag({ path: 'media/com_breezingformsng/js/admin/quickmode-type-menu.js' });
    await page.locator('#userValuesButton').click();

    const list = page.locator('#userValuesPanel .bfng-type-panel__list');
    const columns = list.locator(':scope > .bfng-type-panel__column');
    await expect(list).toHaveClass(/bfng-type-panel__list--with-functions/);
    await expect(columns).toHaveCount(2);
    await expect(columns.nth(1).locator('.bfng-type-menu__group')).toHaveText('Functions');
    await expect(columns.nth(0).getByText('Functions')).toHaveCount(0);

    // Side by side: the functions start at the top, to the right of the user values.
    const left = await columns.nth(0).boundingBox();
    const functions = await columns.nth(1).boundingBox();
    expect(functions.x).toBeGreaterThan(left.x + left.width - 1);
    expect(Math.abs(functions.y - left.y)).toBeLessThan(2);

    // A search without any function leaves the usual two columns.
    await page.locator('#userValuesPanel input').fill('Civil');
    await expect(list).not.toHaveClass(/bfng-type-panel__list--with-functions/);
    await expect(list.locator(':scope > .bfng-type-panel__column').getByText('Functions')).toHaveCount(0);
});

test('Value previews the choice before Save & Close and cancels with Escape', async ({ page }) => {
    await page.route('**/plg_system_guidedtours/**', (route) => route.abort());
    await page.setViewportSize({ width: 1280, height: 600 });
    await page.setContent(`<body style="height:1600px"><span class="bfng-type-select">
        <select id="userValues" data-bfng-type-panel data-bfng-type-user-values data-search-label="Search values"
            data-cancel-label="Cancel" data-clear-label="Empty" data-reset-label="Reset" data-confirm-label="Save &amp; Close">
        <option value="">Empty – Choose a value</option><optgroup label="User information">
        <option value="user.name">Name</option><option value="user.email">Email</option></optgroup></select></span>
        <button id="outside">Outside</button></body>`);
    await page.addStyleTag({ path: 'media/com_breezingformsng/css/bfng-admin.css' });
    await page.addScriptTag({ path: 'media/com_breezingformsng/js/admin/quickmode-type-menu.js' });
    const popup = page.locator('#userValuesPanel');
    await page.locator('#userValuesButton').click();
    await page.evaluate(() => window.scrollTo(0, 200));
    await expect(popup).toBeVisible();
    const nameOption = popup.locator('.bfng-type-panel__family [data-value="user.name"]');
    const emailOption = popup.locator('.bfng-type-panel__family [data-value="user.email"]');
    const save = popup.getByRole('button', { name: 'Save & Close' });
    await expect(popup.getByRole('button')).toHaveCount(3);
    await expect(save).toBeDisabled();
    await expect(nameOption).toHaveText('Name');
    await nameOption.click();
    await expect(nameOption).toHaveAttribute('aria-selected', 'true');
    await expect(nameOption).toHaveCSS('font-weight', '700');
    await expect(page.locator('#userValues')).toHaveValue('');
    await save.click();
    await expect(popup).toBeHidden();
    await expect(page.locator('#userValues')).toHaveValue('user.name');
    await page.locator('#userValuesButton').click();
    await emailOption.click();
    await expect(nameOption).toHaveAttribute('aria-selected', 'false');
    await expect(emailOption).toHaveAttribute('aria-selected', 'true');
    await page.keyboard.press('Tab');
    await expect(popup).toBeVisible();
    await page.keyboard.press('Escape');
    await expect(popup).toBeHidden();
    await page.locator('#userValuesButton').click();
    await expect(nameOption).toHaveAttribute('aria-selected', 'true');
    await popup.getByRole('combobox').fill('Email');
    await page.keyboard.press('Enter');
    await expect(popup).toBeHidden();
    await expect(page.locator('#userValues')).toHaveValue('user.email');
    await page.locator('#userValuesButton').click();
    await page.locator('#outside').click();
    await expect(popup).toBeHidden();
});

test('sets the fields of a field group back under its name', async ({ page }) => {
    await page.setContent(`<!doctype html><html><body><span class="bfng-type-select">
        <select id="userValues" data-bfng-type-panel data-bfng-type-user-values data-search-label="Search a value"
            data-recent-label="Recent" data-empty-label="None found">
            <option value="">Available values</option>
            <optgroup label="Custom fields" data-bfng-user-custom-fields>
                <option value="field.free">Free field</option>
                <option value="field.bike" data-bfng-subgroup="Rides" data-keywords="Rides">Bike</option>
                <option value="field.town" data-bfng-subgroup="Club" data-keywords="Club">Town</option>
                <option value="field.name" data-bfng-subgroup="Club" data-keywords="Club">Name</option>
            </optgroup>
        </select></span></body></html>`);
    await page.addStyleTag({ path: 'media/com_breezingformsng/css/bfng-admin.css' });
    await page.addScriptTag({ path: 'media/com_breezingformsng/js/admin/quickmode-type-menu.js' });
    await page.locator('#userValuesButton').click();

    const rows = page.locator('#userValuesPanel .bfng-type-panel__cols :is(.bfng-type-panel__subgroup, [role="option"])');
    await expect(rows).toHaveText(['Free field', 'Club', 'Name', 'Town', 'Rides', 'Bike']);
    const left = async (name) => (await page.locator(`#userValuesPanel [data-value="${name}"]`).boundingBox()).x;
    expect(await left('field.name')).toBeGreaterThan(await left('field.free'));

    // The keyboard goes through the fields only, and a group name finds its fields.
    await page.keyboard.press('ArrowDown');
    await expect(page.locator('#userValuesPanel .is-active')).toHaveText('Name');
    await page.keyboard.type('rides');
    await expect(rows).toHaveText(['Rides', 'Bike']);
});

test('fills custom columns to the usable height instead of cutting at twelve lines', async ({ page }) => {
    const group = (name, count) => Array.from({ length: count }, (_, index) =>
        `<option value="${name}.${index}" data-bfng-subgroup="${name}" data-keywords="${name}">${name} ${index}</option>`).join('');

    await page.setViewportSize({ width: 1200, height: 900 });
    await page.setContent(`<!doctype html><html><body><span class="bfng-type-select">
        <select id="userValues" data-bfng-type-panel data-bfng-type-user-values data-search-label="Search a value"
            data-recent-label="Recent" data-empty-label="None found">
            <option value="">Available values</option>
            <optgroup label="Custom fields" data-bfng-user-custom-fields>
                ${group('Alpha', 8)}${group('Beta', 2)}${group('Gamma', 14)}${group('Delta', 3)}
            </optgroup>
        </select></span></body></html>`);
    await page.addStyleTag({ path: 'media/com_breezingformsng/css/bfng-admin.css' });
    await page.addScriptTag({ path: 'media/com_breezingformsng/js/admin/quickmode-type-menu.js' });
    await page.locator('#userValuesButton').click();

    const columns = await page.locator('#userValuesPanel .bfng-type-panel__col').evaluateAll((nodes) => nodes.map((node) => ({
        lines: node.querySelectorAll('.bfng-type-panel__subgroup, [role="option"]').length,
        firstIsTitle: node.firstElementChild.firstElementChild.classList.contains('bfng-type-panel__subgroup'),
        lastIsTitle: node.lastElementChild.lastElementChild.classList.contains('bfng-type-panel__subgroup'),
        width: node.getBoundingClientRect().width,
    })));

    expect(columns.length).toBeGreaterThan(1);
    for (const column of columns) {
        expect(column.lines).toBeGreaterThan(0);
        expect(column.firstIsTitle).toBe(true);
        expect(column.lastIsTitle).toBe(false);
        expect(column.width).toBeGreaterThan(100);
    }
    expect(columns[0].lines).toBeGreaterThan(12);
    // 27 fields in all: every field is listed once, the long group repeating its own title.
    await expect(page.locator('#userValuesPanel [role="option"]')).toHaveCount(27);
});

for (const viewport of [{ width: 1280, height: 600 }, { width: 1536, height: 744 }, { width: 390, height: 700 }]) {
    for (const theme of ['light', 'dark']) {
        test(`dense custom groups ${viewport.width} ${theme}`, async ({ page }) => {
            await page.setViewportSize(viewport);
            const fields = (name, count) => Array.from({ length: count }, (_, index) =>
                `<option value="${name}.${index}" data-bfng-subgroup="${name}">${name} ${index}${index % 3 === 0 ? ' — Parent contact and postal address' : ''}</option>`).join('');
            const markup = `<html lang="fr" data-bs-theme="${theme}"><body><span class="bfng-type-select"><select id="userValues" data-bfng-type-panel data-bfng-type-user-values><option value="">Available values</option><optgroup label="User information"><option value="user.id">ID</option><option value="user.name">Name</option><option value="user.username">Login (username)</option><option value="user.email">Email</option></optgroup><optgroup label="User profile"><option value="profile.address1">Address</option><option value="profile.city">City</option><option value="profile.postal_code">Postal code</option><option value="profile.phone">Phone</option><option value="profile.dob">Birth date</option></optgroup><optgroup label="Date and time"><option value="date.datetime">Current date and time</option></optgroup><optgroup label="Custom fields" data-bfng-user-custom-fields>${fields('VCMB', 8)}${fields('Urgence', 2)}${fields('Jeune', 14)}${fields('Admin', 2)}</optgroup></select></span></body></html>`;
            await page.route('http://panel.test/', (route) => route.fulfill({ contentType: 'text/html; charset=utf-8', body: markup }));
            await page.goto('http://panel.test/');
            await page.evaluate(() => localStorage.setItem('bfng-type-recent', JSON.stringify(['VCMB.0', 'Jeune.4', 'Urgence.1'])));
            await page.addStyleTag({ path: 'media/com_breezingformsng/css/bfng-admin.css' });
            await page.addStyleTag({ content: `html { color-scheme: ${theme}; } body { font: 16px Arial; background: Canvas; color: CanvasText; }` });
            await page.addScriptTag({ path: 'media/com_breezingformsng/js/admin/quickmode-type-menu.js' });
            await page.locator('#userValuesButton').click();
            const blocks = page.locator('.bfng-type-panel__block');
            expect(await blocks.count()).toBeGreaterThan(3);
            for (const block of await blocks.all()) {
                expect(await block.locator('[role="option"]').count()).toBeGreaterThan(0);
                const heading = await block.locator('.bfng-type-panel__subgroup').boundingBox();
                const first = await block.locator('[role="option"]').first().boundingBox();
                expect(first.y - heading.y).toBeLessThan(80);
            }
            await expect(page.locator('.bfng-type-panel__cols [role="option"]')).toHaveCount(26);
            await expect(page.locator('.bfng-type-panel__column [role="option"]')).toHaveText([
                'ID', 'Name', 'Login (username)', 'Email', 'Address', 'City', 'Postal code', 'Phone', 'Birth date', 'Current date and time',
            ]);
            for (const key of ['user.username', 'profile.dob']) {
                expect(await page.locator(`.bfng-type-panel__column [data-value="${key}"]`)
                    .evaluate((node) => getComputedStyle(node, '::before').content)).not.toBe('none');
            }
            const packing = await page.locator('.bfng-type-panel__cols').evaluate((grid) => {
                const panel = grid.closest('.bfng-type-panel');
                const style = getComputedStyle(panel);
                return [...grid.children].map((column) => {
                    const fields = column.querySelectorAll('[role="option"]');
                    return {
                        count: fields.length,
                        lastBottom: fields[fields.length - 1].getBoundingClientRect().bottom,
                        firstHeight: fields[0].getBoundingClientRect().height,
                        bottomLimit: innerHeight - 8 - parseFloat(style.paddingBottom) - parseFloat(style.borderBottomWidth),
                    };
                });
            });
            if (viewport.width < 600) {
                expect(packing).toHaveLength(1);
            } else {
                expect(packing.length).toBeGreaterThan(1);
                for (let index = 0; index < packing.length - 1; index++) {
                    const remaining = packing[index].bottomLimit - packing[index].lastBottom;
                    expect(remaining).toBeGreaterThanOrEqual(0);
                    // A following wrapped field and its optional repeated heading did not fit.
                    expect(remaining).toBeLessThan(packing[index + 1].firstHeight + 55);
                }
            }
            expect(await page.evaluate(() => document.documentElement.scrollWidth)).toBeLessThanOrEqual(viewport.width);
            await page.screenshot({ path: `build/picker-rc10-${viewport.width}-${theme}.png`, fullPage: true });
            if (viewport.width >= 600) {
                await page.setViewportSize({ width: viewport.width, height: viewport.height - 100 });
                await expect(page.locator('#userValuesPanel')).toBeVisible();
                await expect.poll(() => page.locator('.bfng-type-panel__col').first().locator('[role="option"]').count())
                    .toBeLessThan(packing[0].count);
                await expect(page.locator('.bfng-type-panel__cols [role="option"]')).toHaveCount(26);
            }
            await page.locator('.bfng-type-panel__search').fill('Urgence');
            await expect(page.locator('.bfng-type-panel__cols [role="option"]')).toHaveCount(2);
            await expect(page.locator('.bfng-type-panel__subgroup')).toHaveText(['Urgence']);
        });
    }
}

test('reads the select again at each opening and closes outside', async ({ page }) => {
    await open(page);
    await page.evaluate(() => {
        document.querySelector('option[value="stripe"]').disabled = true;
    });
    await button(page).click();
    await expect(page.getByRole('option', { name: 'Stripe' })).toHaveAttribute('aria-disabled', 'true');
    await page.mouse.click(1100, 690);
    await expect(panel(page)).toBeHidden();
});

test('leaves a hidden option out of the panel but shows it on the button', async ({ page }) => {
    await open(page);
    await page.evaluate(() => {
        const select = document.getElementById('bfElementType');
        select.querySelector('option[value="stripe"]').hidden = true;
        select.value = 'stripe';
        select.dispatchEvent(new CustomEvent('bfng:type-sync'));
    });

    await expect(button(page)).toHaveText('Stripe');
    await button(page).click();
    await expect(page.getByRole('option', { name: 'Stripe' })).toHaveCount(0);
});
