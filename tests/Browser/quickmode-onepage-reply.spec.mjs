import { test, expect } from '@playwright/test';

const SCRIPT = 'media/com_breezingformsng/js/site/quickmode-onepage-reply.js';

const submitted = (status, recordId, message) => `<!DOCTYPE html><html><body><form name="ff_submitform">
    <input type="hidden" name="ff_record_id" value="${recordId}"/>
    <input type="hidden" name="ff_status" value="${status}"/>
    <input type="hidden" name="ff_message" value="${message}"/>
    <input type="hidden" name="ff_form_submitted" value="1"/>
    </form><script>window.replyRan = true; document.ff_submitform.submit();</script></body></html>`;

const read = async (page, html) => {
    await page.setContent('<p>form page</p>');
    await page.addScriptTag({ path: SCRIPT });

    return page.evaluate((reply) => ({ ...window.bfSubmitReply.read(reply), ran: window.replyRan === true }), html);
};

for (const [title, html, expected] of [
    ['a status of zero', submitted(0, 12, 'Form successfully submitted'), { outcome: 'success', message: 'Form successfully submitted' }],
    ['a failure after the record was stored', submitted(5, 12, 'Mail &quot;x&quot; failed'), { outcome: 'saved', message: 'Mail "x" failed' }],
    ['a failure with no record', submitted(7, '', 'Wrong code'), { outcome: 'refused', message: 'Wrong code' }],
    ['a refusal notice', '<div class="alert alert-warning" data-bfng-refusal> Too fast </div>', { outcome: 'refused', message: 'Too fast' }],
    ['a final notice', '<div role="status" data-bfng-notice>Sent &amp; received.</div>', { outcome: 'notice', message: 'Sent & received.' }],
    ['an empty reply', '', { outcome: 'unconfirmed', message: '' }],
    ['a page with its own warnings', '<div class="alert alert-warning">Cookies</div><form><input type="hidden" name="ff_task" value="submit"></form>', { outcome: 'unconfirmed', message: '' }],
]) {
    test(`the reply reader recognises ${title}`, async ({ page }) => {
        expect(await read(page, html)).toEqual({ ...expected, ran: false });
    });
}
