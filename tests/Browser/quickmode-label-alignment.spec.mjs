import { test, expect } from '@playwright/test';

for (const viewport of [{ width: 1280, height: 600 }, { width: 1536, height: 744 }]) {
    for (const theme of ['light', 'dark']) {
        test(`multiline property labels centred ${viewport.width} ${theme}`, async ({ page }) => {
            await page.route('**/plg_system_guidedtours/**', (route) => route.abort());
            await page.setViewportSize(viewport);
            await page.setContent(`<html data-bs-theme="${theme}"><body><div id="bfQuickModeWrapper">
                <div class="bfng-field"><label class="bfng-field__label" for="group">Group</label>
                <textarea id="group" style="height:120px">0;Monsieur;H\n0;Madame;F</textarea></div>
                <div class="bfng-field"><label class="bfng-field__label" for="hint">Hint</label>
                <textarea id="hint" style="height:90px"></textarea></div>
                </div></body></html>`);
            await page.addStyleTag({ path: 'media/com_breezingformsng/css/bfng-admin.css' });
            for (const id of ['group', 'hint']) {
                const label = await page.locator(`label[for="${id}"]`).boundingBox();
                const control = await page.locator(`#${id}`).boundingBox();
                expect(Math.abs(label.y + label.height / 2 - control.y - control.height / 2)).toBeLessThan(3);
            }
        });
    }
}

test('choice default has its own row below Group in the dense properties grid', async ({ page }) => {
    await page.setViewportSize({ width: 1280, height: 600 });
    await page.setContent(`<div id="bfQuickModeWrapper"><div id="menutab"><div class="tab-content"><div class="tab-pane">
        <div class="bfProperties" id="bfElementProperties"><div id="bfElementTypeRadioGroup">
        <div class="bfng-field"><label class="bfng-field__label" for="bfElementTypeRadioGroupGroups">Group</label><textarea id="bfElementTypeRadioGroupGroups"></textarea></div>
        <div class="bfng-field"><label class="bfng-field__label" for="bfElementTypeRadioGroupDefaultValue">Default value</label><div class="bfng-user-value-control"><input id="bfElementTypeRadioGroupDefaultValue"><select><option>Available values</option></select></div></div>
        </div></div></div></div></div></div>`);
    await page.addStyleTag({ path: 'media/com_breezingformsng/css/bfng-admin.css' });
    const options = await page.locator('#bfElementTypeRadioGroupGroups').boundingBox();
    const value = await page.locator('#bfElementTypeRadioGroupDefaultValue').boundingBox();
    expect(value.y).toBeGreaterThanOrEqual(options.y + options.height);
});

test('mobile value controls keep their normal height when stacked', async ({ page }) => {
    await page.setViewportSize({ width: 390, height: 700 });
    await page.setContent(`<div id="bfQuickModeWrapper"><div class="bfng-field"><label class="bfng-field__label">Default value</label>
        <div class="bfng-user-value-control"><input type="text" value="A"><span class="bfng-user-value-picker"><select><option>Available values</option></select></span></div></div></div>`);
    await page.addStyleTag({ path: 'media/com_breezingformsng/css/bfng-admin.css' });
    for (const selector of ['input', '.bfng-user-value-picker']) {
        expect((await page.locator(selector).boundingBox()).height).toBeLessThan(60);
    }
});
