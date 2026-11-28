/**
 * @package BreezingFormsNG
 * @copyright Copyright (C) 2026 by XDA+GIL
 * @license GNU General Public License version 2 or later; see LICENSE.txt
 */

/* The finalize code has its own form: the toolbar saves it with the rule. */
(() => {
    const form = document.getElementById('adminForm');
    const field = form?.querySelector('input[name="finalizeCode"]');

    field && form.addEventListener('submit', () => {
        const editor = window.Joomla?.editors?.instances?.finalizeCode;

        if (editor) {
            field.value = editor.getValue();
            field.disabled = false;
        }
    });
})();

/* The name of a new table is only asked for when a new table is chosen. */
(() => {
    const block = document.getElementById('bf-integrator-new-table');
    const choice = document.querySelector('select[name="reference_table"]');

    if (!block || !choice) {
        return;
    }

    const name = block.querySelector('input[name="new_table_name"]');
    const show = () => {
        const asked = choice.value === '*new*';

        block.hidden = !asked;
        name.disabled = !asked;
        name.required = asked;
    };

    choice.addEventListener('change', show);
    show();
})();
