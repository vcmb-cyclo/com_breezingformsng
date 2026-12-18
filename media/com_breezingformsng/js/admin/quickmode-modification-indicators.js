import { indexQuickmodeTree, quickmodeNodeIsModified, createQuickmodeModificationCheck } from 'com_breezingformsng.quickmode-history';

/** Attach the editor's property and tree change indicators to its app instance. */
export function installQuickmodeModificationIndicators(appScope, history) {
    var originalPropertyFields = new Map();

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
                return Number(properties.submittedScriptCondidtion) > 0;
            case 'bfQuickModeElementClass':
                return Number(properties.initCondition) > 0 || Number(properties.actionCondition) > 0;
            default:
                return false;
        }
    };

    // Debug mode only: a field with a library or custom validation gets a "V".
    appScope.nodeShowsValidationMark = function (node) {
        var properties = node.properties || {};

        return Boolean(window.BFQMConfig && window.BFQMConfig.debugMode)
            && appScope.getNodeClass(node) === 'bfQuickModeElementClass'
            && Number(properties.validationCondition) > 0;
    };

    // The marks are real elements, not a pseudo-element, so each can carry its tooltip.
    appScope.syncTreeMarks = function (anchor, node) {
        if (!anchor) {
            return;
        }

        anchor.querySelectorAll('.bfng-tree-mark').forEach(function (mark) { mark.remove(); });
        [
            ['V', 'validation', appScope.nodeShowsValidationMark(node), 'COM_BREEZINGFORMSNG_QM_TREE_MARK_VALIDATION'],
            ['S', 'script', appScope.nodeShowsScriptMark(node), 'COM_BREEZINGFORMSNG_QM_TREE_MARK_SCRIPT']
        ].forEach(function (definition) {
            if (!definition[2]) {
                return;
            }

            var mark = document.createElement('span');
            var label = Joomla.Text._(definition[3]);

            mark.className = 'bfng-tree-mark bfng-tree-mark--' + definition[1];
            mark.textContent = definition[0];
            mark.title = label;
            mark.setAttribute('aria-label', label);
            anchor.appendChild(mark);
        });
    };

    appScope.refreshScriptBadge = function () {
        var badge = document.getElementById('bfScriptBadge');
        var selected = appScope.selectedTreeElement;

        if (!badge) {
            return;
        }

        var properties = selected && appScope.getNodeClass(selected) === 'bfQuickModeElementClass'
            ? selected.properties || {}
            : {};
        var names = [['initCondition', 'bfInitScript'], ['actionCondition', 'bfActionScript']]
            .filter(function (script) { return Number(properties[script[0]]) > 0; })
            .map(function (script) {
                return document.querySelector('#' + script[1] + ' legend').textContent.trim();
            });

        badge.hidden = names.length === 0;
        badge.textContent = String(names.length);
        badge.title = names.join(', ');
        badge.setAttribute('aria-label', names.join(', '));
    };

    // The number of rules of the selected field (required, library or custom validation)
    // on the Validation tab; the tooltip names them.
    appScope.refreshValidationBadge = function () {
        var badge = document.getElementById('bfValidationBadge');
        var selected = appScope.selectedTreeElement;

        if (!badge) {
            return;
        }

        var properties = selected && appScope.getNodeClass(selected) === 'bfQuickModeElementClass'
            ? selected.properties || {}
            : {};
        var names = [];

        if (properties.required) {
            names.push(Joomla.Text._('COM_BREEZINGFORMSNG_ELEMENT_VALIDATION_REQUIRED'));
        }

        if (Number(properties.validationCondition) === 1) {
            var script = ((appScope.elementScripts || {}).validation || []).find(function (candidate) {
                return String(candidate.id) === String(properties.validationId);
            });

            names.push(script ? String(script.title || script.name) : Joomla.Text._('COM_BREEZINGFORMSNG_LIBRARY'));
        } else if (Number(properties.validationCondition) === 2) {
            names.push(Joomla.Text._('COM_BREEZINGFORMSNG_CUSTOM'));
        }

        badge.hidden = names.length === 0;
        badge.textContent = String(names.length);
        badge.title = names.join(', ');
        badge.setAttribute('aria-label', names.join(', '));
    };

    appScope.refreshModificationIndicators = function () {
        appScope.refreshHtmlModificationIndicators();
        appScope.refreshScriptBadge();
        appScope.refreshValidationBadge();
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

                appScope.syncTreeMarks(anchors.get(0), node);
                anchors
                    .toggleClass('bfng-tree-modified', appScope.nodeIsModified(node, check)
                        || (node === appScope.selectedTreeElement && history.isPanelEdited()))
                    .toggleClass('bfng-tree-modified-parent', holdsChange(node))
                    .toggleClass('bfng-tree-script', appScope.nodeShowsScriptMark(node));
            }
        });
    };
}
