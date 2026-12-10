import { test, expect } from '@playwright/test';

// The lists of library scripts and pieces of the form editor. Choices ships with Joomla, not with
// the project: a stand-in records how it is used.
const items = [
    { id: '1', package: 'FF', name: 'ff_checked', title: 'Checked' },
    { id: '2', package: 'FF', name: 'ff_die', title: 'ff_die' },
    { id: '3', package: 'GN', name: 'gn_format_ville', title: 'Format -> Ville' },
];

const open = async (page, body) => {
    await page.setContent(`<!doctype html><html><head><meta charset="utf-8"></head><body>${body}</body></html>`);
    await page.addScriptTag({ content: `var Joomla = { Text: { _: (key) => key } };
        window.log = [];
        window.Choices = class {
            constructor(select, options) { window.log.push(['new', select.id, options.searchPlaceholderValue]); }
            destroy() { window.log.push(['destroy']); }
        };` });
    await page.addScriptTag({ path: 'media/com_breezingformsng/js/admin/library-select.js' });
};

test('lists the entries without sections, keeps the selection and renews the search list', async ({ page }) => {
    await open(page, '<select id="list"></select>');
    const fill = (selected) => page.evaluate(([list, id]) => {
        window.bfLibrarySelect.fill(document.getElementById('list'), list, id);
    }, [items, selected]);

    await fill(2);
    await expect(page.locator('#list')).toHaveValue('2');
    await expect(page.locator('#list optgroup')).toHaveCount(0);
    await expect(page.locator('#list option')).toHaveText([
        'FF::ff_checked — Checked',
        'FF::ff_die',
        'GN::gn_format_ville — Format -> Ville',
    ]);

    // The editor fills the list again for each element.
    await fill('3');
    await expect(page.locator('#list')).toHaveValue('3');
    await expect(page.locator('#list option')).toHaveCount(3);
    expect(await page.evaluate(() => window.log)).toEqual([
        ['new', 'list', 'COM_BREEZINGFORMSNG_LIBRARY_SEARCH'],
        ['destroy'],
        ['new', 'list', 'COM_BREEZINGFORMSNG_LIBRARY_SEARCH'],
    ]);
});

test('without a stored choice, takes the standard library rather than the first package', async ({ page }) => {
    await open(page, '<select id="list"></select>');
    await page.evaluate((list) => {
        window.bfLibrarySelect.fill(document.getElementById('list'), list, 0);
    }, [{ id: '9', package: 'BFNG Samples', name: 'ff_checked', title: 'Checked' }, ...items]);

    await expect(page.locator('#list')).toHaveValue('1');
});

test('shows the description of the selected option, without its comment lines', async ({ page }) => {
    await open(page, `<div><select id="piece" data-bf-library>
        <option value="0">None</option>
        <option value="1" selected data-bf-description="Does one thing.&#10;// note">FF::one</option>
        <option value="2" data-bf-description="Does &lt;b&gt;another&lt;/b&gt;.">GN::two</option></select></div>`);

    await expect(page.locator('.bf-library-description')).toHaveText('Does one thing.');
    await page.locator('#piece').selectOption('2');
    await expect(page.locator('.bf-library-description')).toHaveText('Does <b>another</b>.');
});
