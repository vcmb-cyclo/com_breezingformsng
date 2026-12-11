import { quickmodeNodeIsModified } from 'com_breezingformsng.quickmode-history';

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
        JQuery('#bfQuickModeRight .bfProperties, #bfQuickModeRight .bfValidation, #bfQuickModeRight .bfAdvanced, #bfOptionsFieldsWrap')
            .filter(function () { return this.style.display !== 'none'; })
            .find(':input[id]').each(function () {
                values.set(this.id, propertyValue(this));
            });
        originalPropertyFields.set(selected.attributes.id, values);
    };

    // A node renamed by an auto-commit keeps its baseline under the new id.
    appScope.moveModifiedPropertyBaseline = function (fromId, toId) {
        if (originalPropertyFields.has(fromId)) {
            originalPropertyFields.set(toId, originalPropertyFields.get(fromId));
            originalPropertyFields.delete(fromId);
        }
    };

    appScope.rememberModifiedPropertyField = function (target) {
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

    appScope.nodeIsModified = function (node) {
        return quickmodeNodeIsModified(appScope, history, node);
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
            })
            .join(', ');

        badge.hidden = names === '';
        badge.title = names;
        badge.setAttribute('aria-label', names);
    };

    appScope.refreshModificationIndicators = function () {
        appScope.refreshScriptBadge();
        var selected = appScope.selectedTreeElement;
        var instance = JQuery('#bfElementExplorer').jstree(true);

        if (instance && selected) {
            var selectedNode = instance.get_node(selected.attributes.id, true);

            if (selectedNode && selectedNode.children) {
                selectedNode.children('.jstree-anchor')
                    .toggleClass('bfng-tree-modified', appScope.nodeIsModified(selected));
            }
        }
    };
}
