import { test, expect } from '@playwright/test';

// The validity period of the editor: dates and limit on the form, the condition on its page.
const row = (condition, fields) => `${fields}<select data-bfng-validity-page="${condition}"><option value="">Message</option></select>`;
const markup = row('before', '<input type="date" id="bfValidityOpenDate"><input type="time" id="bfValidityOpenTime"><input type="text" id="bfValidityBeforeMessage">')
    + row('after', '<input type="date" id="bfValidityCloseDate"><input type="time" id="bfValidityCloseTime"><input type="text" id="bfValidityAfterMessage">')
    + row('full', '<input type="number" id="bfValidityMaxRecords"><textarea id="bfValidityFullMessage" maxlength="100"></textarea>');
const tree = () => ({ children: [1, 2, 3].map((number) => ({ properties: { type: 'page', pageNumber: number } })) });

const open = async (page) => {
    await page.setContent(`<!doctype html><body>${markup}</body>`);
    await page.addScriptTag({ path: 'media/com_breezingformsng/js/admin/quickmode-validity.js' });
};

test('keeps the dates on the form and each condition on its page', async ({ page }) => {
    await open(page);
    await page.evaluate((data) => {
        window.data = { tree: data, form: { name: 'f' } };
        window.bfngValidity.populate(window.data.form, window.data.tree);
    }, tree());
    await expect(page.locator('[data-bfng-validity-page="full"] option')).toHaveCount(4);

    await page.fill('#bfValidityOpenDate', '2027-01-03');
    await page.fill('#bfValidityOpenTime', '08:30');
    // A time means nothing without its date: emptying the date empties it.
    await page.fill('#bfValidityOpenDate', '');
    await expect(page.locator('#bfValidityOpenTime')).toHaveValue('');
    await page.fill('#bfValidityCloseDate', '2027-02-04');
    await page.fill('#bfValidityCloseTime', '17:00');
    await page.fill('#bfValidityCloseDate', '');
    await expect(page.locator('#bfValidityCloseTime')).toHaveValue('');
    await page.fill('#bfValidityOpenDate', '2027-01-03');
    await page.fill('#bfValidityBeforeMessage', 'The form is not open yet.');
    await page.fill('#bfValidityAfterMessage', 'The form is closed.');
    await page.fill('#bfValidityMaxRecords', '200');
    await page.fill('#bfValidityFullMessage', 'The form is full.\nPlease try next year.');
    await page.selectOption('[data-bfng-validity-page="before"]', '2');
    await page.selectOption('[data-bfng-validity-page="after"]', '2');
    await page.selectOption('[data-bfng-validity-page="full"]', '3');
    const saved = await page.evaluate(() => {
        window.bfngValidity.save(window.data.form, window.data.tree);

        return { form: window.data.form, pages: window.data.tree.children.map((node) => node.properties.validityPages || null) };
    });

    expect(saved.form).toEqual({
        name: 'f',
        validityOpenDate: '2027-01-03',
        validityBeforeMessage: 'The form is not open yet.',
        validityAfterMessage: 'The form is closed.',
        validityMaxRecords: '200',
        validityFullMessage: 'The form is full.\nPlease try next year.',
    });
    expect(saved.pages).toEqual([null, ['before', 'after'], ['full']]);

    // Pages moved while the list is shown keep the chosen page, not the old number.
    const moved = await page.evaluate(() => {
        const first = window.data.tree.children[0];
        const last = window.data.tree.children[2];

        first.properties.pageNumber = 3;
        last.properties.pageNumber = 1;
        window.bfngValidity.save(window.data.form, window.data.tree);

        return [first.properties.validityPages || null, last.properties.validityPages];
    });
    expect(moved).toEqual([null, ['full']]);
    await page.evaluate(() => {
        window.data.tree.children[0].properties.pageNumber = 1;
        window.data.tree.children[2].properties.pageNumber = 3;
    });

    // Renumbered pages keep their condition.
    await page.evaluate(() => {
        window.data.tree.children.reverse();
        window.data.tree.children.forEach((node, index) => {
            node.properties.pageNumber = index + 1;
        });
        window.bfngValidity.populate(window.data.form, window.data.tree);
    });
    await expect(page.locator('[data-bfng-validity-page="full"]')).toHaveValue('1');
    await expect(page.locator('[data-bfng-validity-page="before"]')).toHaveValue('2');
    await expect(page.locator('#bfValidityFullMessage')).toHaveValue('The form is full.\nPlease try next year.');
});

test('refreshes all three selectors from a saved page title and keeps the selected page', async ({ page }) => {
    await open(page);
    await page.evaluate((data) => {
        const form = {};
        data.children[2].properties.validityPages = ['before', 'after', 'full'];
        window.bfngValidity.populate(form, data);
        window.bfngValidity.save(form, data);

        data.children[2].properties.title = 'Registration information';
        const reloadedTree = JSON.parse(JSON.stringify(data));
        window.bfngValidity.populate(form, reloadedTree);
    }, tree());

    for (const condition of ['before', 'after', 'full']) {
        const select = page.locator(`[data-bfng-validity-page="${condition}"]`);
        await expect(select).toHaveValue('3');
        await expect(select.locator('option:checked')).toHaveText('Registration information');
    }
});

test('stores nothing for a form without condition', async ({ page }) => {
    await open(page);
    const saved = await page.evaluate((data) => {
        const form = { validityOpenDate: '2027-01-03' };

        window.bfngValidity.populate({}, data);
        window.bfngValidity.save(form, data);

        return { form, pages: data.children.filter((node) => 'validityPages' in node.properties).length };
    }, tree());

    expect(saved).toEqual({ form: {}, pages: 0 });
});

test('tells a limit set on a form that stores no record', async ({ page }) => {
    await page.setContent('<!doctype html><body><input type="radio" name="dblog" id="dbl1" checked><input type="radio" name="dblog" id="dbl0"></body>');
    await page.addScriptTag({ path: 'media/com_breezingformsng/js/admin/quickmode-validity.js' });
    const ignored = (limit) => page.evaluate(
        (value) => window.bfngValidity.limitWithoutRecords({ properties: { validityMaxRecords: value } }),
        limit
    );

    expect(await ignored('10')).toBe(false);
    await page.check('#dbl0');
    expect(await ignored('10')).toBe(true);
    expect(await ignored('')).toBe(false);
});
