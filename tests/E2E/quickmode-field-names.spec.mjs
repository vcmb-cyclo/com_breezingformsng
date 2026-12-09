import { test, expect } from '@playwright/test';
import { loginAsAdmin } from './login.mjs';

test.use({ viewport: { width: 1536, height: 760 }, deviceScaleFactor: 1.25 });

const ready = (page) => page.waitForFunction(() => window.BFQMApp?.selectedTreeElement);

async function nodeIds(page, type, count = 1) {
    const found = await page.waitForFunction(([wanted, expected]) => {
        const ids = [...document.querySelectorAll('#bfElementExplorer li.jstree-node')]
            .map((item) => item.id)
            .filter((id) => window.BFQMApp.treeModel.getNodeType(window.BFQMApp.treeModel.find(id)) === wanted);

        return ids.length >= expected ? ids : null;
    }, [type, count]);

    return found.jsonValue();
}

const select = (page, id) => page.locator(`[id="${id}"] > a`).click();
const saveButton = (page) => page.locator('joomla-toolbar-button[task="save"] button');

test('two names differing only by case are refused, even once the field is left', async ({ page }) => {
    const errors = [];
    page.on('pageerror', (error) => errors.push(error.message));
    await page.route('**/plg_system_guidedtours/**', (route) => route.abort());
    await page.goto('administrator/index.php');
    await loginAsAdmin(page);
    const declineStatistics = page.getByRole('button', { name: 'No', exact: true });
    if (await declineStatistics.isVisible()) {
        await declineStatistics.click();
    }
    const stamp = Date.now();

    await page.goto('administrator/index.php?option=com_breezingformsng&task=quickmode.display&form=0');
    await ready(page);
    await page.locator('#bfFormName').fill(`CaseNames${stamp}`);
    await page.locator('#bfFormTitle').fill(`Case names ${stamp}`);
    await page.locator('#bfNewPageButton').click();
    const [pageId] = await nodeIds(page, 'page');

    for (const [count, name] of [[1, 'email'], [2, 'other']]) {
        await select(page, pageId);
        await page.locator('#bfNewElementButton').click();
        await select(page, (await nodeIds(page, 'element', count))[count - 1]);
        await page.locator('#bfElementLabel').fill(`Field ${count}`);
        await page.locator('#bfElementName').fill(name);
    }

    // The very same name, which used to break the tree without a word.
    await page.locator('#bfElementName').fill('email');
    await saveButton(page).click();
    await expect(page.locator('#system-message-container')).toContainText('email (Field 2)');
    await select(page, pageId);
    await saveButton(page).click();
    await expect(page.locator('#system-message-container')).toContainText('email (Field 2)');
    expect(errors).toEqual([]);
    await select(page, (await nodeIds(page, 'element', 2))[1]);

    // Saved with the field still selected.
    await page.locator('#bfElementName').fill('Email');
    await saveButton(page).click();
    await expect(page.locator('#system-message-container')).toContainText('Email (Field 2)');
    expect(page.url()).toContain('form=0');

    // Saved once another node is selected, which writes the name without checking it.
    await select(page, pageId);
    await saveButton(page).click();
    await expect(page.locator('#system-message-container')).toContainText('Email (Field 2)');
    await page.screenshot({ path: 'test-results/quickmode-field-names.png' });
    expect(page.url()).toContain('form=0');

    // The server refuses it too, for a save that skips the editor check.
    await page.evaluate(() => {
        window.BFQMApp.fieldNamesAreUnique = () => true;
    });
    const answer = page.waitForResponse((response) => response.request().method() === 'POST'
        && (response.request().postData() || '').includes('quickmode'));
    await saveButton(page).click();
    const refused = await answer;
    expect(refused.ok()).toBe(false);
    await expect(page.locator('#system-message-container')).toBeVisible();
    expect(page.url()).toContain('form=0');
    await page.screenshot({ path: 'test-results/quickmode-field-names-server.png' });
});
