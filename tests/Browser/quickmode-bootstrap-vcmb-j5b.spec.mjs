import { test, expect } from '@playwright/test';

test('vcmb_j5b keeps the VCMB palette on Bootstrap markup', async ({ page }) => {
    await page.setContent(`<!doctype html><html data-bs-theme="light"><body>
        <form class="bfQuickMode">
            <fieldset class="bf-form-group"><legend class="form-label">Contact</legend>
                <input class="form-control" id="name" value="Ada">
            </fieldset>
            <div class="bfErrorMessage">Error</div>
            <button class="btn btn-primary" type="button">Send</button>
        </form>
    </body></html>`);
    await page.addStyleTag({ path: 'media/breezingforms/themes-bootstrap5/vcmb_j5b/theme.css' });

    await expect(page.locator('.form-control')).toHaveCSS('background-color', 'rgb(255, 255, 255)');
    await expect(page.locator('.btn-primary')).toHaveCSS('background-color', 'rgb(91, 140, 197)');
    await expect(page.locator('legend')).toHaveCSS('font-weight', '400');
    await expect(page.locator('.bfErrorMessage')).toHaveCSS('border-left-width', '4px');
});

test('vcmb_j5b keeps the phone widget and debug name in the right column', async ({ page }) => {
    await page.setContent(`<!doctype html><html><body>
        <form class="bfQuickMode"><div class="bfElemWrap">
            <div class="bf-form-inline"><div class="bf-form-group bfLabelLeft">
                <span class="bfng-debug-field"><span class="bfng-debug-field-name">Phone</span></span>
                <label class="form-label">Phone</label>
                <div class="iti"><input class="form-control" type="tel" value="+33 6 12 34 56 78"></div>
            </div></div>
        </div></form>
    </body></html>`);
    await page.addStyleTag({ path: 'components/com_breezingformsng/themes/quickmode-bootstrap5/system.css' });
    await page.addStyleTag({ path: 'media/com_breezingformsng/css/bfng-widgets.css' });
    await page.addStyleTag({ path: 'media/com_breezingformsng/css/site/quickmode-debug-bar.css' });
    await page.addStyleTag({ path: 'media/breezingforms/themes-bootstrap5/vcmb_j5b/theme.css' });

    const positions = await page.evaluate(() => {
        const label = document.querySelector('.form-label').getBoundingClientRect();
        const phone = document.querySelector('.iti').getBoundingClientRect();
        const debug = document.querySelector('.bfng-debug-field').getBoundingClientRect();

        return { label, phone, debug };
    });
    expect(positions.phone.left).toBeGreaterThan(positions.label.right);
    expect(positions.debug.left).toBeGreaterThan(positions.label.right);
});
