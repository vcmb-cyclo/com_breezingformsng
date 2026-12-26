import { execFileSync } from 'node:child_process';
import { readFileSync } from 'node:fs';
import { expect, test } from '@playwright/test';
import { loginAsAdmin } from './login.mjs';

test('a hidden element runs Page Entry on the first visible page of an open form', async ({ page }) => {
    const admin = 'administrator/index.php';
    const ready = () => page.waitForFunction(() => window.BFQMApp?.selectedTreeElement);
    const addPage = async number => {
        await page.locator('#bfQuickModeRoot > a').click();
        await page.locator('#bfNewPageButton').click();
        await page.waitForFunction(id => window.BFQMApp.selectedTreeElement.attributes.id === id, `bfQuickModePage${number}`);
    };
    const addInitializer = async (section, name, trigger, code) => {
        await page.locator(`[id="${section}"] > a`).click();
        await page.locator('#bfNewElementButton').click();
        await page.waitForFunction(() => window.BFQMApp.treeModel.getNodeType(window.BFQMApp.selectedTreeElement) === 'element');
        await page.locator('#fragment-1-tab').click();
        await page.locator('#bfElementTypeButton').click();
        await page.locator('#bfElementTypeList .bfng-type-icon--bfElementTypeHidden').first().click();
        await page.fill('#bfElementName', name);
        await page.locator('#fragment-5-tab').click();
        await page.locator('#bfInitTypeCustom').check();
        await page.locator(trigger).check();
        await page.evaluate(async script => {
            const { JoomlaEditor } = await import('editor-api');
            JoomlaEditor.get('bfInitCode').setValue(script);
        }, code);
    };

    await page.route('**/plg_system_guidedtours/**', route => route.abort());
    await page.goto(admin);
    await loginAsAdmin(page);
    await page.goto(`${admin}?option=com_breezingformsng&task=quickmode.display&form=0`);
    await ready();
    const formName = `page_init_${Date.now()}`;
    await page.fill('#bfFormTitle', formName);
    await page.fill('#bfFormName', formName);

    await addPage(1);
    await addPage(2);
    await addPage(3);
    await page.locator('#bfNewSectionButton').click();
    await page.waitForFunction(() => window.BFQMApp.treeModel.getNodeType(window.BFQMApp.selectedTreeElement) === 'section');
    const section = await page.evaluate(() => window.BFQMApp.selectedTreeElement.attributes.id);
    await addInitializer(section, 'init_form_error', '#bfInitFormEntry',
        'function ff_init_form_error_init() { throw new Error("Form Entry probe"); }');
    await addInitializer(section, 'init_page_missing', '#bfInitPageEntry', 'function another_initializer() {}');
    await addInitializer(section, 'init_probe', '#bfInitPageEntry',
        'function ff_init_probe_init(element, condition) { setTimeout(function () { element.value = condition; }, 300); }');
    await expect(page.locator('#bfInitFormEntry')).not.toBeChecked();

    await page.locator('#bfQuickModeRoot > a').click();
    await page.locator('#fragment-4-tab').click();
    await page.locator('#bfValidityOpenDate').fill('2000-01-01');
    await page.locator('#bfValidityCloseDate').fill('2099-01-01');
    await page.locator('[data-bfng-validity-page="before"]').selectOption('1');
    await page.locator('[data-bfng-validity-page="after"]').selectOption('2');
    await Promise.all([page.waitForEvent('load', { timeout: 45000 }), page.locator('joomla-toolbar-button[task="save"] button').click()]);
    await ready();
    const formId = new URL(page.url()).searchParams.get('form');
    expect(Number(formId)).toBeGreaterThan(0);
    execFileSync('docker', ['exec', '-i', process.env.BFNG_E2E_CONTAINER, 'php', '--', 'set', formId, 'published', '1'], {
        input: readFileSync(new URL('./db.php', import.meta.url)),
    });

    const url = `index.php?option=com_breezingformsng&ff_form=${formId}`;
    const errors = [];
    page.on('console', message => {
        if (message.type() === 'error') {
            errors.push(message.text());
        }
    });
    await page.goto(url);
    const hidden = page.locator('input[type="hidden"][name="ff_nm_init_probe[]"]');
    await expect(hidden).toHaveValue('pageentry');
    expect(errors).toEqual(expect.arrayContaining([
        expect.stringContaining('Form Entry probe'),
        expect.stringContaining('ff_init_page_missing_init is not defined'),
    ]));
    await page.goto(`${url}&ff_page=0`);
    await expect(hidden).toHaveValue('pageentry');
});
