import { test, expect } from '@playwright/test';

test('custom visibility works without declarative rules and retains field values', async ({ page }) => {
    await page.setContent(`<form class="bfQuickMode">
        <button type="button" id="show">Show</button><button type="button" id="hide">Hide</button>
        <section class="bfElemWrap"><input name="ff_nm_Family[]" value="Saved choice"></section>
        <fieldset id="OtherClub"><input class="ff_elem" name="ff_nm_Licence[]" value="123"></fieldset>
    </form>`);
    await page.addScriptTag({ path: 'node_modules/jquery/dist/jquery.min.js' });
    await page.addScriptTag({ content: `
        var JQuery = jQuery;
        var toggleFieldsArray = [];
        var bfDeactivateField = {};
        var bfDeactivateSection = [];
        var bfToggleFieldsLoaded = false;
    ` });
    await page.addScriptTag({ path: 'media/com_breezingformsng/js/site/quickmode-toggle-fields.js' });
    await page.evaluate(() => {
        window.bfRegisterToggleFields();
        for (const [id, state] of [['show', 'on'], ['hide', 'off']]) {
            document.getElementById(id).addEventListener('click', () => {
                window.bfToggleFields(state, 'element', 'Family', window.bfDeactivateField);
                window.bfToggleFields(state, 'section', 'OtherClub', window.bfDeactivateField);
            });
        }
    });
    expect(await page.evaluate(() => window.bfToggleFieldsLoaded)).toBe(true);
    await page.locator('#hide').click();
    await expect(page.locator('[name="ff_nm_Family[]"]')).toBeHidden();
    await expect(page.locator('#OtherClub')).toBeHidden();
    expect(await page.evaluate(() => ({ ...window.bfDeactivateField }))).toEqual({
        'ff_nm_Family[]': true, 'ff_nm_Licence[]': true,
    });
    await page.locator('#show').click();
    await expect(page.locator('[name="ff_nm_Family[]"]')).toBeVisible();
    await expect(page.locator('#OtherClub')).toBeVisible();
    await expect(page.locator('[name="ff_nm_Family[]"]')).toHaveValue('Saved choice');
    await expect(page.locator('[name="ff_nm_Licence[]"]')).toHaveValue('123');
    expect(await page.evaluate(() => ({ ...window.bfDeactivateField }))).toEqual({
        'ff_nm_Family[]': false, 'ff_nm_Licence[]': false,
    });
});
