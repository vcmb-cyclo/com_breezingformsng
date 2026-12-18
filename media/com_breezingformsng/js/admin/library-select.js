/**
 * @package BreezingFormsNG
 * @copyright Copyright (C) 2026 by XDA+GIL
 * @license GNU General Public License version 2 or later; see LICENSE.txt
 */

/* global Choices */

/*
 * The lists of library scripts and pieces: searchable (Choices, shipped by Joomla), with the
 * description of the selected function under the list.
 */
(function () {
    const instances = new WeakMap();
    const descriptions = new WeakMap();

    // Comment lines of a description are notes for developers, not a description.
    const describe = (text) => String(text || '')
        .replace(/\r\n/g, '\n')
        .split('\n')
        .filter((line) => !/^\s*\/\//.test(line))
        .join('\n')
        .replace(/^\n+|\n+$/g, '');

    // The title says what the function does; "package::name" goes on a second line and is searchable.
    const escapeHtml = (text) => text.replace(/[&<>"']/g, (c) => ({
        '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;',
    })[c]);

    const titleOf = (item) => {
        const title = String(item.title || '').trim();

        return title === '' || title === item.name ? item.package + '::' + item.name : title;
    };

    const release = (select) => {
        const instance = instances.get(select);

        if (instance) {
            instance.destroy();
            instances.delete(select);
        }
    };

    const enhance = (select) => {
        release(select);

        if (typeof Choices !== 'function') {
            return;
        }

        const text = (key) => Joomla.Text._(key);

        instances.set(select, new Choices(select, {
            allowHTML: false,
            shouldSort: false,
            // Upwards, the search box leaves the tabs of the editor, which cut it off.
            position: 'bottom',
            itemSelectText: '',
            searchFields: ['label', 'customProperties.key'],
            searchResultLimit: 200,
            searchPlaceholderValue: text('COM_BREEZINGFORMSNG_LIBRARY_SEARCH'),
            noResultsText: text('JGLOBAL_SELECT_NO_RESULTS_MATCH'),
            fuseOptions: { threshold: 0.2, ignoreLocation: true },
        }));
        select.closest('.choices')?.classList.add('bf-library-select');
    };

    // Replaces the entries of a list; "items" keeps the order of the library: package, then name.
    // Without a stored choice, the standard library "FF" provides the entry, not the first package.
    const fill = (select, items, selected) => {
        release(select);
        select.replaceChildren();

        const chosen = items.find((item) => String(item.id) === String(selected))
            || items.find((item) => item.package === 'FF');

        items.forEach((item) => {
            const key = item.package + '::' + item.name;
            const title = titleOf(item);
            const option = new Option(title, item.id);

            if (title !== key) {
                option.dataset.labelDescription = escapeHtml(key);
                option.dataset.customProperties = JSON.stringify({ key });
            }

            option.defaultSelected = item === chosen;
            select.append(option);
        });

        enhance(select);
    };

    // A list rendered by the server shows the description its selected option carries.
    const showDescription = (select) => {
        const host = select.closest('.choices') || select;
        let box = host.parentElement.querySelector(':scope > .bf-library-description');

        if (!box) {
            box = document.createElement('div');
            box.className = 'bf-library-description form-text';
            box.setAttribute('aria-live', 'polite');
            box.style.whiteSpace = 'pre-line';
            box.style.maxHeight = '12em';
            box.style.overflowY = 'auto';
            host.after(box);
        }

        box.textContent = describe(descriptions.get(select).get(select.value));
    };

    const start = () => {
        document.querySelectorAll('select[data-bf-library]').forEach((select) => {
            // Choices keeps only the selected option in the select: the descriptions are read before.
            descriptions.set(select, new Map(Array.from(select.options, (option) => [
                option.value,
                option.dataset.bfDescription || '',
            ])));
            enhance(select);
            showDescription(select);
            select.addEventListener('change', () => showDescription(select));
        });
    };

    window.bfLibrarySelect = { fill, enhance, release };

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', start);
    } else {
        start();
    }
}());
