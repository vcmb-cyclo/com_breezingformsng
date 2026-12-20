/** QuickMode tree model adapters, selection, context menus and keyboard interaction. */
/* global BFQMConfig */
import { JoomlaEditor } from 'editor-api';
import { getTreeKeyCommand } from 'com_breezingformsng.quickmode-tree-model';
import { createQuickmodeTreeView } from 'com_breezingformsng.quickmode-tree-view';
import { initializeQuickmodeSearch } from 'com_breezingformsng.quickmode-search';
import { createQuickmodeClipboard } from 'com_breezingformsng.quickmode-clipboard';
import { parseFragment, serializeFragment } from 'com_breezingformsng.quickmode-fragment-transfer';

export function installQuickmodeTreeMethods(appScope) {
    // Polite announcement for assistive technology (#bfTreeLiveRegion).
    appScope.announceTree = function (message) {
        var region = document.getElementById('bfTreeLiveRegion');

        if (region) {
            region.textContent = '';
            region.textContent = message;
        }
    };
    appScope.normalizeQuickModeIcons = function (item) {
        if (!item) {
            return;
        }

        if (item.data && item.data.icon) {
            item.data.icon = item.data.icon.replace(/\\/g, '/');

            var iconFile = item.data.icon.match(/icon_[^/'"\\]+\.png$/);
            if (iconFile) {
                item.data.icon = appScope.quickModeIconBase + iconFile[0];
            }
        }

        if (item.children) {
            for (var i = 0; i < item.children.length; i++) {
                appScope.normalizeQuickModeIcons(item.children[i]);
            }
        }
    };

    appScope.normalizeQuickModeIcons(appScope.dataObject);

    /**
     Helper methods
     */
    appScope.getNodeClass = function (node) {
        // A DOM element also has an `.attributes` property (its NamedNodeMap),
        // so that alone can't tell it apart from our own JSON tree node - only
        // a real DOM node has `.nodeType`. jTree's onselect() callback passes
        // the <li> DOM element, which must always be resolved through find().
        var item = node && node.attributes && !node.nodeType
            ? node
            : appScope.treeModel.find(JQuery(node).attr('id'));

        return appScope.treeModel.getNodeClass(item).split(' ')[0] || '';
    };

    appScope.setProperties = function (node, props) {
        var item = appScope.treeModel.find(JQuery(node).attr('id'));

        if (item) {
            item.properties = props;
        }
    };

    appScope.getProperties = function (node) {
        var item = node && node.attributes && !node.nodeType
            ? node
            : appScope.treeModel.find(JQuery(node).attr('id'));

        return item && item.properties ? item.properties : null;
    };

    /**
     searches for the id in a given object item.
     */
    appScope.findDataObjectItem = function (id, startObj) {
        return appScope.treeModel.find(id, startObj || appScope.dataObject);
    };

    appScope.getItemsFlattened = function (startObj, arr) {
        appScope.treeModel.getElements(startObj || appScope.dataObject, arr);
    };

    appScope.replaceDataObjectItem = function (id, replacement, startObj) {
        return appScope.treeModel.replace(id, replacement);
    };

    /**
     searches for the id in a given object item and deletes it.
     returns the deleted child.
     */
    appScope.deleteDataObjectItem = function (id, startObj, previous) {
        var result = appScope.treeModel.remove(id);

        return result ? result.node : null;
    };

    appScope.moveDataObjectItem = function (sourceId, targetId, index, obj) {
        var result = appScope.treeModel.move(sourceId, targetId, 'inside', index);

        if (result) {
            appScope.history.recordMove(sourceId);
        }

        if (result && appScope.treeModel.getNodeType(result.parent) === 'root') {
            appScope.treeModel.renumberPages(BFQMConfig.labels['COM_BREEZINGFORMSNG_PAGE']);
        }

        return Boolean(result);
    };

    appScope.insertElementInto = function (source, target, keepNames) {
        if (source && target) {
            appScope.treeModel.recreateIds(source, keepNames);

            return Boolean(appScope.treeModel.insert(target.attributes.id, source));
        }

        return false;
    };

    appScope.recreatedIds = function (startObj) {
        return appScope.treeModel.recreateIds(startObj);
    };
}

export function initializeQuickmodeTreeController(appScope) {
    var history = appScope.history;
    var storage = null;

    try {
        storage = window.localStorage;
    } catch {
        // Storage blocked by the browser: the copy stays in this page.
    }

    var clipboard = createQuickmodeClipboard({
        storage: storage,
        key: 'com_breezingformsng.quickmode.clipboard.' + BFQMConfig.siteRoot,
        formId: parseInt(BFQMConfig.formId, 10) || 0
    });

    // jsTree receives a fresh read-only projection of the canonical tree.
    var treeView = createQuickmodeTreeView(appScope);
    initializeQuickmodeSearch(appScope, JoomlaEditor);

    // Keyboard equivalents of drag and drop and of the right click:
    // Alt+ArrowUp / Alt+ArrowDown move the focused node one step,
    // Shift+F10 / ContextMenu open the context menu. jsTree supplies
    // the tree, treeitem, aria-expanded and aria-selected semantics
    // and the arrow-key navigation itself.
    function moveTreeNodeByKeyboard(instance, event, direction) {
        event.preventDefault();

        var node = instance.get_node(event.currentTarget);
        var destination = node ? appScope.treeModel.getKeyboardMove(node.id, direction) : null;

        if (!destination) {
            return;
        }

        var movedId = node.id;
        var movedText = instance.get_text(node);

        if (!appScope.moveDataObjectItem(movedId, destination.parentId, destination.index, appScope.dataObject)) {
            return;
        }

        var parent = appScope.treeModel.getParent(movedId);
        var siblings = appScope.treeModel.getChildren(parent);

        appScope.refreshTree(function () {
            var anchor = instance.get_node(movedId, true).children('.jstree-anchor');

            if (anchor.length) {
                anchor.trigger('focus');
            }

            appScope.announceTree(
                Joomla.Text._('COM_BREEZINGFORMSNG_QM_TREE_MOVED')
                    .replace('%1$s', movedText)
                    .replace('%2$d', siblings.indexOf(appScope.treeModel.find(movedId)) + 1)
                    .replace('%3$d', siblings.length)
            );
        });
    }

    function treeKeyboardHandler(command) {
        return function (event) {
            if (getTreeKeyCommand({ key: event.key, altKey: event.altKey, shiftKey: event.shiftKey, ctrlKey: event.ctrlKey, metaKey: event.metaKey }) !== command) {
                return;
            }

            if (command === 'context-menu') {
                event.preventDefault();
                this.show_contextmenu(event.currentTarget);

                return;
            }

            moveTreeNodeByKeyboard(this, event, command === 'move-up' ? 'up' : 'down');
        };
    }

    JQuery('#bfElementExplorer').jstree({
        core: {
            keyboard: {
                // Merged with jsTree's own bindings; the numeric key is the
                // ContextMenu key, which jsTree has no name for.
                'alt-up': treeKeyboardHandler('move-up'),
                'alt-down': treeKeyboardHandler('move-down'),
                'shift-f10': treeKeyboardHandler('context-menu'),
                '93': treeKeyboardHandler('context-menu')
            },
            data: [treeView.toJsTreeNode(appScope.dataObject)],
            multiple: false,
            check_callback: function (operation, node, node_parent) {
                if (operation !== 'move_node') {
                    return true;
                }

                var sourceItem = appScope.treeModel.find(node.id);
                var targetItem = appScope.treeModel.find(node_parent.id);

                return Boolean(sourceItem && targetItem && appScope.treeModel.canContain(targetItem, sourceItem));
            },
            themes: { name: 'default', icons: true, dots: true }
        },
        types: {
            'default': {},
            root: {},
            page: {},
            section: {},
            element: {}
        },
        plugins: ['types', 'dnd', 'contextmenu'],
        contextmenu: {
            items: function (node) {
                var item = appScope.treeModel.find(node.id);
                var itemType = appScope.treeModel.getNodeType(item);
                var menuItems = {};

                menuItems.rename = {
                    label: Joomla.Text._('COM_BREEZINGFORMSNG_QM_TREE_RENAME'),
                    icon: 'icon-pencil-alt',
                    action: function () {
                        renameFromMenu(node.id);
                    }
                };

                if (itemType === 'section' || itemType === 'page' || itemType === 'element') {
                    menuItems.addElement = {
                        label: Joomla.Text._('COM_BREEZINGFORMSNG_QM_TREE_ADD_ELEMENT'),
                        icon: 'icon-plus',
                        action: function () {
                            addElementFromMenu(node.id);
                        }
                    };
                }

                menuItems.copy = {
                    label: Joomla.Text._('COM_BREEZINGFORMSNG_QM_TREE_COPY'),
                    icon: 'icon-copy',
                    action: function () {
                        appScope.history.commitCurrent();
                        clipboard.copy(item);
                        copyToSystemClipboard(serializeFragment(item));
                    }
                };

                menuItems.paste = {
                    label: Joomla.Text._('COM_BREEZINGFORMSNG_QM_TREE_PASTE'),
                    icon: 'icon-clipboard',
                    action: function () {
                        pasteFromMenu(item, itemType);
                    }
                };

                if (itemType !== 'root') {
                    menuItems.remove = {
                        label: Joomla.Text._('COM_BREEZINGFORMSNG_QM_TREE_DELETE'),
                        icon: 'icon-trash',
                        action: function () {
                            var formerSelectedId = appScope.selectedTreeElement
                                && appScope.selectedTreeElement.attributes.id;
                            var parentNode = appScope.treeModel.getParent(node.id);
                            var siblings = parentNode ? parentNode.children : [];
                            var position = siblings.findIndex(function (child) {
                                return child.attributes.id === node.id;
                            });

                            appScope.selectedTreeElement = null;
                            appScope.deleteDataObjectItem(node.id, appScope.dataObject);
                            appScope.treeModel.renumberPages(BFQMConfig.labels['COM_BREEZINGFORMSNG_PAGE']);

                            // The right-hand panel must show the new current element, not
                            // the deleted one: keep the previous selection when it survived,
                            // otherwise the next sibling, the previous one, then the parent.
                            var neighbour = siblings[position] || siblings[position - 1] || parentNode;
                            var nextId = formerSelectedId && appScope.treeModel.find(formerSelectedId)
                                ? formerSelectedId
                                : neighbour.attributes.id;

                            appScope.refreshTree(function () {
                                appScope.selectTreeBranch(nextId);
                            });
                        }
                    };
                }

                return menuItems;
            }
        }
    })
        .on('select_node.jstree', function (e, data) {
            // Auto-commit the previously selected node's currently
            // displayed field values into the in-memory tree before
            // switching away - populateXProperties() below overwrites
            // those same fields from the tree, so without this any
            // edit not yet pushed via the (now removed) inline "save"
            // buttons would silently be lost on every node change.
            var node = appScope.treeModel.find(data.node.id);

            // The badge reads the panel before and after it changes node:
            // two selections can follow each other faster than its timer.
            window.dispatchEvent(new CustomEvent('bfqm:leaving'));

            if (appScope.selectedTreeElement && appScope.selectedTreeElement !== node) {
                switch (appScope.getNodeClass(appScope.selectedTreeElement)) {
                    case 'bfQuickModeRootClass':
                        appScope.saveFormProperties();
                        break;
                    case 'bfQuickModeSectionClass':
                        appScope.saveSectionProperties();
                        break;
                    case 'bfQuickModeElementClass':
                        appScope.saveSelectedElementProperties();
                        break;
                    case 'bfQuickModePageClass':
                        appScope.savePageProperties();
                        break;
                }

                // Saving a label changes the canonical tree model, but
                // jsTree keeps its already-rendered text until explicitly
                // updated; set_text preserves the current selection. The
                // id may have changed: renameTreeNode() already followed.
                var instance = JQuery('#bfElementExplorer').jstree(true);
                var savedId = appScope.selectedTreeElement.attributes.id;

                if (instance && instance.get_node(savedId)) {
                    instance.set_text(
                        savedId,
                        treeView.nodeLabel(
                            appScope.selectedTreeElement,
                            appScope.treeModel.getNodeType(appScope.selectedTreeElement) || 'default'
                        )
                    );
                }
            }

            if (!appScope.history.isPanelEdited()) {
                appScope.history.absorbDefaults();
                appScope.history.absorbNormalization();
            }

            appScope.selectedTreeElement = node;
            appScope.history.setPanelEdited(false);
            JQuery('#bfQuickModeRight .bfng-field-modified, #bfQuickModeRight .bfng-option-modified')
                .removeClass('bfng-field-modified bfng-option-modified');
            appScope.toggleOptionsTab(appScope.getNodeClass(node) === 'bfQuickModeRootClass');
            appScope.history.capture();
            switch (appScope.getNodeClass(node)) {
                case 'bfQuickModeRootClass':
                    appScope.toggleProperties('bfFormProperties');
                    appScope.toggleAdvanced('bfFormAdvanced');
                    appScope.toggleValidation('bfFormValidation');
                    appScope.populateFormProperties();
                    break;
                case 'bfQuickModeSectionClass':
                    appScope.toggleProperties('bfSectionProperties');
                    appScope.toggleAdvanced('bfSectionAdvanced');
                    appScope.toggleValidation(null);
                    appScope.populateSectionProperties();
                    break;
                case 'bfQuickModeElementClass':
                    appScope.toggleProperties('bfElementProperties');
                    appScope.toggleAdvanced('bfElementAdvanced');
                    appScope.populateSelectedElementProperties();
                    appScope.toggleValidation('bfElementValidationPanel');
                    appScope.updateElementIdBadge();
                    break;
                case 'bfQuickModePageClass':
                    appScope.toggleProperties('bfPageProperties');
                    appScope.toggleAdvanced('bfPageAdvanced');
                    appScope.toggleValidation(null);
                    appScope.populatePageProperties();
                    JQuery('#bfAdvancedSaveButton').css('display', 'none');
                    JQuery('#bfAdvancedSaveButtonTop').css('display', 'none');
                    break;
            }
            appScope.toggleScripts(appScope.getNodeClass(node) === 'bfQuickModeElementClass');
            appScope.rememberPropertyBaseline();
            appScope.restoreModifiedPropertyFields();
            appScope.refreshModificationIndicators();
            window.dispatchEvent(new CustomEvent('bfqm:selected'));
        })
        .on('ready.jstree', function () {
            // core.worker (on by default) parses the initial data
            // asynchronously, so the root isn't reliably selectable
            // immediately after the .jstree(...) call below returns -
            // only once ready.jstree actually fires.
            appScope.selectTreeBranch('bfQuickModeRoot');
        })
        .on('open_node.jstree', function (e, data) {
            // jsTree fires open_node.jstree for every expanded node
            // whenever it (re)builds its DOM - the initial render, and
            // every refreshTree() afterwards (e.g. after the auto-save-
            // on-switch path above triggers one) - not just on a real
            // user click. A node with no .state at all is already
            // implicitly "open" (see treeView.toJsTreeNode()'s state.opened),
            // so only write when this is a genuine close->open
            // transition; writing 'open' unconditionally would add a
            // brand new key to dataObject on every such replay, falsely
            // tripping the "unsaved changes" badge even though nothing
            // was edited.
            var source = appScope.treeModel.find(data.node.id);
            if (source && source.state === 'close') {
                source.state = 'open';
            }
        })
        .on('close_node.jstree', function (e, data) {
            var source = appScope.treeModel.find(data.node.id);
            if (source && source.state !== 'close') {
                source.state = 'close';
            }
        })
        .on('move_node.jstree', function (e, data) {
            appScope.moveDataObjectItem(data.node.id, data.parent, data.position, appScope.dataObject);
            appScope.refreshTree();
        });

    // The field that names each kind of node in the tree.
    var treeTitleFields = {
        root: 'bfFormTitle', page: 'bfPageTitle', section: 'bfSectionTitle', element: 'bfElementLabel'
    };

    // Adds the chosen type inside a container or after the selected element.
    function addElementFromMenu(sectionId) {
        var instance = JQuery('#bfElementExplorer').jstree(true);

        if (!appScope.selectedTreeElement || appScope.selectedTreeElement.attributes.id !== sectionId) {
            instance.deselect_all(true);
            instance.select_node(sectionId);
        }

        // After the menu has closed and given the focus back to the tree.
        setTimeout(function () {
            document.getElementById('bfElementType').dispatchEvent(new CustomEvent('bfng:type-pick', {
                detail: {
                    anchor: instance.get_node(sectionId, true).children('.jstree-anchor')[0],
                    choose: function (selected) {
                        var id = 'bfQuickMode' + (Math.floor(Math.random() * 10000000));
                        var obj = appScope.buildElement(selected, id);

                        if (obj) {
                            appScope.createTreeItem(obj, function () {
                                appScope.selectTreeBranch(id);
                            });
                        }
                    }
                }
            }));
        }, 50);
    }

    // The copy also goes to the system clipboard, as text, to be pasted on another site. When
    // the browser refuses (no secure page, no permission), the copy of this site is the one to
    // paste, not what an earlier copy left in the system clipboard.
    var systemCopyFailed = false;

    function copyToSystemClipboard(text) {
        systemCopyFailed = true;

        if (navigator.clipboard && navigator.clipboard.writeText) {
            navigator.clipboard.writeText(text).then(function () {
                systemCopyFailed = false;
            }, function () {});
        }
    }

    // The text of the system clipboard, or null when the browser does not let the page read it.
    function readSystemClipboard() {
        if (!navigator.clipboard || !navigator.clipboard.readText) {
            return Promise.resolve(null);
        }

        return navigator.clipboard.readText().catch(function () { return null; });
    }

    function showPasteError(code) {
        var key = 'COM_BREEZINGFORMSNG_QM_TREE_PASTE_' + code;

        if (Joomla.renderMessages) {
            Joomla.renderMessages({ error: [Joomla.Text._(key)] });
        }
    }

    function errorCode(error) {
        return error.replace(/-/g, '_').toUpperCase();
    }

    // Puts a copied node where it fits. Returns false when it does not fit here.
    function pasteNode(target, node, keepNames) {
        var parts = appScope.treeModel.getPasteParts(target, node);

        if (parts.length === 0) {
            return false;
        }

        // The tree is drawn again after a paste, which takes the focus away: give it back, so
        // that Ctrl+V can be pressed again.
        var hadFocus = document.getElementById('bfElementExplorer').contains(document.activeElement);

        appScope.history.commitCurrent();
        parts.forEach(function (part) {
            appScope.insertElementInto(part, target, keepNames);
        });

        // A copied form adds its pages to this form.
        if (appScope.treeModel.getNodeType(target) === 'root') {
            appScope.treeModel.renumberPages(BFQMConfig.labels['COM_BREEZINGFORMSNG_PAGE']);
        }

        appScope.refreshTree(function () {
            var anchor = hadFocus && document.getElementById(target.attributes.id + '_anchor');

            if (anchor) {
                anchor.focus();
            }
        });

        return true;
    }

    // Paste: the fragment in the system clipboard (copied on this site or another), else the
    // copy kept by this site, else a window with a field when the browser does not let the
    // page read the clipboard. The menu reads the clipboard, which some browsers confirm with a
    // small button; Ctrl+V on the tree is given the text without it.
    function pasteFromMenu(target) {
        readSystemClipboard().then(function (text) {
            pasteText(target, text);
        });
    }

    // text is null when the clipboard could not be read.
    function pasteText(target, text) {
        var local = clipboard.read();

        if (text === null) {
            // The page cannot read the clipboard: the copy of this site, else the field.
            if (!local) {
                openPasteField(target);
            } else if (!pasteNode(target, local.node, !local.sameForm)) {
                showPasteError('ERROR_HERE');
            }

            return;
        }

        var result = parseFragment(text, { canEditCode: Boolean(BFQMConfig.canEditCode) });

        if (!result.error && !(systemCopyFailed && local)) {
            pasteFragment(target, result);

            return;
        }

        if (local) {
            if (!pasteNode(target, local.node, !local.sameForm)) {
                showPasteError('ERROR_HERE');
            }

            return;
        }

        if (result.error === 'empty-fragment') {
            showPasteReport(result.report);
        } else {
            showPasteError(String(text).trim() === '' ? 'NOTHING' : 'ERROR_' + errorCode(result.error));
        }
    }

    function pasteFragment(target, result) {
        if (!pasteNode(target, result.node, true)) {
            showPasteError('ERROR_HERE');

            return false;
        }

        showPasteReport(result.report);

        return true;
    }

    // A window with a field to paste the copied text into, for a browser that does not let the
    // page read the clipboard.
    function openPasteField(target) {
        var text = function (key) { return Joomla.Text._('COM_BREEZINGFORMSNG_QM_TREE_PASTE_' + key); };
        var dialog = document.createElement('dialog');
        dialog.className = 'bfng-paste-site p-3';
        dialog.setAttribute('aria-labelledby', 'bfPasteSiteTitle');

        var title = document.createElement('h2');
        title.id = 'bfPasteSiteTitle';
        title.className = 'h5';
        title.textContent = text('TITLE');

        var help = document.createElement('p');
        help.id = 'bfPasteSiteHelp';
        help.textContent = text('HELP');

        var field = document.createElement('textarea');
        field.className = 'form-control';
        field.rows = 8;
        field.cols = 60;
        field.setAttribute('aria-describedby', 'bfPasteSiteHelp bfPasteSiteError');
        field.setAttribute('aria-label', text('TITLE'));

        var error = document.createElement('div');
        error.id = 'bfPasteSiteError';
        error.className = 'text-danger mt-2';
        error.setAttribute('role', 'alert');

        var buttons = document.createElement('div');
        buttons.className = 'mt-3 d-flex gap-2 justify-content-end';

        var cancel = document.createElement('button');
        cancel.type = 'button';
        cancel.className = 'btn btn-secondary';
        cancel.textContent = Joomla.Text._('JCANCEL');
        cancel.addEventListener('click', function () { dialog.close(); });

        var paste = document.createElement('button');
        paste.type = 'button';
        paste.className = 'btn btn-primary';
        paste.textContent = Joomla.Text._('COM_BREEZINGFORMSNG_QM_TREE_PASTE');
        paste.addEventListener('click', function () {
            var result = parseFragment(field.value, { canEditCode: Boolean(BFQMConfig.canEditCode) });

            if (result.error === 'empty-fragment') {
                error.textContent = unknownTypesMessage(result.report);
            } else if (result.error) {
                error.textContent = text('ERROR_' + errorCode(result.error));
            } else if (pasteFragment(target, result)) {
                dialog.close();
            } else {
                error.textContent = text('ERROR_HERE');
            }
        });

        buttons.append(cancel, paste);
        dialog.append(title, help, field, error, buttons);
        dialog.addEventListener('close', function () { dialog.remove(); });
        document.body.appendChild(dialog);
        dialog.showModal();
        field.focus();
    }

    function unknownTypesMessage(report) {
        return Joomla.Text._('COM_BREEZINGFORMSNG_QM_TREE_PASTE_REPORT_UNKNOWN')
            .replace('%s', report.unknownTypes.join(', '));
    }

    // What the paste could not bring along, told once after the paste.
    function showPasteReport(report) {
        var notes = [];

        if (report.unknownTypes.length > 0) {
            notes.push(unknownTypesMessage(report));
        }

        if (report.libraryLinks > 0) {
            notes.push(Joomla.Text._('COM_BREEZINGFORMSNG_QM_TREE_PASTE_REPORT_LIBRARY')
                .replace('%d', report.libraryLinks));
        }

        if (report.removedCode > 0) {
            notes.push(Joomla.Text._('COM_BREEZINGFORMSNG_QM_TREE_PASTE_REPORT_CODE')
                .replace('%d', report.removedCode));
        }

        if (notes.length > 0 && Joomla.renderMessages) {
            Joomla.renderMessages({ warning: notes });
        }
    }

    // Opens the node and puts the cursor in its name, ready to be replaced.
    function renameFromMenu(id) {
        var instance = JQuery('#bfElementExplorer').jstree(true);

        if (!appScope.selectedTreeElement || appScope.selectedTreeElement.attributes.id !== id) {
            instance.deselect_all(true);
            instance.select_node(id);
        }
        document.getElementById('fragment-1-tab').click();

        // After the menu has closed and given the focus back to the tree.
        setTimeout(function () {
            var type = appScope.treeModel.getNodeType(appScope.selectedTreeElement);
            var field = document.getElementById(treeTitleFields[type]);
            field.focus();
            field.select();
        }, 50);
    }

    // The tree follows the name as it is typed; an emptied field keeps the former one.
    function renameInTree(instance, field) {
        var node = appScope.selectedTreeElement;
        var type = appScope.treeModel.getNodeType(node);

        if (field.id !== treeTitleFields[type] || JQuery.trim(field.value) === '') {
            return;
        }

        instance.set_text(node.attributes.id, treeView.nodeLabel({
            attributes: node.attributes,
            properties: node.properties,
            data: { title: JQuery('<div/>').text(field.value).html() }
        }, type));
    }

    // Property values only reach dataObject when the panel is committed.
    // Paint the current selection immediately while typing, then commit
    // on change so the history and the tree stay in sync without
    // rebuilding the editor (and stealing focus) on every keystroke.
    JQuery(document.forms.bfForm).on('input', function (event) {
        if ((event.originalEvent && event.originalEvent.isTrusted === false) || !appScope.selectedTreeElement) {
            return;
        }
        appScope.history.setPanelEdited(true);
        appScope.rememberModifiedPropertyField(event.target);
        var instance = JQuery('#bfElementExplorer').jstree(true);
        if (instance) {
            renameInTree(instance, event.target);
            instance.get_node(appScope.selectedTreeElement.attributes.id, true)
                .children('.jstree-anchor').addClass('bfng-tree-modified');
        }
    }).on('change', function (event) {
        if (!event.originalEvent || event.originalEvent.isTrusted === false) {
            return;
        }
        appScope.history.setPanelEdited(true);
        appScope.rememberModifiedPropertyField(event.target);
        history.commitCurrent();
        appScope.refreshModificationIndicators();
    });
    JQuery('#bfUndoButton').on('click', function () { history.undo(); });
    // Ctrl+V with the focus in the tree pastes where the selection is; the browser hands the
    // text over without asking. Outside a text field the browser aims the event at the page, not
    // at the focused element, so it is listened to on the document and the focus decides.
    document.addEventListener('paste', function (event) {
        var explorer = document.getElementById('bfElementExplorer');

        if (!appScope.selectedTreeElement || document.getElementById('bfQuickModeWrapper').inert
            || !explorer.contains(document.activeElement)) {
            return;
        }

        event.preventDefault();
        pasteText(appScope.selectedTreeElement, event.clipboardData.getData('text/plain'));
    });
    // A text field the history does not record keeps the undo of the
    // browser, so do the dialogs and the Options tab.
    var historyOwnsShortcut = function (target) {
        if (!target || !target.closest) {
            return true;
        }
        if (target.closest('#bfOptionsFieldsWrap, .modal, dialog') || target.isContentEditable) {
            return false;
        }
        return !target.matches('input:not([type="checkbox"]):not([type="radio"]):not([type="button"]), textarea')
            || target.closest('.bfProperties, .bfValidation, .bfAdvanced, .bfScripts') !== null;
    };
    document.addEventListener('keydown', function (event) {
        // A locked editor is being saved: its tree must not move.
        if (document.getElementById('bfQuickModeWrapper').inert
            || !(event.ctrlKey || event.metaKey) || event.altKey || !historyOwnsShortcut(event.target)) {
            return;
        }
        if (event.key.toLowerCase() === 'z') {
            event.preventDefault();
            event.shiftKey ? history.redo() : history.undo();
        } else if (event.key.toLowerCase() === 'y') {
            event.preventDefault();
            history.redo();
        }
    }, true);
}
