/* Shared undo/redo and dirty-field indicators for administrator edit screens. */

(function () {
    'use strict';

    function initialize() {
        var options = Joomla.getOptions('com_breezingformsng.admin-edit-history') || {};
        var form = document.getElementById('adminForm');

        if (!form) {
            return;
        }

    var undo = document.getElementById(options.undoId || 'bfEditUndoButton');
    var redo = document.getElementById(options.redoId || 'bfEditRedoButton');
    var badge = document.getElementById(options.badgeId || 'bfEditDirtyBadge')
        || document.getElementById('bf-edit-script-dirty-badge')
        || document.getElementById('bf-edit-piece-dirty-badge');
    var saveTask = options.saveTask || Joomla.getOptions('com_breezingformsng.admin-form')?.saveTask;
    var restoring = false;
    var timer = null;
    var history = [];
    var index = -1;

    function editorFor(field) {
        var editor = window.Joomla?.editors?.instances?.[field.id];

        return editor && typeof editor.getValue === 'function' ? editor : null;
    }

    function valueOf(field) {
        var editor = editorFor(field);

        if (editor) {
            return editor.getValue();
        }

        if (field.type === 'checkbox' || field.type === 'radio') {
            return field.type === 'radio' ? (field.checked ? field.value : null) : field.checked;
        }

        return field.value;
    }

    function fields() {
        var wanted = options.fields || null;

        return Array.from(form.elements).filter(function (field) {
            if (!field.name || ['button', 'submit', 'reset', 'file'].includes(field.type)) {
                return false;
            }

            return !wanted || wanted.includes(field.name.replace(/^jform\[|\]$/g, ''));
        });
    }

    function state() {
        var result = {};

        fields().forEach(function (field) {
            var key = field.name.replace(/^jform\[|\]$/g, '');

            if (field.type === 'radio' && !field.checked) {
                if (!Object.prototype.hasOwnProperty.call(result, key)) {
                    result[key] = null;
                }
                return;
            }

            result[key] = valueOf(field);
        });

        return result;
    }

    function same(left, right) {
        return JSON.stringify(left) === JSON.stringify(right);
    }

    function baseline() {
        return options.initialState && Object.keys(options.initialState).length
            ? options.initialState
            : history[0] || {};
    }

    function changedCount(current) {
        var original = baseline();

        return Object.keys(current).filter(function (key) {
            return JSON.stringify(current[key]) !== JSON.stringify(original[key]);
        }).length;
    }

    function syncSaveChangeCount(count) {
        var toolbarButton = saveTask
            ? document.querySelector('joomla-toolbar-button[task="' + saveTask + '"]')
            : null;

        // A toolbar provider may expose its apply task only after the history
        // script has initialized. There is only one stay-on-screen save button
        // on these edit screens, so the suffix is a safe late-bound fallback.
        toolbarButton = toolbarButton || document.querySelector('joomla-toolbar-button[task$=".apply"]');

        if (!toolbarButton) {
            return;
        }

        toolbarButton.dataset.bfSaveCount = 'true';
        var countBadge = toolbarButton.querySelector('#bfSaveChangeCount');

        if (!countBadge) {
            countBadge = document.createElement('span');
            countBadge.id = 'bfSaveChangeCount';
            countBadge.className = 'bfng-save-change-count';
            countBadge.setAttribute('aria-live', 'polite');
            toolbarButton.append(countBadge);
        }

        countBadge.hidden = count < 1;

        if (count > 0) {
            countBadge.textContent = String(count);
            countBadge.setAttribute('aria-label', badge?.textContent || String(count));
        }
    }

    function fieldWrapper(field) {
        return field.closest('.control-group, .form-group, .bfng-field, .mb-3') || field.parentElement;
    }

    function sync() {
        var current = state();
        var count = changedCount(current);

        fields().forEach(function (field) {
            var key = field.name.replace(/^jform\[|\]$/g, '');
            var wrapper = fieldWrapper(field);
            var changed = JSON.stringify(current[key]) !== JSON.stringify(baseline()[key]);

            field.classList.toggle('bfng-edit-field-modified', changed);
            wrapper?.classList.toggle('bfng-edit-field-modified', changed);
        });

        // A button with nothing to do is hidden, not greyed out; a focus it held moves to the other one.
        var setAvailable = function (button, other, available) {
            if (!button) {
                return;
            }
            button.disabled = !available;
            button.hidden = !available;
            if (!available && document.activeElement === button) {
                (other && !other.hidden ? other : document.body).focus?.();
            }
        };
        var canUndo = index > 0;
        var canRedo = index >= 0 && index < history.length - 1;
        setAvailable(undo, redo, canUndo);
        setAvailable(redo, undo, canRedo);
        if (badge) {
            badge.hidden = count === 0;
            var label = count === 1
                ? Joomla.Text._('COM_BREEZINGFORMSNG_QM_UNSAVED_CHANGES_ONE')
                : Joomla.Text._('COM_BREEZINGFORMSNG_QM_UNSAVED_CHANGES_COUNT').replace('%d', String(count));
            if (count > 0) {
                badge.textContent = label;
            }
        }
        syncSaveChangeCount(count);
    }

    function capture() {
        if (restoring) {
            return;
        }

        var current = state();

        if (index >= 0 && same(current, history[index])) {
            sync();
            return;
        }

        history.splice(index + 1);
        history.push(JSON.parse(JSON.stringify(current)));
        index = history.length - 1;
        sync();
    }

    function queueCapture() {
        window.clearTimeout(timer);
        timer = window.setTimeout(capture, 350);
    }

    function setValue(field, value) {
        var editor = editorFor(field);

        if (editor && typeof editor.setValue === 'function') {
            editor.setValue(value == null ? '' : String(value));
        } else if (field.type === 'radio') {
            field.checked = value !== null && field.value === value;
        } else if (field.type === 'checkbox') {
            field.checked = Boolean(value);
        } else {
            field.value = value == null ? '' : value;
        }
    }

    function restore(target) {
        if (!history[target]) {
            return;
        }

        restoring = true;
        var snapshot = history[target];
        var changed = [];

        fields().forEach(function (field) {
            var key = field.name.replace(/^jform\[|\]$/g, '');

            if (Object.prototype.hasOwnProperty.call(snapshot, key)) {
                if (field.type === 'radio'
                    ? field.checked !== (snapshot[key] !== null && field.value === snapshot[key])
                    : valueOf(field) !== snapshot[key]) {
                    changed.push(field);
                }
            }
        });

        // Detect all changed radios before selecting one unchecks its siblings.
        fields().forEach(function (field) {
            var key = field.name.replace(/^jform\[|\]$/g, '');
            if (Object.prototype.hasOwnProperty.call(snapshot, key)) {
                setValue(field, snapshot[key]);
            }
        });

        index = target;
        restoring = false;
        form.dispatchEvent(new CustomEvent('breezingformsng:edit-history-restored', { detail: { fields: changed } }));
        sync();
    }

    function shortcut(event) {
        if (!(event.ctrlKey || event.metaKey) || event.altKey) {
            return;
        }

        var target = event.target instanceof Element ? event.target : null;

        if (target?.isContentEditable) {
            return;
        }

        if (event.key.toLowerCase() === 'z' && !event.shiftKey && index > 0) {
            event.preventDefault();
            restore(index - 1);
        } else if ((event.key.toLowerCase() === 'y' || (event.key.toLowerCase() === 'z' && event.shiftKey))
            && index < history.length - 1) {
            event.preventDefault();
            restore(index + 1);
        }
    }

    history.push(JSON.parse(JSON.stringify(state())));
    index = 0;
    sync();
    if (window.customElements?.whenDefined) {
        window.customElements.whenDefined('joomla-toolbar-button').then(sync);
    } else {
        window.setTimeout(sync, 0);
    }

    form.addEventListener('input', function () {
        sync();
        queueCapture();
    });
    form.addEventListener('change', function () {
        capture();
    });
    form.addEventListener('keydown', shortcut);
        undo?.addEventListener('click', function () { restore(index - 1); });
        redo?.addEventListener('click', function () { restore(index + 1); });
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', initialize);
    } else {
        initialize();
    }
})();
