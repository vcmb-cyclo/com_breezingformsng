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

for (const scheme of ['light', 'dark']) {
    test(`vcmb_j5b centres the choice controls on their label with a readable checked state (${scheme})`, async ({ page }) => {
        await page.emulateMedia({ colorScheme: scheme });
        await page.setContent(`<!doctype html><html data-bs-theme="${scheme}"><body style="font-size:18px">
            <form class="bfQuickMode">
                <div class="form-check"><input class="form-check-input" type="radio" id="r1" checked><label for="r1" style="line-height:2">Email</label></div>
                <div class="form-check form-check-inline"><input class="form-check-input" type="checkbox" id="c1" checked><label for="c1" style="line-height:2">News</label></div>
            </form></body></html>`);
        await page.addStyleTag({ path: 'media/com_breezingformsng/themes-bootstrap5/vcmb_j5b/theme.css' });

        for (const id of ['r1', 'c1']) {
            const state = await page.evaluate((target) => {
                const input = document.getElementById(target);
                const label = document.querySelector(`label[for="${target}"]`);
                const a = input.getBoundingClientRect();
                const b = label.getBoundingClientRect();
                const channels = (value) => value.match(/[\d.]+/g).slice(0, 3).map(Number).map((v) => {
                    const c = v / 255;
                    return c <= 0.03928 ? c / 12.92 : ((c + 0.055) / 1.055) ** 2.4;
                });
                const luminance = (value) => { const [r, g, bl] = channels(value); return 0.2126 * r + 0.7152 * g + 0.0722 * bl; };
                const style = getComputedStyle(input);
                const mark = getComputedStyle(document.querySelector('.bfQuickMode')).getPropertyValue(target === 'r1' ? '--vcmb-dot' : '--vcmb-check');
                const markColour = decodeURIComponent(mark).match(/(?:stroke|fill)='(#[0-9a-f]{6}|#fff)'/i)[1];
                const hex = markColour.length === 4 ? '#ffffff' : markColour;
                const markRgb = `rgb(${parseInt(hex.slice(1, 3), 16)}, ${parseInt(hex.slice(3, 5), 16)}, ${parseInt(hex.slice(5, 7), 16)})`;
                const [high, low] = [luminance(style.backgroundColor), luminance(markRgb)].sort((x, y) => y - x);

                return {
                    centresApart: Math.abs((a.top + a.height / 2) - (b.top + b.height / 2)),
                    size: a.width / parseFloat(style.fontSize),
                    markContrast: (high + 0.05) / (low + 0.05),
                };
            }, id);

            expect(state.centresApart).toBeLessThan(2);
            expect(state.size).toBeGreaterThan(1.3);
            expect(state.markContrast).toBeGreaterThanOrEqual(4.5);
        }
    });
}

test('vcmb_j5b keeps a choice group on the line of its label although Bootstrap clears the element after a legend', async ({ page }) => {
    const directory = 'tests/Site/Service/Rendering/QuickMode/__snapshots__';
    const markup = (await Promise.all(['bootstrap_bfRadioGroup.html', 'bootstrap_bfCheckboxGroup.html']
        .map((file) => readFile(`${directory}/${file}`, 'utf8')))).join('');
    await page.setViewportSize({ width: 1536, height: 700 });
    await page.setContent(`<!doctype html><html><head><style>legend { float: left; width: 100%; } legend + * { clear: left; }</style></head>
        <body><div class="bfFormDiv"><form class="bfQuickMode">${markup}</form></div></body></html>`);
    await page.addStyleTag({ path: 'components/com_breezingformsng/themes/quickmode-bootstrap5/system.css' });
    await page.addStyleTag({ path: 'media/com_breezingformsng/themes-bootstrap5/vcmb_j5b/theme.css' });

    for (const group of await page.locator('fieldset.bf-form-group').all()) {
        const legend = await group.locator('legend').boundingBox();
        const first = await group.locator('.form-check').first().boundingBox();
        expect(Math.abs((first.y + first.height / 2) - (legend.y + legend.height / 2))).toBeLessThan(6);
    }
});
