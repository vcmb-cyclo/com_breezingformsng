import { indexQuickmodeTree, quickmodeNodeIsModified, createQuickmodeModificationCheck } from 'com_breezingformsng.quickmode-history';
import { JoomlaEditor } from 'editor-api';

/** Attach the editor's property and tree change indicators to its app instance. */
export function installQuickmodeModificationIndicators(appScope, history) {
    var originalPropertyFields = new Map();
    // CodeMirror edits do not dispatch native input events on the textarea.
    // Compare the six live slots before refreshing the tree and root tabs.
    if (typeof window !== 'undefined' && typeof window.setInterval === 'function') {
        var previousFormState = '';
        window.setInterval(function () {
            var state = JSON.stringify([appScope.formIndicator('S'), appScope.formIndicator('P')]);
            if (state !== previousFormState) {
                previousFormState = state;
                appScope.refreshModificationIndicators();
            }
        }, 500);
    }

    appScope.formIndicator = function (type) {
        if (typeof document === 'undefined' || !document.querySelector) { return null; }
        var slots = type === 'P'
            ? [['piece1', 'PIECE_BEFORE'], ['piece2', 'PIECE_AFTER'], ['piece3', 'PIECE_BEGIN_SUBMIT'], ['piece4', 'PIECE_END_SUBMIT']]
            : [['script1', 'SCRIPT_INIT'], ['script2', 'SCRIPT_SUBMITTED']];
        var states = slots.map(function (slot) {
            var radio = document.querySelector('[name="' + slot[0] + 'cond"]:checked');
            var saved = window.BFQMConfig?.formIndicators || {};
            if (!radio && !Object.hasOwn(saved, slot[0] + 'cond')) { return null; }
            var condition = Number(radio ? radio.value : saved[slot[0] + 'cond'] || 0);
            var field = document.querySelector('[name="' + slot[0] + 'code"]');
            var editor = field?.id ? JoomlaEditor.get(field.id) : null;
            var code = editor ? editor.getValue() : field ? field.value : saved[slot[0] + 'code'] || '';
            var warning = condition !== 2 && String(code).trim() !== '';
            var details = [];
            if (condition > 0) {
                details.push(label(condition === 1 ? (type === 'P' ? 'LIBRARY_PIECE_ACTIVE' : 'LIBRARY_ACTIVE') : (type === 'P' ? 'CUSTOM_PIECE_ACTIVE' : 'CUSTOM_ACTIVE')));
            }
            if (warning) { details.push(label('CUSTOM_INACTIVE')); }
            return { visible: condition > 0 || warning, warning: warning,
                details: details.length ? Joomla.Text._('COM_BREEZINGFORMSNG_FORMS_' + slot[1]) + ': ' + details.join('; ') : '' };
        }).filter(Boolean);
        if (!states.length) { return null; }
        return { visible: states.some(state => state.visible), warning: states.some(state => state.warning),
            details: states.map(state => state.details).filter(Boolean).join('; ') };
    };

    function propertyValue(target) {
        if (target.type === 'checkbox' || target.type === 'radio') {
            return target.checked;
        }

        return target.value;
    }

    appScope.rememberPropertyBaseline = function () {
        var selected = appScope.selectedTreeElement;

        if (!selected || originalPropertyFields.has(selected.attributes.id)) {
            return;
        }

        var values = new Map();
        JQuery('#bfQuickModeRight .bfProperties, #bfQuickModeRight .bfValidation, #bfQuickModeRight .bfAdvanced, #bfQuickModeRight .bfScripts, #bfOptionsFieldsWrap')
            .filter(function () { return this.style.display !== 'none'; })
            .find(':input[id]').filter(function () {
                // The panels of the other element types stay in the page, hidden
                // and filled by their own element: they are no part of this one.
                return !JQuery(this).parentsUntil('#bfQuickModeRight').filter(function () {
                    return this.style.display === 'none';
                }).length;
            }).each(function () {
                values.set(this.id, propertyValue(this));
            });
        originalPropertyFields.set(selected.attributes.id, values);
    };

    appScope.renamePropertyBaseline = function (formerId, id) {
        if (originalPropertyFields.has(formerId)) {
            originalPropertyFields.set(id, originalPropertyFields.get(formerId));
            originalPropertyFields.delete(formerId);
        }
    };

    appScope.rememberModifiedPropertyField = function (target) {
        if (target.hasAttribute?.('data-bf-mail-filter')) {
            return;
        }
        var selected = appScope.selectedTreeElement;
        var field = JQuery(target).closest('.bfng-field, #bfOptionsFieldsWrap .row.mb-3');

        if (!selected || !field.length) {
            return;
        }

        var values = originalPropertyFields.get(selected.attributes.id);
        var modified = values && values.has(target.id) && values.get(target.id) !== propertyValue(target);
        field.toggleClass('bfng-field-modified', Boolean(modified) && field.hasClass('bfng-field'));
        field.toggleClass('bfng-option-modified', Boolean(modified) && !field.hasClass('bfng-field'));
    };

    appScope.restoreModifiedPropertyFields = function () {
        appScope.refreshHtmlModificationIndicators();
        var selected = appScope.selectedTreeElement;
        var values = selected ? originalPropertyFields.get(selected.attributes.id) : null;

        if (!values) {
            return;
        }

        values.forEach(function (_value, key) {
            var target = document.getElementById(key);

            if (target) {
                appScope.rememberModifiedPropertyField(target);
            }
        });
    };

    appScope.refreshHtmlModificationIndicators = function () {
        var selected = appScope.selectedTreeElement;
        var original = history.baseline && selected
            ? indexQuickmodeTree(history.baseline).get(selected.attributes.id)?.node
            : null;

        document.querySelectorAll('[data-bf-html-property]').forEach(function (link) {
            var key = link.dataset.bfHtmlProperty;
            var modified = Boolean(selected && history.baseline)
                && String(selected.properties[key] || '') !== String(original?.properties[key] || '');
            link.classList.toggle('bfng-field-modified', modified);
        });
    };

    appScope.createModificationCheck = function () {
        return createQuickmodeModificationCheck(appScope, history);
    };

    appScope.nodeIsModified = function (node, check) {
        return check ? check(node) : quickmodeNodeIsModified(appScope, history, node);
    };

    // Debug mode only: a field with an initialisation or action script, or the form
    // itself with a script run after submission, gets an "S" after its name in the tree.
    appScope.nodeShowsScriptMark = function (node) {
        var properties = node.properties || {};

        if (!(window.BFQMConfig && window.BFQMConfig.debugMode)) {
            return false;
        }

        switch (appScope.getNodeClass(node)) {
            case 'bfQuickModeRootClass':
                return Number(properties.submittedScriptCondidtion) > 0
                    || (Number(properties.submittedScriptCondidtion) !== 2 && String(properties.submittedScriptCode || '').trim() !== '');
            case 'bfQuickModeElementClass':
                return Number(properties.initCondition) > 0 || Number(properties.actionCondition) > 0
                    || ['init', 'action'].some(function (prefix) {
                        return Number(properties[prefix + 'Condition']) !== 2 && String(properties[prefix + 'Code'] || '').trim() !== '';
                    });
            default:
                return false;
        }
    };

    // Debug mode only: a field with a library or custom validation gets a "V".
    appScope.nodeShowsValidationMark = function (node) {
        var properties = node.properties || {};

        return Boolean(window.BFQMConfig && window.BFQMConfig.debugMode)
            && appScope.getNodeClass(node) === 'bfQuickModeElementClass'
            && (properties.required || Number(properties.validationCondition) > 0
                || String(properties.validationCode || '').trim() !== '');
    };

    function label(key) {
        return Joomla.Text._('COM_BREEZINGFORMSNG_QM_INDICATOR_' + key);
    }

    function scriptState(properties, prefix, conditionKey, codeKey) {
        var condition = Number(properties[conditionKey]);
        var hidden = condition !== 2 && String(properties[codeKey] || '').trim() !== '';
        var details = [];

        if (condition === 1) {
            var script = ((appScope.elementScripts || {})[prefix] || []).find(function (candidate) {
                return String(candidate.id) === String(properties[prefix === 'submitted' ? 'submittedScriptId' : prefix + 'Id']);
            });
            details.push(label('LIBRARY_ACTIVE') + (script ? ': ' + String(script.title || script.name) : ''));
        } else if (condition === 2) {
            details.push(label('CUSTOM_ACTIVE'));
        }

        if (hidden) {
            details.push(label('CUSTOM_INACTIVE'));
        }

        return { visible: condition > 0 || hidden, warning: hidden, details: details.join('; ') };
    }

    appScope.nodeIndicator = function (node, type) {
        var properties = node?.properties || {};
        var nodeClass = node ? appScope.getNodeClass(node) : '';
        var element = nodeClass === 'bfQuickModeElementClass';

        if (nodeClass === 'bfQuickModeRootClass' && (type === 'S' || type === 'P')) {
            var formState = appScope.formIndicator(type);
            if (formState) { return formState; }
        }
        if (type === 'P') { return { visible: false, warning: false, details: '' }; }

        if (type === 'L') {
            var notLogged = element && Object.hasOwn(properties, 'logging') && !properties.logging;
            return { visible: notLogged, warning: notLogged, details: label('STORAGE_INACTIVE') };
        }
        if (type === 'V') {
            var validation = scriptState(element ? properties : {}, 'validation', 'validationCondition', 'validationCode');
            if (element && properties.required) {
                validation.visible = true;
                validation.details = [Joomla.Text._('COM_BREEZINGFORMSNG_ELEMENT_VALIDATION_REQUIRED'), validation.details].filter(Boolean).join('; ');
            }
            validation.details = label('VALIDATION_ACTIVE') + ': ' + validation.details;
            // A disabled custom validation alone is not an active validation.
            if (validation.warning && !properties.required && !(Number(properties.validationCondition) > 0)) {
                validation.details = label('CUSTOM_INACTIVE');
            }
            return validation;
        }
        var definitions = element
            ? [['init', 'initCondition', 'initCode', 'INIT_SCRIPT'], ['action', 'actionCondition', 'actionCode', 'ACTION_SCRIPT']]
            : nodeClass === 'bfQuickModeRootClass'
                ? [['submitted', 'submittedScriptCondidtion', 'submittedScriptCode', 'SUBMITTED_SCRIPT']] : [];
        var states = definitions.map(function (definition) {
            var state = scriptState(properties, definition[0], definition[1], definition[2]);
            state.details = state.visible ? label(definition[3]) + ': ' + state.details : '';
            return state;
        });
        return {
            visible: states.some(function (state) { return state.visible; }),
            warning: states.some(function (state) { return state.warning; }),
            details: states.map(function (state) { return state.details; }).filter(Boolean).join('; ')
        };
    };

    // The parent tree item / tab button owns keyboard focus; badges are not nested controls.
    function tooltip(host, text) {
        if (!host) {
            return;
        }
        host.title = text;
        host.setAttribute('data-bf-indicator-tooltip', text);
    }

    // Real spans expose each state to assistive technology and mouse users.
    appScope.syncTreeMarks = function (anchor, node, changeState) {
        if (!anchor) {
            return;
        }

        anchor.querySelectorAll('.bfng-tree-mark').forEach(function (mark) { mark.remove(); });
        var descriptions = [];
        var changed = changeState?.modified ?? anchor.classList?.contains('bfng-tree-modified');
        var parentChanged = changeState?.parent ?? anchor.classList?.contains('bfng-tree-modified-parent');
        if (changed || parentChanged) {
            descriptions.push(Joomla.Text._(changed
                ? 'COM_BREEZINGFORMSNG_QM_UNSAVED_CHANGES'
                : 'COM_BREEZINGFORMSNG_QM_CONTAINS_UNSAVED_CHANGES'));
        }
        if (Number(node.properties?.validationCondition) === 2
            && String(node.properties?.validationCode || '').trim() === '') {
            descriptions.push(Joomla.Text._('COM_BREEZINGFORMSNG_QM_EMPTY_CUSTOM_VALIDATION'));
        }
        if (!(window.BFQMConfig && window.BFQMConfig.debugMode)) {
            tooltip(anchor, descriptions.join('; '));
            return;
        }
        [['V', 'validation'], ['S', 'script'], ['P', 'piece'], ['L', 'storage']].forEach(function (definition) {
            var state = appScope.nodeIndicator(node, definition[0]);
            if (!state.visible) {
                return;
            }

            var mark = document.createElement('span');
            mark.className = 'bfng-tree-mark bfng-tree-mark--' + definition[1] + (state.warning ? ' bfng-indicator-warning' : '');
            mark.textContent = definition[0] + (state.warning ? '!' : '');
            mark.title = state.details;
            mark.setAttribute('aria-label', state.details);
            descriptions.push(state.details);
            anchor.appendChild(mark);
        });
        tooltip(anchor, descriptions.join('; '));
    };

    function refreshBadge(id, type) {
        var badge = document.getElementById(id);
        if (!badge) {
            return;
        }
        var selected = appScope.selectedTreeElement;
        var state = appScope.nodeIndicator(selected && appScope.getNodeClass(selected) === 'bfQuickModeElementClass' ? selected : null, type);
        badge.hidden = !state.visible || (type === 'L' && !window.BFQMConfig?.debugMode);
        badge.textContent = type + (state.warning ? '!' : '');
        badge.classList.toggle('bfng-indicator-warning', state.warning);
        badge.title = state.details;
        badge.setAttribute('aria-label', state.details);
        tooltip(badge.parentElement, !badge.hidden ? state.details : '');
    }

    appScope.refreshScriptBadge = function () { refreshBadge('bfScriptBadge', 'S'); };
    appScope.refreshValidationBadge = function () { refreshBadge('bfValidationBadge', 'V'); };
    appScope.refreshStorageBadge = function () { refreshBadge('bfStorageBadge', 'L'); };

    appScope.refreshFormBadges = function () {
        ['S', 'P'].forEach(function (type) {
            var badge = document.getElementById(type === 'S' ? 'bfFormScriptBadge' : 'bfFormPieceBadge');
            var state = appScope.formIndicator(type);
            if (!badge || !state) { return; }
            badge.hidden = !state.visible;
            badge.textContent = type + (state.warning ? '!' : '');
            badge.classList.toggle('bfng-indicator-warning', state.warning);
            badge.title = state.details;
            tooltip(badge.parentElement, state.visible ? state.details : '');
        });
    };

    appScope.refreshModificationIndicators = function () {
        appScope.refreshHtmlModificationIndicators();
        appScope.refreshScriptBadge();
        appScope.refreshValidationBadge();
        appScope.refreshStorageBadge();
        appScope.refreshFormBadges();
        var instance = JQuery('#bfElementExplorer').jstree(true);

        if (!instance) {
            return;
        }

        var check = appScope.createModificationCheck();

        // A parent of a changed node shows a lighter mark, so a change stays
        // visible when its section is folded.
        var holdsChange = function (node) {
            return appScope.treeModel.getChildren(node).some(function (child) {
                return appScope.nodeIsModified(child, check) || holdsChange(child);
            });
        };

        // Every node: redrawing one (a renamed label) drops its marker, and
        // the node left is no longer the selected one.
        instance.get_json('#', { flat: true }).forEach(function (entry) {
            var node = appScope.treeModel.find(entry.id);
            var element = node ? instance.get_node(entry.id, true) : null;

            if (element && element.children) {
                var anchors = element.children('.jstree-anchor');

                var modified = appScope.nodeIsModified(node, check)
                    || (node === appScope.selectedTreeElement && history.isPanelEdited());
                var parentModified = holdsChange(node);
                appScope.syncTreeMarks(anchors.get(0), node, { modified: modified, parent: parentModified });
                anchors
                    .toggleClass('bfng-tree-modified', modified)
                    .toggleClass('bfng-tree-modified-parent', parentModified)
                    .toggleClass('bfng-tree-script', appScope.nodeShowsScriptMark(node));
            }
        });
    };
}
