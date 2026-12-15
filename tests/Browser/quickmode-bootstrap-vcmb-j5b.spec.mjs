import { test, expect } from '@playwright/test';
import { readFile } from 'node:fs/promises';

for (const width of [1280, 1536, 390]) {
    test(`choice groups align with text controls at ${width}px`, async ({ page }) => {
        await page.setViewportSize({ width, height: 600 });
        const directory = 'tests/Site/Service/Rendering/QuickMode/__snapshots__';
        const markup = await Promise.all(['bootstrap_bfTextfield.html', 'bootstrap_bfRadioGroup.html', 'bootstrap_bfCheckboxGroup.html', 'bootstrap_bfCheckbox.html']
            .map((file) => readFile(`${directory}/${file}`, 'utf8')));
        await page.setContent(`<div class="bfFormDiv"><form class="bfQuickMode">${markup.join('')}</form></div>`);
        await page.addStyleTag({ path: 'components/com_breezingformsng/themes/quickmode-bootstrap5/system.css' });
        await page.addStyleTag({ path: 'media/com_breezingformsng/themes-bootstrap5/vcmb_j5b/theme.css' });
        await page.locator('#bfElemWrap42').evaluate((wrapper) => {
            const error = document.createElement('div');
            error.className = 'invalid-feedback bf-field-error d-block';
            error.textContent = 'Please enter a subject.';
            wrapper.append(error);
        });
        await page.locator('form').evaluate((form) => {
            const button = document.createElement('button');
            button.className = 'btn btn-primary bfNextButton float-end';
            button.type = 'button';
            button.textContent = 'Next';
            form.append(button);
        });
        const input = await page.locator('#ff_elem42').boundingBox();
        const error = await page.locator('.bf-field-error').boundingBox();
        expect(Math.abs(error.x - input.x)).toBeLessThan(2);
        expect(error.y).toBeGreaterThanOrEqual(input.y + input.height);
        const form = await page.locator('form').boundingBox();
        const next = await page.locator('.bfNextButton').boundingBox();
        expect(Math.abs(next.x + next.width - form.x - form.width)).toBeLessThan(2);
        for (const group of await page.locator('.nonform-control').all()) {
            const box = await group.boundingBox();
            expect(Math.abs(box.x - input.x)).toBeLessThan(2);
            expect(box.width).toBeGreaterThan(0);
        }
        await page.locator('#ff_elem49_1').uncheck();
        await expect(page.locator('#ff_elem49_1')).not.toBeChecked();
        await page.locator('#ff_elem48').check();
        await expect(page.locator('#ff_elem48')).toBeChecked();
        await page.locator('#ff_elem46').check();
        await expect(page.locator('#ff_elem46')).toBeChecked();
        await page.locator('#ff_elem46').uncheck();
        await expect(page.locator('#ff_elem46')).not.toBeChecked();
    });
}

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
    await page.addStyleTag({ path: 'media/com_breezingformsng/themes-bootstrap5/vcmb_j5b/theme.css' });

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
    await page.addStyleTag({ path: 'media/com_breezingformsng/themes-bootstrap5/vcmb_j5b/theme.css' });

    const positions = await page.evaluate(() => {
        const label = document.querySelector('.form-label').getBoundingClientRect();
        const phone = document.querySelector('.iti').getBoundingClientRect();
        const debug = document.querySelector('.bfng-debug-field').getBoundingClientRect();

        return { label, phone, debug };
    });
    expect(positions.phone.left).toBeGreaterThan(positions.label.right);
    expect(positions.debug.left).toBeGreaterThan(positions.label.right);
});
