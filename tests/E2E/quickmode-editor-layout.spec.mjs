import { test, expect } from '@playwright/test';
import { loginAsAdmin } from './login.mjs';

test('the HTML editor keeps Save visible and the page introduction has room for rich content', async ({ page }, testInfo) => {
    const ready = () => page.waitForFunction(() => window.BFQMApp?.selectedTreeElement);
    await page.route('**/plg_system_guidedtours/**', route => route.abort());
    await page.goto('administrator/index.php');
    await loginAsAdmin(page);
    await page.goto('administrator/index.php?option=com_breezingformsng&task=quickmode.display&form=0');
    await ready();
    const name = `editor_layout_${Date.now()}`;
    await page.fill('#bfFormTitle', name);
    await page.fill('#bfFormName', name);
    await page.locator('#bfNewPageButton').click();
    await page.waitForFunction(() => BFQMApp.selectedTreeElement.attributes.id === 'bfQuickModePage1');
    await page.fill('#bfPageTitle', 'Introduction de la page');
    await page.fill('#bfPageName', 'IntroductionPage');

    let editorType;
    for (const viewport of [{ width: 1280, height: 600 }, { width: 1536, height: 744 }, { width: 1280, height: 420 }, { width: 390, height: 700 }]) {
        await page.setViewportSize(viewport);
        const theme = viewport.width === 1280 ? 'light' : 'dark';
        await page.context().addCookies([{ name: 'userColorScheme', value: theme, url: new URL(page.url()).origin }]);
        await page.evaluate(value => {
            document.documentElement.dataset.bsTheme = value;
            document.documentElement.dataset.colorScheme = value;
        }, theme);
        const label = await page.locator('label[for="bfPageTitle"]').boundingBox();
        const input = await page.locator('#bfPageTitle').boundingBox();
        if (viewport.width > 600) {
            expect(Math.abs((label.y + label.height / 2) - (input.y + input.height / 2))).toBeLessThan(12);
            expect(input.x).toBeGreaterThan(label.x + label.width - 1);
        }
        const introLabel = await page.locator('label[for="bfPageIntro"]').boundingBox();
        const edit = page.locator('a[href="#bfPropertiesIntroModal"]');
        await expect(edit).toHaveClass(/btn-outline-primary/);
        const editBox = await edit.boundingBox();
        expect(Math.abs((introLabel.y + introLabel.height / 2) - (editBox.y + editBox.height / 2))).toBeLessThan(12);
        await edit.click();
        const modal = page.locator('#bfPropertiesIntroModal');
        const frame = page.frameLocator('#bfPropertiesIntroModal iframe');
        await expect(frame.locator('input[type=submit]')).toHaveCount(1);
        await expect(frame.locator('input[type=submit]').last()).toBeVisible();
        await expect(frame.locator('input[type=submit]').last()).toBeEnabled();
        const content = page.frames().find(candidate => /quickmode\.editor/.test(candidate.url()));
        await expect.poll(() => content.evaluate(async () => {
            const { JoomlaEditor } = await import('editor-api');
            return Boolean(JoomlaEditor.get('bfEditor'));
        })).toBe(true);
        editorType = await content.evaluate(async () => {
            const { JoomlaEditor } = await import('editor-api');
            return JoomlaEditor.get('bfEditor').getType();
        });
        const html = '<!-- Commented test content --><!-- <span>Hidden markup</span> -->'
            + '<div id="intro-logo" style="height: 68px; width: 68px; margin: 0 auto 12px">'
            + '<img alt="" width="90" height="90" src="media/com_breezingformsng/images/bf_icon.png"></div>'
            + '<h3><strong>Présentation 📅</strong></h3>\n' + '<p>Contenu long à faire défiler.</p>\n'.repeat(120);
        await content.evaluate(async markup => {
            const { JoomlaEditor } = await import('editor-api');
            JoomlaEditor.get('bfEditor').setValue(markup);
        }, html);
        const tabs = editorType === 'jce'
            ? ['wf-editor-source', 'wf-editor-preview', 'wf-editor-wysiwyg']
            : [];
        for (const tab of tabs) {
            await frame.locator(`[aria-controls="${tab}"]`).click();
            await expect(frame.locator(`[aria-controls="${tab}"]`)).toHaveClass(/active/);
            if (tab === 'wf-editor-source') {
                await content.evaluate(async markup => {
                    const { JoomlaEditor } = await import('editor-api');
                    JoomlaEditor.get('bfEditor').setValue(markup);
                }, html);
                const source = frame.locator('#bfEditor_editor_source_textarea');
                const scrolled = await source.evaluate(textarea => {
                    textarea.scrollTop = textarea.scrollHeight;
                    return textarea.scrollTop;
                });
                expect(scrolled).toBeGreaterThan(0);
                const sourceBox = await source.boundingBox();
                const tabsBox = await frame.locator('.wf-editor-header').boundingBox();
                expect(sourceBox.y).toBeGreaterThanOrEqual(tabsBox.y + tabsBox.height - 1);
            }
        }
        await content.evaluate(() => {
            const region = document.querySelector('#bfModalContainer');
            region.scrollTop = region.scrollHeight;
        });
        const bounds = await content.evaluate(() => {
            const rect = element => {
                const box = element.getBoundingClientRect();
                return { top: box.top, bottom: box.bottom };
            };
            const buttons = document.querySelectorAll('input[type=submit]');
            return {
                save: rect(buttons[0]),
                height: window.innerHeight,
                documentHeight: document.documentElement.scrollHeight,
                scroll: document.documentElement.scrollTop,
                editorRegionScroll: document.querySelector('#bfModalContainer').scrollTop,
            };
        });
        expect(bounds.save.top).toBeGreaterThanOrEqual(0);
        expect(bounds.save.bottom).toBeLessThanOrEqual(bounds.height + 1);
        expect(bounds.documentHeight).toBeLessThanOrEqual(bounds.height + 1);
        expect(bounds.scroll).toBe(0);
        expect(bounds.editorRegionScroll).toBe(0);
        const dialog = await modal.locator('.modal-dialog').boundingBox();
        expect(dialog.y + dialog.height).toBeLessThanOrEqual(viewport.height);
        if (editorType === 'tinymce') {
            await expect(frame.locator('.tox-menubar .tox-mbtn').first()).toBeInViewport();
            const toolbarBox = await frame.locator('.tox-editor-header').boundingBox();
            const frameBox = await page.locator('#bfPropertiesIntroModal iframe').boundingBox();
            expect(toolbarBox.y).toBeGreaterThanOrEqual(frameBox.y);
            expect(toolbarBox.y + toolbarBox.height).toBeLessThan(frameBox.y + bounds.save.top);
            await expect(frame.locator('.toggle-editor button')).toBeVisible();
        }
        if (editorType === 'jce') {
            await expect(frame.locator('.wf-editor-header input[type=submit]')).toBeVisible();
            await expect(frame.locator('.mceBranding').first()).toBeHidden();
            await expect(frame.locator('.mceStatusbar').first()).toBeHidden();
            const headerBox = await frame.locator('.wf-editor-header').boundingBox();
            const frameBox = await page.locator('#bfPropertiesIntroModal iframe').boundingBox();
            expect(frameBox.y + bounds.save.top).toBeGreaterThanOrEqual(headerBox.y - 1);
            expect(frameBox.y + bounds.save.bottom).toBeLessThanOrEqual(headerBox.y + headerBox.height + 1);
            if (viewport.width >= 1280) {
                const tabBox = await frame.locator('[aria-controls="wf-editor-source"]').boundingBox();
                const previewBox = await frame.locator('[aria-controls="wf-editor-preview"]').boundingBox();
                const closeBox = await modal.locator('.modal-header > .btn-close').boundingBox();
                const saveBox = await frame.locator('input[type=submit]').boundingBox();
                expect(saveBox.x + saveBox.width).toBeLessThan(tabBox.x);
                expect(closeBox.x - (previewBox.x + previewBox.width)).toBeGreaterThan(7);
                expect(closeBox.y + closeBox.height).toBeGreaterThan(previewBox.y);
                expect(frameBox.y + bounds.save.top).toBeLessThan(tabBox.y + tabBox.height);
                expect(frameBox.y + bounds.save.bottom).toBeGreaterThan(tabBox.y);
            }
        }
        await page.screenshot({ path: testInfo.outputPath(`${editorType}-${viewport.width}x${viewport.height}-editor.png`) });
        await frame.locator('input[type=submit]').last().click();
        await expect(modal).not.toHaveClass(/show/);
        await expect(page.locator('#bfPageTitle')).toHaveValue('Introduction de la page');
        await expect(page.locator('#bfPageName')).toHaveValue('IntroductionPage');
    }

    await page.setViewportSize({ width: 1280, height: 600 });
    await Promise.all([page.waitForEvent('load', { timeout: 30000 }), page.locator('joomla-toolbar-button[task="save"] button').click()]);
    await ready();
    await page.locator('#bfQuickModePage1 > a').click();
    await expect(page.locator('#bfPageTitle')).toHaveValue('Introduction de la page');
    await expect(page.locator('#bfPageName')).toHaveValue('IntroductionPage');
    const previewFrame = page.locator('#bfPageIntroPreview');
    await expect(previewFrame).toHaveAttribute('sandbox', '');
    expect((await previewFrame.boundingBox()).height).toBeGreaterThan(300);
    await expect(page.locator('#bfPageIntroPreviewFrame')).toHaveCSS('resize', 'vertical');
    const preview = page.frameLocator('#bfPageIntroPreview');
    await expect(preview.locator('strong')).toHaveText('Présentation 📅');
    const logo = await preview.locator('#intro-logo img').boundingBox();
    const heading = await preview.locator('h3').boundingBox();
    expect(heading.y).toBeGreaterThan(logo.y + logo.height);
    await expect.poll(() => preview.locator('#intro-logo img').evaluate(image => image.naturalWidth)).toBeGreaterThan(0);
    await expect(preview.locator('body')).not.toContainText('Commented test content');
    await expect(preview.locator('body')).not.toContainText('Hidden markup');
    if (editorType === 'jce') {
        expect(await previewFrame.getAttribute('srcdoc')).toContain('<!-- Commented test content -->');
    }
});
