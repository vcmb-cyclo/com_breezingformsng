import { execFileSync } from 'node:child_process';
import { test, expect } from '@playwright/test';

test('upload validation identifies the file, limit and allowed extensions as text', async ({ page }) => {
    const alerts = [];
    page.on('dialog', (dialog) => { alerts.push(dialog.message()); dialog.accept(); });
    await page.setContent(`<span id="bfUploadContainer5"><button type="button" id="bfPickFiles5">Choose</button></span>
        <div id="bfFlashFileQueue5"></div><div id="bfFileQueue"></div>`);
    await page.addScriptTag({ content: 'var bfUploaders = []; var bfFlashUploadersLength = 0;' });
    await page.addScriptTag({ path: 'media/com_breezingformsng/js/site/quickmode-upload.js' });
    await page.evaluate(() => window.bfCreateUploader({
        elementId: 5, formId: 1, fieldName: 'f', ticket: 't', url: '/', cancelImage: '', extensions: ['jpg', 'png'],
        maxBytes: 4, multiple: true, hideWhenFull: false,
        messages: {
            choose: 'Choose', cancel: 'Cancel', failed: 'Failed',
            tooLarge: 'File %1$s exceeds %2$s bytes', extension: 'File %1$s: allowed %2$s',
        },
    }));

    const input = page.locator('#bfUploadInput5');
    await input.setInputFiles({ name: 'a%2$s<img>.jpg', mimeType: 'image/jpeg', buffer: Buffer.from('12345') });
    await input.setInputFiles({ name: 'b<img>.exe', mimeType: 'application/octet-stream', buffer: Buffer.from('1') });

    await expect.poll(() => alerts).toEqual([
        'File a%2$s<img>.jpg exceeds 4 bytes',
        'File b<img>.exe: allowed jpg, png',
    ]);
    await expect(page.locator('.bfFileQueueItem')).toHaveCount(0);
    expect(await page.evaluate(() => window.bfFlashUploadersLength)).toBe(0);
});

test('standard file validation escapes filenames before showing an inline error', async ({ page }) => {
    const php = String.raw`require 'components/com_breezingformsng/src/Service/Rendering/FileExtensionsCheckBuilder.php'; $row = (object) ['id'=>5, 'type'=>'File Upload', 'data2'=>'jpg,png', 'page'=>1]; [$script] = (new Vcmb\Component\BreezingformsNG\Site\Service\Rendering\FileExtensionsCheckBuilder())->build([$row], 1, json_encode('File %1$s: allowed %2$s'), true); echo $script;`;
    const script = execFileSync('php', ['-r', php], { encoding: 'utf8' });
    await page.setContent('<input id="ff_elem5"><div id="error"></div>');
    await page.locator('#ff_elem5').fill('C:\\fakepath\\<img src=x>.exe');
    const result = await page.evaluate((generated) => {
        window.bfUseErrorAlerts = true;
        window.ff_currentpage = 1;
        window.bfShowErrors = (message) => { document.querySelector('#error').innerHTML = message; };
        return new Function(`${generated}; return checkFileExtensions();`)();
    }, script);

    expect(result).toBe(false);
    await expect(page.locator('#error')).toHaveText('File <img src=x>.exe: allowed jpg, png');
    await expect(page.locator('#error img')).toHaveCount(0);
});
