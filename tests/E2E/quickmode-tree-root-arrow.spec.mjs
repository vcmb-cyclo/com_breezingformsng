import { test, expect } from '@playwright/test';
import { loginAsAdmin } from './login.mjs';

test.use({ viewport: { width: 1536, height: 760 }, deviceScaleFactor: 1.25 });

const NEW_FORM = 'administrator/index.php?option=com_breezingformsng&task=quickmode.display&form=0';

test('the form level of the tree has no expand arrow, the pages below keep theirs', async ({ page }) => {
    await page.route('**/plg_system_guidedtours/**', (route) => route.abort());
    await page.goto('administrator/index.php');
    await loginAsAdmin(page);
    const declineStatistics = page.getByRole('button', { name: 'No', exact: true });
    if (await declineStatistics.isVisible()) {
        await declineStatistics.click();
    }

    await page.goto(NEW_FORM);
    await page.waitForFunction(() => window.BFQMApp?.selectedTreeElement);
    await page.locator('#bfNewPageButton').click();
    await expect(page.locator('#bfElementExplorer li.jstree-node li.jstree-node')).toHaveCount(1);

    const root = page.locator('#bfElementExplorer > .jstree-container-ul > .jstree-node');
    await expect(root.locator('> .jstree-ocl')).toBeHidden();
    await expect(root.locator('li.jstree-node > .jstree-ocl').first()).toBeVisible();
    // The page row starts at the form row's left edge, not one indent further.
    const left = (locator) => locator.evaluate((node) => node.getBoundingClientRect().left);
    expect(await left(root.locator('li.jstree-node').first())).toBeLessThanOrEqual(await left(root.locator('> .jstree-anchor')) + 1);
    await page.locator('#bfElementExplorer').screenshot({ path: 'test-results/tree-root-arrow.png' });
});
