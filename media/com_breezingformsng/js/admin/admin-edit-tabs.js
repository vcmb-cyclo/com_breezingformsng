/* Tabs of the piece and script edit screens: which one opens, and which one has to be shown. */

(function () {
    'use strict';

    var options = Joomla.getOptions('com_breezingformsng.admin-edit-tabs') || {};
    var tabs = document.getElementById('bf-edit-tabs');

    if (!tabs || !options.view) {
        return;
    }

    var storageKey = 'com_breezingformsng.editTab.' + options.view;

    // The tab is kept when the screen follows another screen of the same kind of item
    // (save, previous/next item, back from the test page) or is reloaded. Opened from
    // anywhere else, a saved item shows its code.
    function followsSameView() {
        var navigation = window.performance.getEntriesByType('navigation')[0];

        if (navigation && navigation.type === 'reload') {
            return true;
        }

        if (!document.referrer) {
            return false;
        }

        return new URL(document.referrer).searchParams.get('view') === options.view;
    }

    function show(id) {
        var panel = document.getElementById(id);

        if (panel && !panel.hasAttribute('active')) {
            tabs.activateTab(panel, false);
        }
    }

    function panelOf(element) {
        return element ? element.closest('joomla-tab-element') : null;
    }

    window.customElements.whenDefined('joomla-tab').then(function () {
        var stored = window.sessionStorage.getItem(storageKey);

        tabs.addEventListener('joomla.tab.shown', function () {
            var active = tabs.querySelector('joomla-tab-element[active]');

            if (active) {
                window.sessionStorage.setItem(storageKey, active.id);
            }
        });

        if (!options.isNew && stored && followsSameView()) {
            show(stored);
        }

        var active = tabs.querySelector('joomla-tab-element[active]');

        if (active) {
            window.sessionStorage.setItem(storageKey, active.id);
        }
    });

    // A field to correct must be in sight.
    window.bfngShowEditField = function (fieldId) {
        var field = document.getElementById(fieldId);
        var panel = panelOf(field);

        if (panel) {
            show(panel.id);
            field.focus();
        }
    };

    // Undo and redo never change a hidden field without showing its tab.
    document.getElementById('adminForm')?.addEventListener('breezingformsng:edit-history-restored', function (event) {
        var panels = (event.detail?.fields || []).map(panelOf).filter(Boolean);

        if (panels.length && !panels.some(function (panel) { return panel.hasAttribute('active'); })) {
            show(panels[0].id);
        }
    });
})();
