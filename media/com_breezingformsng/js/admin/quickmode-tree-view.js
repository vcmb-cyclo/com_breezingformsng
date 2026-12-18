/**
 * Read-only projection of the QuickMode tree model into jsTree's view format.
 */
/* global BFQMConfig */
export function createQuickmodeTreeView(appScope) {
    function elementTypeIcon(node) {
        var option = appScope.treeModel.getElementTypeOption(node);

        return option && JQuery('#bfElementType option[value="' + option + '"]').length
            ? 'bfng-tree__icon bfng-type-icon--' + option
            : null;
    }

    // The properties title is a reliable fallback while data.title is waiting
    // for the selected panel to be committed.
    function nodeLabel(node, type) {
        var title = (node.data && node.data.title)
            || (node.properties && node.properties.title)
            || node.attributes.id;
        var debugId = 0;

        if (BFQMConfig.debugMode) {
            debugId = type === 'root'
                ? parseInt(BFQMConfig.formId, 10) || 0
                : (type === 'element' ? parseInt(node.properties && node.properties.dbId, 10) || 0 : 0);
        }

        return debugId > 0 ? debugId + ' - ' + title : title;
    }

    function toJsTreeNode(node, check = appScope.createModificationCheck()) {
        var type = appScope.treeModel.getNodeType(node) || 'default';
        var properties = node.properties || {};
        var hasEmptyCustomValidation = Number(properties.validationCondition) === 2
            && String(properties.validationCode || '').trim() === '';

        var classes = [];
        if (hasEmptyCustomValidation) {
            classes.push('bfng-tree-validation-error');
        }
        if (appScope.nodeIsModified(node, check)) {
            classes.push('bfng-tree-modified');
        }
        if (appScope.nodeShowsScriptMark(node)) {
            classes.push('bfng-tree-script');
        }

        return {
            id: node.attributes.id,
            text: nodeLabel(node, type),
            icon: elementTypeIcon(node) || (node.data && node.data.icon) || true,
            a_attr: classes.length ? Object.assign({ class: classes.join(' ') }, hasEmptyCustomValidation ? {
                title: Joomla.Text._('COM_BREEZINGFORMSNG_QM_EMPTY_CUSTOM_VALIDATION')
            } : {}) : {},
            type: type,
            state: { opened: node.state !== 'close' },
            children: appScope.treeModel.getChildren(node).map(child => toJsTreeNode(child, check))
        };
    }

    appScope.updateElementIdBadge = function () {
        var badge = document.getElementById('bfElementIdBadge');
        var selected = appScope.selectedTreeElement;
        var dbId = selected && selected.properties ? parseInt(selected.properties.dbId, 10) || 0 : 0;

        if (!badge) {
            return;
        }

        badge.textContent = '#' + dbId;
        badge.hidden = !BFQMConfig.debugMode || dbId < 1;
    };

    window.addEventListener('bfqm:debug', function () {
        appScope.updateElementIdBadge();

        var instance = JQuery('#bfElementExplorer').jstree(true);

        if (!instance) {
            return;
        }

        (function relabel(node) {
            var id = node.attributes.id;

            if (instance.get_node(id)) {
                instance.set_text(id, nodeLabel(node, appScope.treeModel.getNodeType(node) || 'default'));
            }

            appScope.treeModel.getChildren(node).forEach(relabel);
        }(appScope.dataObject));

        // Renaming redraws the rows: set the marks afterwards.
        appScope.refreshModificationIndicators();
    });

    // An element's name is its node id: jsTree must learn the new one at once,
    // without a refresh, which would take the focus away from the panel.
    appScope.renameTreeNode = function (formerId, id) {
        var instance = JQuery('#bfElementExplorer').jstree(true);

        appScope.renamePropertyBaseline(formerId, id);

        if (!instance || !instance.set_id(formerId, id)) {
            return;
        }

        // set_id() leaves the anchor under the former id.
        instance.get_node(id).a_attr.id = id + '_anchor';
        instance.get_node(id, true).children('.jstree-anchor').attr('id', id + '_anchor');
    };

    appScope.refreshTree = function (onComplete) {
        appScope.history.capture();
        var instance = JQuery('#bfElementExplorer').jstree(true);
        if (instance) {
            instance.settings.core.data = [toJsTreeNode(appScope.dataObject)];
            // jsTree rebuilds its model asynchronously; nodes created just before
            // refresh are not reliably selectable until refresh.jstree fires.
            if (typeof onComplete === 'function') {
                JQuery('#bfElementExplorer').one('refresh.jstree', onComplete);
            }
            instance.refresh();
        } else if (typeof onComplete === 'function') {
            onComplete();
        }
    };

    appScope.selectTreeBranch = function (id) {
        var instance = JQuery('#bfElementExplorer').jstree(true);
        if (instance) {
            instance.deselect_all();
            instance.select_node(id);
        }
    };

    return { nodeLabel: nodeLabel, toJsTreeNode: toJsTreeNode };
}
