import { test, expect } from '@playwright/test';
import { execFileSync } from 'node:child_process';

// Render the stored standard script through the production linker, including
// existing installations whose database still contains plain focus() calls.
const script = execFileSync(process.env.PHP_BINARY || 'php', [
    'tests/Browser/fixtures/initial-focus.php',
], { encoding: 'utf8' });

for (const viewport of [{ width: 1280, height: 600 }, { width: 1536, height: 744 }]) {
    for (const grouped of [false, true]) {
        test(`initial focus preserves introduction ${viewport.width}, grouped=${grouped}`, async ({ page }) => {
            await page.route('**/plg_system_guidedtours/**', (route) => route.abort());
            await page.setViewportSize(viewport);
            await page.setContent('<form><h1>Introduction</h1><p style="height:1200px">Read before completing the form.</p><input name="name" value="Saved name"><div style="height:1200px"></div></form>');
            await page.addScriptTag({ content: script });
            await page.evaluate((collection) => {
                const field = document.querySelector('input');
                window.ff_getfocus(collection ? [field] : field, 'formentry');
            }, grouped);
            await expect(page.locator('input')).toBeFocused();
            await expect(page.locator('h1')).toBeInViewport();
            expect(await page.evaluate(() => window.scrollY)).toBe(0);
            await expect(page.locator('input')).toHaveValue('Saved name');

            // Explicit error focus must still bring an invalid field into view.
            await page.evaluate(() => {
                document.activeElement.blur();
                document.querySelector('input').focus();
            });
            await expect(page.locator('input')).toBeInViewport();
            expect(await page.evaluate(() => window.scrollY)).toBeGreaterThan(0);
        });
    }
}
