import { test, expect } from '@playwright/test';

for (const view of ['piece', 'script']) {
    test(`${view}: undo and redo reveal and restore publication`, async ({ page }) => {
        await page.route('**/plg_system_guidedtours/**', route => route.abort());
        await page.route('http://fixture.test/', route => route.fulfill({ body: '<html></html>', contentType: 'text/html' }));
        await page.goto('http://fixture.test/');
        await page.setContent(`<form id="adminForm">
            <button type="button" id="bfEditUndoButton">Undo</button>
            <button type="button" id="bfEditRedoButton">Redo</button>
            <joomla-tab id="bf-edit-tabs">
                <joomla-tab-element id="bf-tab-details" active>
                    <input name="jform[title]" value="Title">
                    <input type="radio" name="jform[published]" value="0">
                    <input type="radio" name="jform[published]" value="1" checked>
                </joomla-tab-element>
                <joomla-tab-element id="bf-tab-code"><textarea name="jform[code]">code</textarea></joomla-tab-element>
            </joomla-tab>
        </form>`);
        await page.evaluate(view => {
            window.Joomla = { getOptions: name => name.endsWith('admin-edit-tabs') ? { view, isNew: true } : {}, Text: { _: key => key } };
            // Isolate history and tab coordination from the Joomla tab renderer.
            customElements.define('joomla-tab', class extends HTMLElement {
                activateTab(panel) {
                    this.querySelectorAll('joomla-tab-element').forEach(item => item.toggleAttribute('active', item === panel));
                    this.dispatchEvent(new CustomEvent('joomla.tab.shown'));
                }
            });
        }, view);
        await page.addScriptTag({ path: 'media/com_breezingformsng/js/admin/admin-edit-tabs.js' });
        await page.addScriptTag({ path: 'media/com_breezingformsng/js/admin/admin-edit-history.js' });
        const published = page.locator('input[value="1"]');
        const unpublished = page.locator('input[value="0"]');
        const code = page.locator('#bf-tab-code');
        const details = page.locator('#bf-tab-details');
        await unpublished.check();
        await expect(page.locator('#bfEditUndoButton')).toBeVisible();
        await code.evaluate(panel => panel.parentElement.activateTab(panel));
        await page.locator('#bfEditUndoButton').click();
        await expect(published).toBeChecked();
        await expect(details).toHaveAttribute('active', '');
        await code.evaluate(panel => panel.parentElement.activateTab(panel));
        await page.locator('#bfEditRedoButton').click();
        await expect(unpublished).toBeChecked();
        await expect(details).toHaveAttribute('active', '');
        // A text-only undo must leave the selected radio unchanged.
        await page.locator('input[name="jform[title]"]').fill('Changed title');
        await expect(page.locator('#bfEditRedoButton')).toBeHidden();
        await page.locator('#bfEditUndoButton').click();
        await expect(page.locator('input[name="jform[title]"]')).toHaveValue('Title');
        await expect(unpublished).toBeChecked();
    });
}
