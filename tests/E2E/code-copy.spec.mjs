import { expect, test } from '@playwright/test';
import { loginAsAdmin } from './login.mjs';

const ADMIN = 'administrator/index.php';

test.use({ permissions: ['clipboard-read', 'clipboard-write'] });

const clipboard = (page) => page.evaluate(() => navigator.clipboard.readText());

// The editor module is loaded through the page's import map.
const setCode = (page, id, code) => page.evaluate(async ([editorId, value]) => {
    const { JoomlaEditor } = await import('editor-api');
    JoomlaEditor.get(editorId).setValue(value);
}, [id, code]);

// The button sits above its editor, against the right edge of the line.
const rightGap = (button) => button.evaluate((node) => node.parentElement.getBoundingClientRect().right
    - node.getBoundingClientRect().right);

async function copyFromRow(page, { editorId, inline, none, code, copied = code, shot }) {
    const button = page.locator(`[data-bf-copy-code="${editorId}"]`);

    await page.locator(none).check();
    await expect(button).toBeHidden();
    await page.locator(inline).check();
    await expect(button).toBeVisible();
    expect(await rightGap(button)).toBeLessThan(24);
    const row = button.locator('xpath=..');
    await expect(button).toHaveCSS('border-top-width', '0px');

    if (shot) {
        await row.screenshot({ path: shot });
    }

    await setCode(page, editorId, code);
    await button.click();
    await expect.poll(() => clipboard(page)).toBe(copied);
    await expect(button).toHaveAttribute('aria-label', await button.getAttribute('data-copied'));
    await expect(button.locator('.icon-check')).toHaveCount(1);
}

test('the inline code of scripts and pieces is copied to the clipboard', async ({ page }, testInfo) => {
    test.setTimeout(120000);
    await page.setViewportSize({ width: 1280, height: 720 });
    await page.route('**/plg_system_guidedtours/**', (route) => route.abort());
    await page.goto(ADMIN);
    await loginAsAdmin(page);
    await page.goto(`${ADMIN}?option=com_breezingformsng&task=quickmode.display&form=0`);
    await page.waitForFunction(() => window.BFQMApp?.selectedTreeElement);
    const shot = (name) => (process.env.BFNG_SCREENSHOT_DIR ? `${process.env.BFNG_SCREENSHOT_DIR}/${name}.png` : testInfo.outputPath(`${name}.png`));

    // The form options only exist once the form is saved.
    await page.locator('#bfFormName').fill(`CopyJourney${Date.now()}`);
    await page.locator('#bfFormTitle').fill('Copy journey');
    const reloaded = page.waitForEvent('load', { timeout: 60000 });
    await page.locator('joomla-toolbar-button[task="save"] button').click();
    await reloaded;
    await page.waitForFunction(() => window.BFQMApp?.selectedTreeElement);

    // Form options: the two form scripts and the four PHP pieces.
    await page.locator('#bfQuickModeRoot > a').click();
    await page.locator('#tab-scripts').click();

    for (const index of [1, 2]) {
        await copyFromRow(page, {
            editorId: `jf_script${index}code`, inline: `#s${index}c2`, none: `#s${index}c0`,
            code: `// script ${index}\nalert(${index});`, shot: shot(`script${index}`),
        });
    }

    // The two e-mail bodies of the form options.
    await page.locator('#tab-email').click();

    for (const { tab, toggle, editorId } of [
        { tab: '#tab-email-admin', toggle: 'etype', editorId: 'jf_email_custom_template' },
        { tab: '#tab-email-user', toggle: 'mbetype', editorId: 'jf_mb_email_custom_template' },
    ]) {
        await page.locator(tab).click();
        await copyFromRow(page, {
            editorId, inline: `#${toggle}1`, none: `#${toggle}0`, code: `Mail ${toggle}`, copied: `<p>Mail ${toggle}</p>`, shot: shot(toggle),
        });
    }

    await page.locator('#tab-php-pieces').click();

    for (const index of [1, 2, 3, 4]) {
        await copyFromRow(page, {
            editorId: `jf_piece${index}code`, inline: `#p${index}c2`, none: `#p${index}c0`, code: `// piece ${index}`,
        });
    }

    // The same options on the classic form screen.
    const editorUrl = page.url();
    const formId = await page.evaluate(() => new URL(window.location.href).searchParams.get('form')
        || document.querySelector('input[name="form"]')?.value);
    await page.goto(`${ADMIN}?option=com_breezingformsng&task=forms.edit&id=${formId}&advanced=1`);
    await page.locator('#tab-scripts').click();
    await copyFromRow(page, {
        editorId: 'jf_script1code', inline: '#s1c2', none: '#s1c0', code: '// classic', shot: shot('classic'),
    });
    await page.goto(editorUrl);
    await page.waitForFunction(() => window.BFQMApp?.selectedTreeElement);
    await page.locator('#bfQuickModeRoot > a').click();

    // Element scripts: initialisation, action and validation.
    await page.locator('#bfNewPageButton').click();
    await page.locator('[id="bfQuickModePage1"] > a').click();
    await page.locator('#bfNewSectionButton').click();
    await page.waitForFunction(() => window.BFQMApp.treeModel.getNodeType(window.BFQMApp.selectedTreeElement) === 'section');
    await page.locator('#bfNewElementButton').click();
    await page.waitForFunction(() => window.BFQMApp.treeModel.getNodeType(window.BFQMApp.selectedTreeElement) === 'element');
    await page.locator('#bfElementTypeButton').click();
    await page.locator('#bfElementTypeList .bfng-type-icon--bfElementTypeText').first().click();
    await page.locator('#fragment-2-tab').click();

    for (const name of ['Init', 'Action']) {
        await copyFromRow(page, {
            editorId: `bf${name}Code`, inline: `#bf${name}TypeCustom`, none: `#bf${name}TypeNone`,
            code: `// ${name}`, shot: shot(name),
        });
    }

    await page.locator('#fragment-4-tab').click();
    await copyFromRow(page, {
        editorId: 'bfValidationCode', inline: '#bfValidationTypeCustom', none: '#bfValidationTypeNone',
        code: '// validation', shot: shot('validation'),
    });
});
