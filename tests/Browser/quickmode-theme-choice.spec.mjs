import { test, expect } from '@playwright/test';

// The single theme list of the editor drives the hidden fields the form is saved from.
const markup = `
    <select id="bfThemeChoice">
        <optgroup label="Bootstrap"><option value="bootstrap:">Default</option><option value="bootstrap:carte">carte</option></optgroup>
        <optgroup label="Classic"><option value="classic:default">default</option><option value="classic:vcmb_j5">vcmb_j5</option></optgroup>
    </select>
    <div hidden>
        <input type="radio" name="engine" id="bfThemeBootstrapThemeBreezingForms">
        <input type="radio" name="engine" id="bfThemeBootstrapThemeBootstrap">
    </div>
    <div id="bfThemeBreezingFormsDiv"><select id="bfTheme" hidden><option value="default"></option><option value="vcmb_j5"></option></select></div>
    <div id="bfThemeBootstrapDiv"><div hidden><select id="bfThemeBootstrap"><option value=""></option><option value="carte"></option></select></div>settings</div>
    <div id="bfRollOverToggle">rollover</div><div id="bfFadingEffectToggle">fading</div>`;

const open = async (page) => {
    await page.setContent(`<!doctype html><body>${markup}</body>`);
    await page.addScriptTag({ path: 'media/com_breezingformsng/js/admin/quickmode-theme-choice.js' });
};

const state = (page) => page.evaluate(() => ({
    bootstrap: document.getElementById('bfThemeBootstrapThemeBootstrap').checked,
    classic: document.getElementById('bfThemeBootstrapThemeBreezingForms').checked,
    classicTheme: document.getElementById('bfTheme').value,
    bootstrapTheme: document.getElementById('bfThemeBootstrap').value,
}));

test('shows the stored theme of the stored engine', async ({ page }) => {
    await open(page);
    const choice = page.locator('#bfThemeChoice');

    await page.evaluate(() => window.bfngThemeChoice.sync({ themebootstrapThemeEngine: 'bootstrap', themebootstrap: 'carte', theme: 'vcmb_j5' }));
    await expect(choice).toHaveValue('bootstrap:carte');
    await page.evaluate(() => window.bfngThemeChoice.sync({ themebootstrapThemeEngine: 'breezingforms', theme: 'vcmb_j5' }));
    await expect(choice).toHaveValue('classic:vcmb_j5');
    await page.evaluate(() => window.bfngThemeChoice.sync({ themebootstrapThemeEngine: 'bootstrap' }));
    await expect(choice).toHaveValue('bootstrap:');
    // A theme that is not installed is not replaced by another one.
    await page.evaluate(() => window.bfngThemeChoice.sync({ theme: 'gone' }));
    expect(await choice.evaluate((select) => select.selectedIndex)).toBe(-1);
});

test('sets the engine and its theme, keeping the theme of the other engine', async ({ page }) => {
    await open(page);

    await page.selectOption('#bfThemeChoice', 'classic:vcmb_j5');
    expect(await state(page)).toEqual({ bootstrap: false, classic: true, classicTheme: 'vcmb_j5', bootstrapTheme: '' });
    await expect(page.locator('#bfThemeBootstrapDiv')).toBeHidden();
    await expect(page.locator('#bfRollOverToggle')).toBeVisible();

    await page.selectOption('#bfThemeChoice', 'bootstrap:carte');
    expect(await state(page)).toEqual({ bootstrap: true, classic: false, classicTheme: 'vcmb_j5', bootstrapTheme: 'carte' });
    await expect(page.locator('#bfThemeBootstrapDiv')).toBeVisible();
    await expect(page.locator('#bfRollOverToggle')).toBeHidden();
    await expect(page.locator('#bfFadingEffectToggle')).toBeHidden();
});
