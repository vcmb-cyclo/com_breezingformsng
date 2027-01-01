/**
 * @package BreezingFormsNG
 * @copyright Copyright (C) 2026 by XDA+GIL
 * @license GNU General Public License version 2 or later; see LICENSE.txt
 */

/*
 * Reads what the server answered to a form sent in the background by the
 * OnePage theme. An HTTP 200 says nothing by itself: only the status the
 * submission writes in its reply does.
 *
 * success      status 0
 * saved        a record was stored, then something failed
 * notice       display a final message without running success actions
 * refused      nothing was stored, the server says why
 * unconfirmed  the reply says nothing about the submission
 */
/* exported bfSubmitReply */
var bfSubmitReply = (function () {
    function read(html) {
        // A parsed document runs no script and loads nothing.
        var reply = new DOMParser().parseFromString(String(html || ''), 'text/html');

        function value(name) {
            var field = reply.querySelector('input[type="hidden"][name="' + name + '"]');

            return field ? field.value : '';
        }

        if (value('ff_form_submitted') === '1' && value('ff_status') !== '') {
            if (value('ff_status') === '0') {
                return { outcome: 'success', message: value('ff_message') };
            }

            return {
                outcome: value('ff_record_id') !== '' ? 'saved' : 'refused',
                message: value('ff_message')
            };
        }

        var notice = reply.querySelector('[data-bfng-notice]');
        if (notice) {
            return { outcome: 'notice', message: notice.textContent.trim() };
        }

        var refusal = reply.querySelector('[data-bfng-refusal]');

        if (refusal) {
            return { outcome: 'refused', message: refusal.textContent.trim() };
        }

        return { outcome: 'unconfirmed', message: '' };
    }

    return { read: read };
})();
