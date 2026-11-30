/**
 * @package BreezingFormsNG
 * @copyright Copyright (C) 2026 by XDA+GIL
 * @license GNU General Public License version 2 or later; see LICENSE.txt
 */

/*
 * The validity period of the form editor. The dates and the limit are kept on
 * the form; the page shown for a condition carries that condition, so moving or
 * renumbering the pages keeps the choice.
 */
(() => {
    const FIELDS = {
        validityOpenDate: 'bfValidityOpenDate',
        validityOpenTime: 'bfValidityOpenTime',
        validityCloseDate: 'bfValidityCloseDate',
        validityCloseTime: 'bfValidityCloseTime',
        validityBeforeMessage: 'bfValidityBeforeMessage',
        validityAfterMessage: 'bfValidityAfterMessage',
        validityFullMessage: 'bfValidityFullMessage',
        validityMaxRecords: 'bfValidityMaxRecords',
    };

    const selects = () => Array.from(document.querySelectorAll('select[data-bfng-validity-page]'));

    ['Open', 'Close'].forEach((prefix) => {
        document.getElementById(`bfValidity${prefix}Date`)?.addEventListener('input', (event) => {
            if (event.target.value === '') {
                const time = document.getElementById(`bfValidity${prefix}Time`);

                if (time) {
                    time.value = '';
                }
            }
        });
    });

    const pagesOf = (tree) => (tree?.children || []).filter((node) => node.properties?.type === 'page');

    window.bfngValidity = {
        populate(properties, tree, pageLabel = 'Page ') {
            Object.entries(FIELDS).forEach(([key, id]) => {
                const field = document.getElementById(id);

                if (field) {
                    field.value = properties[key] || '';
                }
            });

            const pages = pagesOf(tree);

            selects().forEach((select) => {
                const condition = select.dataset.bfngValidityPage;
                const message = select.options[0];

                select.replaceChildren(message);
                pages.forEach((page) => {
                    const number = String(page.properties.pageNumber);
                    const title = String(page.properties.title ?? '').trim();
                    const option = new Option(title || pageLabel + number, number);

                    // The page itself, not its number: pages can be renumbered before the save.
                    option.bfngPage = page;
                    option.selected = (page.properties.validityPages || []).includes(condition);
                    select.add(option);
                });
            });
        },

        // The limit counts the stored records: it cannot apply to a form set to store none.
        limitWithoutRecords(tree) {
            return Number(tree?.properties?.validityMaxRecords) > 0
                && document.getElementById('dbl0')?.checked === true;
        },

        save(properties, tree) {
            Object.entries(FIELDS).forEach(([key, id]) => {
                const field = document.getElementById(id);

                if (!field) {
                    return;
                }

                if (field.value) {
                    properties[key] = field.value;
                } else {
                    delete properties[key];
                }
            });

            const chosen = selects();

            if (chosen.length === 0) {
                return;
            }

            pagesOf(tree).forEach((page) => {
                const conditions = chosen
                    .filter((select) => select.selectedOptions[0]?.bfngPage === page)
                    .map((select) => select.dataset.bfngValidityPage);

                if (conditions.length > 0) {
                    page.properties.validityPages = conditions;
                } else {
                    delete page.properties.validityPages;
                }
            });
        },
    };
})();
