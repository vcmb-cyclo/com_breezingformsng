import { test, expect } from '@playwright/test';
import { loginAsAdmin } from './login.mjs';

test('a fifth page keeps its HTML after a failed save and a successful retry', async ({ page }) => {
    const admin = 'administrator/index.php';
    const editor = '#bfPropertiesIntroModal';
    const ready = () => page.waitForFunction(() => window.BFQMApp?.selectedTreeElement);
    const save = async () => {
        await Promise.all([page.waitForEvent('load', { timeout: 30000 }), page.locator('joomla-toolbar-button[task="save"] button').click()]);
        await ready();
    };
    const addPage = async (number) => {
        await page.locator('#bfQuickModeRoot > a').click();
        await page.locator('#bfNewPageButton').click();
        await page.waitForFunction((id) => window.BFQMApp?.selectedTreeElement?.attributes.id === id,
            `bfQuickModePage${number}`, { timeout: 10000 });
    };

    await page.route('**/plg_system_guidedtours/**', (route) => route.abort());
    await page.goto(admin);
    await loginAsAdmin(page);
    await page.goto(`${admin}?option=com_breezingformsng&task=quickmode.display&form=0`);
    await ready();
    const name = `page_html_${Date.now()}`;
    await page.fill('#bfFormTitle', name);
    await page.fill('#bfFormName', name);
    for (let number = 1; number <= 4; number++) {
        await addPage(number);
    }
    await save();
    expect(Number(new URL(page.url()).searchParams.get('form'))).toBeGreaterThan(0);

    await addPage(5);
    const label = 'Sortie à vélo 🚲';
    const html = `<p><strong>${label}</strong></p><p>${'Texte de présentation. '.repeat(850).trim()}</p>`;
    await page.locator(`a[href="${editor}"]`).click();
    const frame = page.frameLocator(`${editor} iframe`);
    await expect(frame.locator('input[type=submit]').first()).toBeVisible();
    const content = page.frames().find((candidate) => /quickmode\.editor/.test(candidate.url()));
    await expect.poll(() => content.evaluate(async () => {
        const { JoomlaEditor } = await import('editor-api');
        return Boolean(JoomlaEditor.get('bfEditor'));
    })).toBe(true);
    await expect(frame.locator('input[type=submit]').first()).toBeEnabled();
    await content.evaluate(async (markup) => {
        const { JoomlaEditor } = await import('editor-api');
        JoomlaEditor.get('bfEditor').setValue(markup);
    }, html);
    await frame.locator('input[type=submit]').first().click();
    await expect(page.locator(editor)).not.toHaveClass(/show/);
    const preview = page.frameLocator('#bfPageIntroPreview');
    await expect(preview.locator('strong')).toHaveText(label);

    const indices = [];
    let total;
    const saveUrl = '**/administrator/index.php';
    const blankSave = async (route) => {
        const body = new URLSearchParams(route.request().postData());
        if (body.get('task') !== 'quickmode.doAjaxSave') {
            await route.fallback();
            return;
        }
        indices.push(Number(body.get('chunkIdx')));
        total = Number(body.get('chunksLength'));
        await route.fulfill({ status: 200, contentType: 'text/plain', body: '' });
    };
    await page.route(saveUrl, blankSave);
    try {
        await page.locator('joomla-toolbar-button[task="save"] button').click();
        await expect(page.locator('#system-message-container')).toContainText(
            await page.evaluate(() => BFQMConfig.labels.COM_BREEZINGFORMSNG_QM_SAVE_FAILED)
        );
        expect(total).toBeGreaterThan(1);
        expect(indices).toEqual(Array.from({ length: total }, (_, index) => index));
        await expect(preview.locator('strong')).toHaveText(label);
    } finally {
        await page.unroute(saveUrl, blankSave);
    }

    await save();
    await page.locator('#bfQuickModePage5 > a').click();
    await expect(preview.locator('strong')).toHaveText(label);
    await expect(preview.locator('p').nth(1)).toContainText('Texte de présentation.');
    await page.locator(`a[href="${editor}"]`).click();
    await expect(frame.locator('input[type=submit]').first()).toBeVisible();
    // The button is enabled once the editor is initialized and its HTML loaded.
    await expect(frame.locator('input[type=submit]').first()).toBeEnabled();
    const reopened = page.frames().find((candidate) => /quickmode\.editor/.test(candidate.url()));
    await expect(frame.locator('input[type=submit]').first()).toBeEnabled();
    await expect.poll(() => reopened.evaluate(async () => {
        const { JoomlaEditor } = await import('editor-api');
        return JoomlaEditor.get('bfEditor')?.getValue() ?? '';
    })).toContain(`<strong>${label}</strong>`);
});
