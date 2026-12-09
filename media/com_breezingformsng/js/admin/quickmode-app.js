// Generated from quickmode.html.php — DO NOT EDIT MANUALLY
// Requires: BFQMConfig (inline), BFQMElements (quickmode-elements.js)
/* global BFQMConfig, BFQMElements, JQuery, Joomla, bootstrap */
import { JoomlaEditor } from 'editor-api';
// Through the import map, which carries the version: a relative import has none,
// and a browser would keep an old copy of the module after an update.
import { QuickmodeTreeModel, getTreeKeyCommand } from 'com_breezingformsng.quickmode-tree-model';

(function () {
    'use strict';

    var jQuery = window.JQuery;

            var app = null;

            function BF_QuickModeApp() {

                JQuery("link").each(function () {
                    // jquery easy workaround
                    var _xj = 'j';
                    var _xq = 'q';
                    var _xu = 'u';
                    var _xe = 'e';
                    var _xr = 'r';
                    var _xy = 'y';
                    if (JQuery(this).attr('href').bfendsWith(_xj + _xq + _xu + _xe + _xr + _xy + '-ui.css')) {
                        JQuery(this).attr('disabled', 'disabled');
                        JQuery(this).remove();
                    }
                });

                var selectedTreeElement = null;
                var copyTreeElement = null;
                var appScope = this;

                // Editor errors go through Joomla's message area (joomla-alert,
                // role="alert") instead of blocking native alert() boxes. The
                // first faulty field, when given, receives the focus.
                var editorErrorsShown = false;
                this.showEditorErrors = function (messages, focusSelector) {
                    var list = (Array.isArray(messages) ? messages : [messages]).filter(Boolean);

                    if (!list.length) {
                        return;
                    }

                    editorErrorsShown = true;
                    Joomla.removeMessages();
                    Joomla.renderMessages({ error: list });

                    var container = document.getElementById('system-message-container');

                    if (container && typeof container.scrollIntoView === 'function') {
                        container.scrollIntoView({ block: 'nearest' });
                    }

                    if (focusSelector) {
                        var field = document.querySelector(focusSelector);

                        if (field && typeof field.focus === 'function') {
                            field.focus();
                        }
                    }
                };

                // Polite announcement for assistive technology (#bfTreeLiveRegion).
                this.announceTree = function (message) {
                    var region = document.getElementById('bfTreeLiveRegion');

                    if (region) {
                        region.textContent = '';
                        region.textContent = message;
                    }
                };
                this.elementScripts = BFQMConfig.elementScripts;
                this.dataObject = BFQMConfig.dataObject;

                // Sofort was discontinued by Klarna and removed: drop the elements
                // still stored in the form; saving the form removes them for good.
                var removedSofortElements = 0;
                (function dropSofortElements(node) {
                    if (!node || !Array.isArray(node.children)) {
                        return;
                    }
                    node.children = node.children.filter(function (child) {
                        if (child && child.properties && child.properties.bfType === 'bfSofortueberweisung') {
                            removedSofortElements++;
                            return false;
                        }
                        return true;
                    });
                    node.children.forEach(dropSofortElements);
                })(this.dataObject);
                this.containsPayment = function containsPayment(node) {
                    return !!node && Array.isArray(node.children) && node.children.some(function (child) {
                        var type = child && child.properties ? child.properties.bfType : '';
                        return type === 'bfPayPal' || type === 'bfStripe' || containsPayment(child);
                    });
                };
                // Without its only payment the form would become free: saving it
                // without a new payment unpublishes it (QuickmodeModel, Options tab).
                this.lostSofortOnlyPayment = removedSofortElements > 0 && !this.containsPayment(this.dataObject);
                if (this.lostSofortOnlyPayment) {
                    Joomla.renderMessages({ warning: [Joomla.Text._('COM_BREEZINGFORMSNG_QM_SOFORT_ONLY_UNPUBLISHED')] });
                } else if (removedSofortElements > 0) {
                    Joomla.renderMessages({ warning: [Joomla.Text._('COM_BREEZINGFORMSNG_QM_SOFORT_REMOVED')] });
                }
                this.quickModeIconBase = BFQMConfig.iconBase;
                this.treeModel = new QuickmodeTreeModel(this.dataObject);

                // The editor keeps its changes in one JSON tree until the form is
                // submitted.  Snapshotting that tree makes undo/redo deterministic
                // for property, insertion, deletion and move operations alike.
                var panelEdited = false;
                var history = {
                    snapshots: [],
                    index: -1,
                    baseline: null,
                    limit: 50,
                    clone: function (value) {
                        return JSON.parse(JSON.stringify(value));
                    },
                    same: function (left, right) {
                        return JSON.stringify(left) === JSON.stringify(right);
                    },
                    initialize: function () {
                        var snapshot = this.clone(appScope.dataObject);
                        this.snapshots = [snapshot];
                        this.index = 0;
                        this.baseline = this.clone(snapshot);
                        appScope.refreshModificationIndicators();
                    },
                    capture: function () {
                        if (this.index < 0) {
                            return;
                        }
                        var snapshot = this.clone(appScope.dataObject);
                        if (this.same(snapshot, this.snapshots[this.index])) {
                            return;
                        }
                        this.snapshots.splice(this.index + 1);
                        this.snapshots.push(snapshot);
                        if (this.snapshots.length > this.limit) {
                            this.snapshots.shift();
                        }
                        this.index = this.snapshots.length - 1;
                        appScope.refreshModificationIndicators();
                    },
                    // Leaving a panel nobody typed in writes the defaults the node
                    // did not hold yet: that is no change, and no step to undo.
                    absorbDefaults: function () {
                        if (this.index < 0) {
                            return;
                        }
                        var current = this.clone(appScope.dataObject);
                        var added = [];
                        var onlyAdds = function (before, after, nodeId, path) {
                            if (before === after) {
                                return true;
                            }
                            if (!before || !after || typeof before !== 'object' || typeof after !== 'object'
                                || (Array.isArray(after) && before.length !== after.length)) {
                                return false;
                            }
                            if (after.attributes && after.attributes.id) {
                                nodeId = after.attributes.id;
                                path = [];
                            }
                            return Object.keys(before).every(function (key) { return key in after; })
                                && Object.keys(after).every(function (key) {
                                    if (key in before) {
                                        return onlyAdds(before[key], after[key], nodeId, path.concat(key));
                                    }
                                    added.push({ nodeId: nodeId, path: path.concat(key), value: after[key] });
                                    return true;
                                });
                        };
                        if (!onlyAdds(this.snapshots[this.index], current, null, []) || !added.length) {
                            return;
                        }
                        this.snapshots[this.index] = current;
                        // The reference and every step get them: else the node would
                        // look modified as soon as undo repaints the tree.
                        var clone = this.clone;
                        var states = [this.baseline].concat(this.snapshots).map(nodeIndex);
                        added.forEach(function (addition) {
                            var key = addition.path[addition.path.length - 1];
                            states.forEach(function (nodes) {
                                var entry = nodes.get(addition.nodeId);
                                var owner = entry && entry.node;
                                addition.path.slice(0, -1).forEach(function (step) { owner = owner && owner[step]; });
                                if (owner && !(key in owner)) {
                                    owner[key] = clone(addition.value);
                                }
                            });
                        });
                    },
                    restore: function (index) {
                        if (index < 0 || index >= this.snapshots.length) {
                            return;
                        }
                        var selectedId = appScope.selectedTreeElement && appScope.selectedTreeElement.attributes.id;
                        appScope.dataObject = this.clone(this.snapshots[index]);
                        appScope.treeModel.root = appScope.dataObject;
                        appScope.treeModel.rebuildIndex();
                        // The old panel still contains the values from before undo.
                        // It must not auto-commit those values into the restored tree.
                        appScope.selectedTreeElement = null;
                        panelEdited = false;
                        this.index = index;
                        appScope.refreshTree(function () {
                            appScope.selectTreeBranch(appScope.treeModel.find(selectedId) ? selectedId : 'bfQuickModeRoot');
                            appScope.refreshModificationIndicators();
                        });
                    },
                    commitCurrent: function () {
                        if (!panelEdited || !appScope.selectedTreeElement) {
                            return;
                        }
                        switch (appScope.getNodeClass(appScope.selectedTreeElement)) {
                            case 'bfQuickModeRootClass': appScope.saveFormProperties(); break;
                            case 'bfQuickModeSectionClass': appScope.saveSectionProperties(); break;
                            case 'bfQuickModeElementClass': appScope.saveSelectedElementProperties(); break;
                            case 'bfQuickModePageClass': appScope.savePageProperties(); break;
                        }
                        this.capture();
                        panelEdited = false;
                    },
                    undo: function () { this.commitCurrent(); this.restore(this.index - 1); },
                    redo: function () { this.commitCurrent(); this.restore(this.index + 1); }
                };
                this.history = history;
                var originalPropertyFields = new Map();

                function propertyValue(target) {
                    if (target.type === 'checkbox' || target.type === 'radio') {
                        return target.checked;
                    }
                    return target.value;
                }

                this.rememberPropertyBaseline = function () {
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

                this.rememberModifiedPropertyField = function (target) {
                    var selected = appScope.selectedTreeElement;
                    var field = JQuery(target).closest('.bfng-field, #bfOptionsFieldsWrap .row.mb-3');
                    if (!selected || !field.length) {
                        return;
                    }
                    var values = originalPropertyFields.get(selected.attributes.id);
                    var modified = values && values.has(target.id)
                        && values.get(target.id) !== propertyValue(target);
                    field.toggleClass('bfng-field-modified', Boolean(modified) && field.hasClass('bfng-field'));
                    field.toggleClass('bfng-option-modified', Boolean(modified) && !field.hasClass('bfng-field'));
                };

                this.restoreModifiedPropertyFields = function () {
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

                function nodeIndex(root) {
                    var result = new Map();
                    function visit(node, parentId, position) {
                        if (!node || !node.attributes || !node.attributes.id) {
                            return;
                        }
                        result.set(node.attributes.id, { node: node, parentId: parentId, position: position });
                        (node.children || []).forEach(function (child, index) { visit(child, node.attributes.id, index); });
                    }
                    visit(root, null, 0);
                    return result;
                }

                this.nodeIsModified = function (node) {
                    if (!history.baseline || !node || !node.attributes) {
                        return false;
                    }
                    var current = nodeIndex(appScope.dataObject).get(node.attributes.id);
                    var original = nodeIndex(history.baseline).get(node.attributes.id);
                    if (!current || !original || current.parentId !== original.parentId || current.position !== original.position) {
                        return true;
                    }
                    return JSON.stringify({ attributes: current.node.attributes, data: current.node.data, properties: current.node.properties })
                        !== JSON.stringify({ attributes: original.node.attributes, data: original.node.data, properties: original.node.properties });
                };

                // Marks the Advanced tab when the selected element runs a script
                // of its own there: initialisation or action.
                this.refreshScriptBadge = function () {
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

                this.refreshModificationIndicators = function () {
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

                this.normalizeQuickModeIcons = function (item) {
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

                this.normalizeQuickModeIcons(this.dataObject);

                Object.assign(this, BFQMElements);

                /**
                 Helper methods
                 */
                this.getNodeClass = function (node) {
                    // A DOM element also has an `.attributes` property (its NamedNodeMap),
                    // so that alone can't tell it apart from our own JSON tree node - only
                    // a real DOM node has `.nodeType`. jTree's onselect() callback passes
                    // the <li> DOM element, which must always be resolved through find().
                    var item = node && node.attributes && !node.nodeType
                        ? node
                        : appScope.treeModel.find(JQuery(node).attr('id'));

                    return appScope.treeModel.getNodeClass(item).split(' ')[0] || '';
                };

                this.setProperties = function (node, props) {
                    var item = appScope.treeModel.find(JQuery(node).attr('id'));

                    if (item) {
                        item.properties = props;
                    }
                };

                this.getProperties = function (node) {
                    var item = node && node.attributes && !node.nodeType
                        ? node
                        : appScope.treeModel.find(JQuery(node).attr('id'));

                    return item && item.properties ? item.properties : null;
                };

                /**
                 searches for the id in a given object item.
                 */
                this.findDataObjectItem = function (id, startObj) {
                    return appScope.treeModel.find(id, startObj || appScope.dataObject);
                };

                this.getItemsFlattened = function (startObj, arr) {
                    appScope.treeModel.getElements(startObj || appScope.dataObject, arr);
                };

                this.replaceDataObjectItem = function (id, replacement, startObj) {
                    return appScope.treeModel.replace(id, replacement);
                };

                /**
                 searches for the id in a given object item and deletes it.
                 returns the deleted child.
                 */
                this.deleteDataObjectItem = function (id, startObj, previous) {
                    var result = appScope.treeModel.remove(id);

                    return result ? result.node : null;
                };

                this.moveDataObjectItem = function (sourceId, targetId, index, obj) {
                    var result = appScope.treeModel.move(sourceId, targetId, 'inside', index);

                    if (result && appScope.treeModel.getNodeType(result.parent) === 'root') {
                        appScope.treeModel.renumberPages(BFQMConfig.labels['COM_BREEZINGFORMSNG_PAGE']);
                    }

                    return Boolean(result);
                };

                this.insertElementInto = function (source, target) {
                    if (source && target) {
                        appScope.treeModel.recreateIds(source);

                        return Boolean(appScope.treeModel.insert(target.attributes.id, source));
                    }

                    return false;
                };

                this.recreatedIds = function (startObj) {
                    return appScope.treeModel.recreateIds(startObj);
                };

                /**
                 Element properties
                 */

                // TEXTFIELD
                window.BFQM.installPropertyHandlers(this);


                /**
                 Main application
                 */
                // The Options tab holds form-level settings: only the form root shows it.
                // Its fields stay in the DOM, so saving from another node still posts them.
                this.toggleOptionsTab = function (visible) {
                    var tab = document.getElementById('fragment-3-tab');

                    if (!tab) {
                        return;
                    }

                    if (!visible && tab.classList.contains('active')) {
                        bootstrap.Tab.getOrCreateInstance(document.getElementById('fragment-1-tab')).show();
                    }

                    tab.parentElement.classList.toggle('d-none', !visible);
                };

                this.toggleProperties = function (property) {
                    JQuery('.bfProperties').css('display', 'none');
                    JQuery('#' + property).css('display', '');
                };

                // The form root shows its validity period, a field its validation
                // rules; a page, a section or a field without rules has no such tab.
                this.toggleValidation = function (property) {
                    JQuery('.bfValidation').css('display', 'none');

                    var tab = document.getElementById('fragment-4-tab');

                    if (!tab) {
                        return;
                    }

                    var visible = property === 'bfFormValidation'
                        || (property === 'bfElementValidationPanel'
                            && document.getElementById('bfValidationScript').style.display !== 'none');

                    if (visible) {
                        JQuery('#' + property).css('display', '');
                    } else if (tab.classList.contains('active')) {
                        bootstrap.Tab.getOrCreateInstance(document.getElementById('fragment-1-tab')).show();
                    }

                    tab.parentElement.classList.toggle('d-none', !visible);
                };

                this.toggleAdvanced = function (property) {
                    JQuery('.bfAdvanced').css('display', 'none');
                    JQuery('#' + property).css('display', '');

                    var tab = document.getElementById('fragment-2-tab');
                    var panel = document.getElementById(property);

                    if (!tab || !panel) {
                        return;
                    }

                    var visible = panel.querySelector('input, select, textarea, button') !== null;

                    if (!visible && tab.classList.contains('active')) {
                        bootstrap.Tab.getOrCreateInstance(document.getElementById('fragment-1-tab')).show();
                    }

                    tab.parentElement.classList.toggle('d-none', !visible);
                };

                // --- jsTree 3.x adapter ---------------------------------------------
                // appScope.treeModel / appScope.dataObject remain the single source of
                // truth (the same JSON shape persisted to the server). jsTree only
                // ever gets a freshly-converted, throw-away read-only view of that data;
                // every mutation goes through the model first, then refreshTree() re-derives
                // the view from it - mirroring the old jTree 0.9.8 tree.refresh() pattern.
                // Same Lucide glyph as the #bfElementType list, for an element.
                // data.icon is left as persisted.
                function elementTypeIcon(node) {
                    var option = appScope.treeModel.getElementTypeOption(node);

                    return option && JQuery('#bfElementType option[value="' + option + '"]').length
                        ? 'bfng-tree__icon bfng-type-icon--' + option
                        : null;
                }

                // Display label of a tree node. In debug mode the number of the form or of
                // the element is shown before its name ("125 - Name").
                function nodeLabel(node, type) {
                    // data.title (the tree's own display label) only gets kept in
                    // sync by saveFormProperties(), itself only triggered by
                    // switching tree selection away from the node - a freshly
                    // created form's root can reach this before that ever
                    // happens. properties.title (the real, server-sourced title)
                    // is a more reliable fallback than the raw internal id.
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

                function toJsTreeNode(node) {
                    var type = appScope.treeModel.getNodeType(node) || 'default';
                    var properties = node.properties || {};
                    var hasEmptyCustomValidation = Number(properties.validationCondition) === 2
                        && String(properties.validationCode || '').trim() === '';

                    var classes = [];
                    if (hasEmptyCustomValidation) {
                        classes.push('bfng-tree-validation-error');
                    }
                    if (appScope.nodeIsModified(node)) {
                        classes.push('bfng-tree-modified');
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
                        children: appScope.treeModel.getChildren(node).map(toJsTreeNode)
                    };
                }

                // The debug switch of the form acts without reloading the page: the
                // labels of the tree follow it, without losing the selected node.
                // Debug mode: the number of the selected element in a badge of its properties.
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
                });

                appScope.refreshTree = function (onComplete) {
                    history.capture();
                    var instance = JQuery('#bfElementExplorer').jstree(true);
                    if (instance) {
                        instance.settings.core.data = [toJsTreeNode(appScope.dataObject)];
                        // refresh() rebuilds the model asynchronously (same load path as
                        // the initial .jstree() call, including its optional worker) - a
                        // node created just before this call isn't reliably selectable
                        // until refresh.jstree actually fires.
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

                JQuery('#bfFormSearch').on('input', function () {
                    var term = this.value.trim().toLocaleLowerCase();
                    var results = JQuery('#bfFormSearchResults').empty();
                    if (!term) {
                        return;
                    }

                    function visit(node) {
                        if (!node || typeof node !== 'object') {
                            return;
                        }
                        var title = String((node.properties && (node.properties.label || node.properties.title || node.properties.name)) || (node.data && node.data.title) || '');
                        var content = JSON.stringify([node.properties || {}, node.attributes && node.attributes.mdata || '']).toLocaleLowerCase();
                        if (content.includes(term) && node.attributes && node.attributes.id) {
                            JQuery('<button type="button" class="list-group-item list-group-item-action"></button>')
                                .text(title)
                                .on('click', function () {
                                    appScope.selectTreeBranch(node.attributes.id);
                                })
                                .appendTo(results);
                        }
                        (node.children || []).forEach(visit);
                    }

                    visit(appScope.dataObject);

                    var optionsWrap = document.getElementById('bfOptionsFieldsWrap');
                    if (!optionsWrap) {
                        return;
                    }

                    ['pane-scripts', 'pane-form-pieces', 'pane-submit-pieces'].forEach(function (paneId) {
                        var pane = document.getElementById(paneId);
                        if (!pane || !optionsWrap.contains(pane)) {
                            return;
                        }

                        pane.querySelectorAll('.card').forEach(function (card) {
                            var values = [];
                            card.querySelectorAll('input, select, textarea').forEach(function (field) {
                                if (field.type === 'hidden' || field.type === 'password') {
                                    return;
                                }
                                values.push(field.value || '');
                                if (field.tagName === 'SELECT') {
                                    values.push(field.selectedOptions[0]?.textContent || '');
                                }
                            });
                            card.querySelectorAll('[data-bf-search-code]').forEach(function (code) {
                                values.push(code.dataset.bfSearchCode || '');
                                var textarea = code.querySelector('textarea');
                                if (textarea) {
                                    try {
                                        values.push(JoomlaEditor.get(textarea.id)?.getValue() || '');
                                    } catch (e) {
                                        // The saved code and textarea remain searchable.
                                    }
                                }
                            });
                            if (!values.join(' ').toLocaleLowerCase().includes(term)) {
                                return;
                            }

                            var paneTab = optionsWrap.querySelector('[data-bs-target="#' + paneId + '"]');
                            var label = [document.getElementById('fragment-3-tab')?.firstChild?.textContent,
                                paneTab?.firstChild?.textContent, card.querySelector('.card-header')?.textContent]
                                .map(function (part) { return (part || '').trim(); }).filter(Boolean).join(' / ');
                            JQuery('<button type="button" class="list-group-item list-group-item-action"></button>')
                                .text(label)
                                .on('click', function () {
                                    appScope.selectTreeBranch('bfQuickModeRoot');
                                    new bootstrap.Tab(document.getElementById('fragment-3-tab')).show();
                                    new bootstrap.Tab(paneTab).show();
                                    card.scrollIntoView({ block: 'center' });
                                })
                                .appendTo(results);
                        });
                    });
                });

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
                        data: [toJsTreeNode(appScope.dataObject)],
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
                                action: function () {
                                    renameFromMenu(node.id);
                                }
                            };

                            if (itemType === 'section' || itemType === 'element') {
                                menuItems.copy = {
                                    label: Joomla.Text._('COM_BREEZINGFORMSNG_QM_TREE_COPY'),
                                    action: function () {
                                        appScope.copyTreeElement = item;
                                    }
                                };
                            }

                            if (appScope.copyTreeElement && (itemType === 'section' || itemType === 'page')) {
                                menuItems.paste = {
                                    label: Joomla.Text._('COM_BREEZINGFORMSNG_QM_TREE_PASTE'),
                                    action: function () {
                                        appScope.insertElementInto(clone_obj(appScope.copyTreeElement), item);
                                        appScope.refreshTree();
                                    }
                                };
                            }

                            if (itemType !== 'root') {
                                menuItems.remove = {
                                    label: Joomla.Text._('COM_BREEZINGFORMSNG_QM_TREE_DELETE'),
                                    icon: 'icon-trash',
                                    action: function () {
                                        appScope.selectedTreeElement = null;
                                        appScope.deleteDataObjectItem(node.id, appScope.dataObject);
                                        appScope.treeModel.renumberPages(BFQMConfig.labels['COM_BREEZINGFORMSNG_PAGE']);
                                        appScope.refreshTree();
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
                            var previousId = appScope.selectedTreeElement.attributes.id;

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

                            // saveSelectedElementProperties() can rename the node
                            // (item.attributes.id) as a side effect of this auto-commit.
                            // The tree model's index already accounts for the new id
                            // (rebuildIndex() runs there), but jsTree's own DOM/model
                            // still shows the node under its old id until refreshed -
                            // clicking it again would otherwise fail to resolve via
                            // treeModel.find(). The node currently being selected below
                            // keeps the same id either way, so this doesn't disturb it.
                            if (appScope.selectedTreeElement.attributes.id !== previousId) {
                                if (originalPropertyFields.has(previousId)) {
                                    originalPropertyFields.set(
                                        appScope.selectedTreeElement.attributes.id,
                                        originalPropertyFields.get(previousId)
                                    );
                                    originalPropertyFields.delete(previousId);
                                }
                                // Deferred: this whole block runs from inside jsTree's
                                // own select_node.jstree handler, itself invoked while
                                // jsTree is still executing its internal click handling.
                                // refresh() replaces the tree's entire DOM (this.element
                                // .html(...)) - doing that synchronously, still on jsTree's
                                // own call stack, risks it operating on elements ripped out
                                // from under it a moment later. Let that unwind first.
                                setTimeout(function () {
                                    appScope.refreshTree();
                                }, 0);
                            } else {
                                // Saving a label changes the canonical tree model, but
                                // jsTree keeps its already-rendered text until explicitly
                                // updated. A full refresh is only needed when the node id
                                // changes above; set_text preserves the current selection.
                                var instance = JQuery('#bfElementExplorer').jstree(true);

                                if (instance && instance.get_node(previousId)) {
                                    instance.set_text(
                                        previousId,
                                        nodeLabel(
                                            appScope.selectedTreeElement,
                                            appScope.treeModel.getNodeType(appScope.selectedTreeElement) || 'default'
                                        )
                                    );
                                }
                            }
                        }

                        if (!panelEdited) {
                            appScope.history.absorbDefaults();
                        }

                        appScope.selectedTreeElement = node;
                        panelEdited = false;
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
                        // implicitly "open" (see toJsTreeNode()'s state.opened),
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

                    instance.set_text(node.attributes.id, nodeLabel({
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
                    panelEdited = true;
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
                    panelEdited = true;
                    appScope.rememberModifiedPropertyField(event.target);
                    history.commitCurrent();
                    appScope.refreshModificationIndicators();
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
                        || target.closest('.bfProperties, .bfValidation, .bfAdvanced') !== null;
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

                // A Stripe amount from a field must name a field of the form, or
                // every payment would be refused on the site.
                this.stripeAmountFieldsAreSet = function () {
                    var items = [];
                    appScope.getItemsFlattened(appScope.dataObject, items);
                    var names = items.map(function (item) { return item.properties.bfName; });
                    var missing = items.find(function (item) {
                        var properties = item.properties;
                        return properties.bfType === 'bfStripe'
                            && properties.amountSource === 'field'
                            && names.indexOf(properties.amountField) === -1;
                    });

                    if (missing) {
                        appScope.showEditorErrors(BFQMConfig.labels['COM_BREEZINGFORMSNG_QM_STRIPE_AMOUNT_FIELD_MISSING'].replace('%s', missing.properties.bfName));
                    }

                    return !missing;
                };

                this.saveButton = function () {
                    var error = false;
                    var errors = [];
                    var firstField = null;
                    var nameCharacters = /^([a-zA-Z0-9_]+)$/;

                    function fail(message, selector) {
                        errors.push(message);
                        error = true;
                        if (!firstField) {
                            firstField = selector;
                        }
                    }

                    if (appScope.selectedTreeElement) {

                        switch (appScope.getNodeClass(appScope.selectedTreeElement)) {
                            case 'bfQuickModeRootClass':
                                var formTitle = JQuery.trim(JQuery('#bfFormTitle').val());
                                if (formTitle == '') {
                                    fail(BFQMConfig.labels['COM_BREEZINGFORMSNG_ERROR_ENTER_TITLE'], '#bfFormTitle');
                                }
                                if (JQuery.trim(JQuery('#bfFormName').val()) == '' && formTitle != '') {
                                    JQuery('#bfFormName').val(formTitle.replace(/[^a-zA-Z0-9]+/g, '_').replace(/^_+|_+$/g, '').toLowerCase());
                                }
                                if (JQuery.trim(JQuery('#bfFormName').val()) == '') {
                                    fail(BFQMConfig.labels['COM_BREEZINGFORMSNG_ERROR_ENTER_NAME'], '#bfFormName');
                                }
                                if (!nameCharacters.test(JQuery('#bfFormName').val())) {
                                    fail(BFQMConfig.labels['COM_BREEZINGFORMSNG_ERROR_ENTER_NAME_CHARACTERS'], '#bfFormName');
                                }
                                if (!error) {
                                    appScope.saveFormProperties();
                                }
                                break;
                            case 'bfQuickModeSectionClass':
                                if (JQuery.trim(JQuery('#bfSectionName').val()) == '') {
                                    fail(BFQMConfig.labels['COM_BREEZINGFORMSNG_ERROR_ENTER_NAME'], '#bfSectionName');
                                }
                                if (!error) {
                                    appScope.saveSectionProperties();
                                }
                                break;
                            case 'bfQuickModeElementClass':
                                if (JQuery.trim(JQuery('#bfElementLabel').val()) == '') {
                                    fail(BFQMConfig.labels['COM_BREEZINGFORMSNG_ERROR_ENTER_LABEL'], '#bfElementLabel');
                                }
                                if (JQuery.trim(JQuery('#bfElementName').val()) == '') {
                                    fail(BFQMConfig.labels['COM_BREEZINGFORMSNG_ERROR_ENTER_NAME'], '#bfElementName');
                                }
                                if (!nameCharacters.test(JQuery('#bfElementName').val())) {
                                    fail(BFQMConfig.labels['COM_BREEZINGFORMSNG_ERROR_ENTER_NAME_CHARACTERS'], '#bfElementName');
                                }

                                var items = new Array();
                                appScope.getItemsFlattened(appScope.dataObject, items);
                                for (var i = 0; i < items.length; i++) {
                                    if (appScope.selectedTreeElement.attributes.id != items[i].attributes.id && JQuery.trim(items[i].properties.bfName) == JQuery.trim(JQuery('#bfElementName').val())) {
                                        fail(BFQMConfig.labels['COM_BREEZINGFORMSNG_ERROR_NAME_EXISTS'] + " " + JQuery.trim(JQuery('#bfElementName').val()) + " (" + JQuery.trim(JQuery('#bfElementLabel').val()) + ")", '#bfElementName');
                                    }
                                }


                                if (!error) {
                                    appScope.saveSelectedElementProperties();
                                }
                                break;
                            case 'bfQuickModePageClass':
                                appScope.savePageProperties();
                                break;
                        }
                        if (error) {
                            appScope.showEditorErrors(errors, firstField);
                        } else if (editorErrorsShown) {
                            editorErrorsShown = false;
                            Joomla.removeMessages();
                        }
                        if (!error) {
                            // TODO: remove the 2nd refresh if found out why this works only on the 2nd
                            appScope.refreshTree();
                            appScope.refreshTree();

                            JQuery(".bfFadingMessage").html(BFQMConfig.labels['COM_BREEZINGFORMSNG_SETTINGS_UPDATED']);
                            JQuery(".bfFadingMessage").fadeIn(1000);
                            setTimeout('JQuery(".bfFadingMessage").fadeOut(1000);', 1500);
                        }
                    }
                    return !error;
                };

                JQuery('#bfNewSectionButton').click(
                    function () {
                        var id = "bfQuickModeSection" + (Math.floor(Math.random() * 100000));
                        var obj = {
                            attributes: {
                                "class": 'bfQuickModeSectionClass',
                                id: id,
                                mdata: JSON.stringify({ deletable: true, type: 'section' })
                            },
                            properties: {
                                bfType: 'normal',
                                type: 'section',
                                displayType: 'breaks',
                                title: "untitled section",
                                name: id,
                                description: '',
                                off: false
                            }
                            ,
                            state: "open",
                            data: { title: "untitled section", icon: BFQMConfig.iconBase + 'icon_section.png' },
                            children: []
                        };
                        appScope.createTreeItem(obj, function () {
                            appScope.selectTreeBranch(id);
                        });
                    }
                );

                // The method of an anti-robot element is a type of its own behind a single entry of the list.
                JQuery('#bfRobotMethod').change(
                    function () {
                        JQuery('#bfElementType').val(this.value).trigger('change');
                    }
                );

                JQuery('#bfElementType').change(
                    function () {
                        var obj = null;
                        var id = "bfQuickMode" + (Math.floor(Math.random() * 10000000));
                        var selected = JQuery('#bfElementType').val();
                        switch (selected) {
                            case 'bfElementTypeText':
                            case 'bfElementTypeEmail':
                            case 'bfElementTypeUrl':
                            case 'bfElementTypeRobot':
                            case 'bfElementTypePhone':
                            case 'bfElementTypeDateTime':
                            case 'bfElementTypeCountry':
                            case 'bfElementTypeAddress':
                                var currentNode = appScope.selectedTreeElement
                                    ? appScope.findDataObjectItem(appScope.selectedTreeElement.attributes.id)
                                    : null;

                                if (currentNode && currentNode.properties && currentNode.properties.bfType === 'bfTextfield') {
                                    // Text and its presets are one element: keep it and its properties.
                                    appScope.treeModel.applyWidgetPreset(currentNode.properties, appScope.treeModel.getWidgetFromOption(selected));
                                    appScope.refreshTree(function () {
                                        appScope.selectTreeBranch(currentNode.attributes.id);
                                    });
                                    break;
                                }

                                obj = appScope.createTextfield(id);
                                appScope.treeModel.applyWidgetPreset(obj.properties, appScope.treeModel.getWidgetFromOption(selected));
                                if (selected === 'bfElementTypeRobot') {
                                    // Nothing to keep in the submissions.
                                    obj.properties.logging = false;
                                    obj.properties.label = BFQMConfig.labels.COM_BREEZINGFORMSNG_ELEMENT_ROBOT || obj.properties.label;
                                    obj.data.title = obj.properties.label;
                                }
                                break;
                            case 'bfElementTypeRadioGroup':
                                obj = appScope.createRadioGroup(id);
                                break;
                            case 'bfElementTypeCheckboxGroup':
                                obj = appScope.createCheckboxGroup(id);
                                break;
                            case 'bfElementTypeCheckbox':
                                obj = appScope.createCheckbox(id);
                                break;
                            case 'bfElementTypeConsent': {
                                // A required, unchecked box with the library check of a checked box.
                                obj = appScope.createCheckbox(id);
                                var check = (appScope.elementScripts.validation || []).find(function (script) {
                                    return script.name === 'ff_checked';
                                });
                                Object.assign(obj.properties, {
                                    widget: 'consent',
                                    consentUrl: '',
                                    value: 'yes',
                                    required: true,
                                    label: BFQMConfig.labels.COM_BREEZINGFORMSNG_ELEMENT_CONSENT || obj.properties.label,
                                    consentText: BFQMConfig.labels.COM_BREEZINGFORMSNG_CONSENT_DEFAULT_LABEL || ''
                                });
                                // The tree shows the short label.
                                obj.data.title = obj.properties.label;
                                if (check) {
                                    Object.assign(obj.properties, {
                                        validationCondition: 1,
                                        validationId: check.id,
                                        validationFunctionName: check.name,
                                        validationMessage: BFQMConfig.labels.COM_BREEZINGFORMSNG_CONSENT_DEFAULT_ERROR || ''
                                    });
                                }
                                break;
                            }
                            case 'bfElementTypeSelect':
                                obj = appScope.createSelect(id);
                                break;
                            case 'bfElementTypeTextarea':
                                obj = appScope.createTextarea(id);
                                break;
                            case 'bfElementTypeFile':
                                obj = appScope.createFile(id);
                                break;
                            case 'bfElementTypeSubmitButton':
                                obj = appScope.createSubmitButton(id);
                                break;
                            case 'bfElementTypeNumberInput':
                                obj = appScope.createNumberInput(id);
                                break;
                            case 'bfElementTypeSlider':
                                obj = appScope.createNumberInput(id);
                                obj.properties.range = true;
                                break;
                            case 'bfElementTypeHidden':
                                obj = appScope.createHidden(id);
                                break;
                            case 'bfElementTypeSummarize':
                                obj = appScope.createSummarize(id);
                                break;
                            case 'bfElementTypeCaptcha':
                                obj = appScope.createCaptcha(id);
                                break;
                            case 'bfElementTypeReCaptcha':
                                obj = appScope.createReCaptcha(id);
                                break;
                            case 'bfElementTypeCalendar':
                                obj = appScope.createCalendar(id);
                                break;
                            case 'bfElementTypeCalendarResponsive':
                                obj = appScope.createCalendarResponsive(id);
                                break;
                            case 'bfElementTypeStripe':
                                obj = appScope.createStripe(id);
                                break;
                            case 'bfElementTypeSignature':
                                obj = appScope.createSignature(id);
                                break;
                            case 'bfElementTypePayPal':
                                obj = appScope.createPayPal(id);
                                break;
                        }
                        if (obj) {
                            var former = appScope.findDataObjectItem(appScope.selectedTreeElement.attributes.id);
                            var formerOption = former ? appScope.treeModel.getElementTypeOption(former) : null;

                            if (appScope.treeModel.isRobotOption(selected) && appScope.treeModel.isRobotOption(formerOption)) {
                                appScope.treeModel.carryRobotSettings(former.properties, obj.properties);
                                obj.data.title = obj.properties.label;
                            }

                            appScope.replaceDataObjectItem(appScope.selectedTreeElement.attributes.id, obj, appScope.dataObject);
                            appScope.refreshTree(function () {
                                appScope.selectTreeBranch(id);
                            });
                        }
                    }
                );

                this.formatScriptDescription = function (description) {
                    if (typeof description !== 'string') {
                        return '';
                    }

                    return description
                        .replace(/\r\n/g, '\n')
                        .split('\n')
                        .filter(function (line) {
                            return !/^\s*\/\//.test(line);
                        })
                        .join('\n')
                        .replace(/^\n+|\n+$/g, '');
                };

                this.setActionScriptDescription = function () {
                    for (var i = 0; i < appScope.elementScripts.action.length; i++) {
                        if (JQuery('#bfActionsScriptSelection').val() == appScope.elementScripts.action[i].id) {
                            JQuery('#bfActionsScriptSelectionDescription').text(appScope.formatScriptDescription(appScope.elementScripts.action[i].description));
                        }
                    }
                };

                JQuery('#bfActionsScriptSelection').change(
                    function () {
                        appScope.setActionScriptDescription();
                    }
                );

                this.setInitScriptDescription = function () {
                    for (var i = 0; i < appScope.elementScripts.init.length; i++) {
                        if (JQuery('#bfInitScriptSelection').val() == appScope.elementScripts.init[i].id) {
                            JQuery('#bfInitSelectionDescription').text(appScope.formatScriptDescription(appScope.elementScripts.init[i].description));
                        }
                    }
                };

                JQuery('#bfInitScriptSelection').change(
                    function () {
                        appScope.setInitScriptDescription();
                    }
                );

                this.setValidationScriptDescription = function () {
                    for (var i = 0; i < appScope.elementScripts.validation.length; i++) {
                        if (JQuery('#bfValidationScriptSelection').val() == appScope.elementScripts.validation[i].id) {
                            JQuery('#bfValidationScriptSelectionDescription').text(appScope.formatScriptDescription(appScope.elementScripts.validation[i].description));
                        }
                    }
                };

                JQuery('#bfValidationScriptSelection').change(
                    function () {
                        appScope.setValidationScriptDescription();
                    }
                );

                JQuery('#bfNewElementButton').click(
                    function () {
                        var id = "bfQuickMode" + (Math.floor(Math.random() * 10000000));
                        var obj = appScope.createTextfield(id);
                        appScope.createTreeItem(obj, function () {
                            appScope.selectTreeBranch(id);
                        });
                    }
                );

                JQuery('#bfNewPageButton').click(
                    function () {
                        var pageNumber = JQuery('#bfQuickModeRoot').children("ul").children("li").length == 0 ? 1 : JQuery('#bfQuickModeRoot').children("ul").children("li").length + 1;
                        var id = "bfQuickModePage" + pageNumber;
                        var pageNameNumber = pageNumber;
                        var pageNames = (appScope.dataObject.children || [])
                            .map(function (page) { return String(page.properties?.name || '').toLowerCase(); });
                        while (pageNames.includes(('Page' + pageNameNumber).toLowerCase())) {
                            pageNameNumber++;
                        }
                        var pageTitle = BFQMConfig.labels['COM_BREEZINGFORMSNG_PAGE'].trim() + ' ' + pageNumber;

                        // taking care of thank you page if a new page is added
                        var item = appScope.findDataObjectItem('bfQuickModeRoot', appScope.dataObject);
                        var pagesSize = JQuery('#bfQuickModeRoot').children("ul").children("li").length;
                        if (item.properties.lastPageThankYou && pagesSize > 0) {
                            item.properties.submittedScriptCondidtion = 2;
                            item.properties.submittedScriptCode = 'function ff_' + item.properties.name + '_submitted(status, message){if(status==0){ff_switchpage(' + (pagesSize + 1) + ');}else{alert(message);}}';
                        } else {
                            item.properties.submittedScriptCondidtion = -1;
                        }

                        var obj = {
                            attributes: {
                                "class": 'bfQuickModePageClass',
                                id: id,
                                mdata: JSON.stringify({ deletable: true, type: 'page' })
                            },
                            properties: {
                                type: 'page',
                                pageNumber: pageNumber,
                                title: pageTitle,
                                name: 'Page' + pageNameNumber,
                                pageIntro: ''
                            },
                            state: "open",
                            data: {
                                title: pageTitle,
                                icon: BFQMConfig.iconBase + 'icon_page.png'
                            },
                            children: []
                        };
                        appScope.createTreeItem(obj, function () {
                            appScope.selectTreeBranch(id);
                        });
                    }
                );

                // #menutab is now a native Bootstrap 5 nav-tabs/tab-content
                // pair (see QuickmodeHtml::render()) - no JS init call
                // needed, data-bs-toggle="tab" wires it up on its own.
            }

            window.addEventListener('load', function () {

                app = new BF_QuickModeApp();
                // Exposed read-only for quickmode-form-dirty.js's "unsaved changes"
                // badge, which needs to detect tree structure edits (create/move/
                // delete) alongside bfForm's own field changes - those mutate
                // app.dataObject directly (see onmove/create/remove above),
                // outside of any form this script's own listeners can see.
                window.BFQMApp = app;
                // Reads the root node's own properties directly rather than going
                // through getProperties(app.selectedTreeElement): the initial root
                // selection now happens in the tree's ready.jstree handler (jsTree 3
                // parses its data asynchronously via core.worker), which fires after
                // this load handler returns - selectedTreeElement would still be null
                // here, silently skipping this sync entirely.
                var item = app.findDataObjectItem('bfQuickModeRoot', app.dataObject);
                if (item && item.properties) {
                    item.properties.title = BFQMConfig.formTitle;
                    item.properties.name = BFQMConfig.formName;
                    item.properties.description = BFQMConfig.formDesc;
                    item.properties.mailRecipient = BFQMConfig.formEmailadr;
                    item.properties.mailNotification = BFQMConfig.formEmailntf;
                    loadedSubmittedScript = {
                        condition: item.properties.submittedScriptCondidtion,
                        code: item.properties.submittedScriptCode
                    };
                    // data.title is the tree's own display label - a separate
                    // field from properties.title, only ever kept in sync by
                    // saveFormProperties() (itself only triggered by switching
                    // tree selection away from root, or saveButton()'s root
                    // branch). Without this, a freshly created form's root node
                    // keeps showing its raw internal id in the tree until the
                    // user happens to select another node at least once.
                    if (item.data) {
                        item.data.title = BFQMConfig.formTitle;
                    }
                }
                app.history.initialize();
                window.dispatchEvent(new CustomEvent('bfqm:ready'));
            });

            function createInitCode() {
                var mdata = app.getProperties(app.selectedTreeElement);
                if (mdata) {
                    var form = document.bfForm;
                    var name = mdata.bfName;
                    if (name == '') {
                        app.showEditorErrors(BFQMConfig.labels['COM_BREEZINGFORMSNG_ERROR_ENTER_NAME'], '#bfElementName');
                        return;
                    } // if
                    if (!confirm(BFQMConfig.labels['COM_BREEZINGFORMSNG_ELEMENTS_CREAINIT'] + "\n" + BFQMConfig.labels['COM_BREEZINGFORMSNG_ELEMENTS_EXISTAPP']))
                        return;
                    var code =
                        "function ff_" + name + "_init(element, condition)\n" +
                        "{\n" +
                        "    switch (condition) {\n";
                    if (form.bfInitFormEntry.checked)
                        code +=
                            "        case 'formentry':\n" +
                            "            break;\n";
                    if (form.bfInitPageEntry.checked)
                        code +=
                            "        case 'pageentry':\n" +
                            "            break;\n";
                    code +=
                        "        default:;\n" +
                        "    } // switch\n" +
                        "} // ff_" + name + "_init\n";
                    var oldcode = JoomlaEditor.get('bfInitCode').getValue();
                    if (oldcode != '')
                        JoomlaEditor.get('bfInitCode').setValue(
                            code +
                            "\n// -------------- " + BFQMConfig.labels['COM_BREEZINGFORMSNG_ELEMENTS_OLDBELOW'] + " --------------\n\n" +
                            oldcode);
                    else
                        JoomlaEditor.get('bfInitCode').setValue(code);
                }
            } // createInitCode

            function createValidationCode() {
                var mdata = app.getProperties(app.selectedTreeElement);
                if (mdata) {
                    var form = document.bfForm;
                    var name = mdata.bfName;
                    if (name == '') {
                        app.showEditorErrors(BFQMConfig.labels['COM_BREEZINGFORMSNG_ERROR_ENTER_NAME'], '#bfElementName');
                        return;
                    } // if
                    if (!confirm(BFQMConfig.labels['COM_BREEZINGFORMSNG_ELEMENTS_CREAVALID'] + "\n" + BFQMConfig.labels['COM_BREEZINGFORMSNG_ELEMENTS_EXISTAPP']))
                        return;
                    var code =
                        "function ff_" + name + "_validation(element, message)\n" +
                        "{\n" +
                        "    if (element_fails_my_test) {\n" +
                        "        if (message=='') message = element.name+\" faild in my test.\\n\"\n" +
                        "        ff_validationFocus(element.name);\n" +
                        "        return message;\n" +
                        "    } // if\n" +
                        "    return '';\n" +
                        "} // ff_" + name + "_validation\n";
                    var oldcode = JoomlaEditor.get('bfValidationCode').getValue();
                    if (oldcode != '')
                        JoomlaEditor.get('bfValidationCode').setValue(
                            code +
                            "\n// -------------- " + BFQMConfig.labels['COM_BREEZINGFORMSNG_ELEMENTS_OLDBELOW'] + " --------------\n\n" +
                            oldcode);
                    else
                        JoomlaEditor.get('bfValidationCode').setValue(code);
                }
            } // createValidationCode

            function createActionCode(element) {
                var mdata = app.getProperties(app.selectedTreeElement);
                if (mdata) {
                    var form = document.bfForm;
                    var name = mdata.bfName;
                    if (name == '') {
                        app.showEditorErrors(BFQMConfig.labels['COM_BREEZINGFORMSNG_ERROR_ENTER_NAME'], '#bfElementName');
                        return;
                    } // if
                    if (!confirm(BFQMConfig.labels['COM_BREEZINGFORMSNG_ELEMENTS_CREAACTION'] + "\n" + BFQMConfig.labels['COM_BREEZINGFORMSNG_ELEMENTS_EXISTAPP']))
                        return;
                    var code =
                        "function ff_" + name + "_action(element, action)\n" +
                        "{\n" +
                        "    switch (action) {\n";
                    if (form.bfActionClick)
                        if (form.bfActionClick.checked)
                            code +=
                                "        case 'click':\n" +
                                "            break;\n";
                    if (form.bfActionBlur)
                        if (form.bfActionBlur.checked)
                            code +=
                                "        case 'blur':\n" +
                                "            break;\n";
                    if (form.bfActionChange)
                        if (form.bfActionChange.checked)
                            code +=
                                "        case 'change':\n" +
                                "            break;\n";
                    if (form.bfActionFocus)
                        if (form.bfActionFocus.checked)
                            code +=
                                "        case 'focus':\n" +
                                "            break;\n";
                    if (form.bfActionSelect)
                        if (form.bfActionSelect.checked)
                            code +=
                                "        case 'select':\n" +
                                "            break;\n";
                    code +=
                        "        default:;\n" +
                        "    } // switch\n" +
                        "} // ff_" + name + "_action\n";

                    var oldcode = JoomlaEditor.get('bfActionCode').getValue();
                    if (oldcode != '')
                        JoomlaEditor.get('bfActionCode').setValue(
                            code +
                            "\n// -------------- " + BFQMConfig.labels['COM_BREEZINGFORMSNG_ELEMENTS_OLDBELOW'] + " --------------\n\n" +
                            oldcode);
                    else
                        JoomlaEditor.get('bfActionCode').setValue(code);
                }
            } // createActionCode

            // Called from the onclick of the "code framework" buttons of the
            // element layouts: a module keeps its functions out of window.
            window.createInitCode = createInitCode;
            window.createValidationCode = createValidationCode;
            window.createActionCode = createActionCode;

            // Posts the "Options" tab's fields after the tree, so the single
            // standard toolbar Save button persists both - callback runs once
            // that post has succeeded. It answers without a redirect and keeps
            // its messages for the reload: see FormsController::saveOptions().
            // No-ops immediately if the Options tab was never rendered
            // (formId === 0, nothing to save there yet).
            function syncOptionsEditors($wrap) {
                $wrap.find('textarea').each(function () {
                    var field = this;
                    var editor = JoomlaEditor.get(field.id);

                    if (!editor && field.name) {
                        editor = JoomlaEditor.get(field.name);
                    }

                    if (editor && typeof editor.getValue === 'function') {
                        field.value = editor.getValue();
                    }
                });
            }

            // The tree save above writes these columns too, and the Options post
            // would put back the values of the page load. The tree decides the
            // number of pages; the mail and script fields exist on both sides, so
            // the tree only decides what was changed on its side since the load.
            function syncTreeValuesToOptions($wrap) {
                var mdata = app.findDataObjectItem('bfQuickModeRoot', app.dataObject).properties;
                var recipient = String(mdata.mailRecipient || '');

                JQuery('#jf_pages').val(app.dataObject.children.length);

                if (recipient !== BFQMConfig.formEmailadr || !!mdata.mailNotification !== !!BFQMConfig.formEmailntf) {
                    JQuery('#jf_emailadr').val(recipient);
                    // As QuickmodeModel::save2().
                    JQuery('#entf' + (!mdata.mailNotification ? 0 : (recipient.trim() === '' ? 1 : 2))).prop('checked', true);
                }

                if (mdata.submittedScriptCondidtion != -1
                    && (mdata.submittedScriptCondidtion != loadedSubmittedScript.condition
                        || mdata.submittedScriptCode !== loadedSubmittedScript.code)) {
                    JQuery('#s2c' + mdata.submittedScriptCondidtion).prop('checked', true);
                    $wrap.find('[name="script2code"]').val(mdata.submittedScriptCode);
                }
            }

            // The requests of a save run in the background, and the page reloads
            // after the last one: whatever is edited in between would be lost.
            function lockEditor(locked) {
                document.querySelectorAll('#bfQuickModeWrapper, #subhead-container').forEach(function (element) {
                    element.inert = locked;
                });
                document.body.style.cursor = locked ? 'progress' : '';
            }

            function showSaveMessage(text) {
                JQuery('#bfSaveQueue')
                    .text(text)
                    .css({ display: '', visibility: 'visible' })
                    .bfcenter();
            }

            function hideSaveMessage() {
                JQuery('#bfSaveQueue').css({ display: 'none', visibility: 'hidden' });
            }

            // Nothing more will be sent: hand the editor back for a new try.
            function endSave() {
                lockEditor(false);
                hideSaveMessage();
                saveButtonClicked = false;
            }

            function treeSaveFailed() {
                endSave();
                Joomla.renderMessages({ error: [BFQMConfig.labels['COM_BREEZINGFORMSNG_QM_SAVE_FAILED']] });
            }

            // Only a failure that can pass by itself is worth sending again: no
            // answer, or a server or gateway that is momentarily unavailable.
            function retrySaveLater() {
                var secs = 120;
                var text = document.createElement('span');
                var cancel = document.createElement('button');
                var count = function () {
                    text.textContent = BFQMConfig.labels['COM_BREEZINGFORMSNG_QM_SAVE_RETRY'].replace('%s', secs);
                };
                var timer = setInterval(function () {
                    secs--;
                    if (secs > 0) {
                        count();
                        return;
                    }
                    clearInterval(timer);
                    postTheStuff();
                }, 1000);

                cancel.type = 'button';
                cancel.className = 'bfng-btn ms-3';
                cancel.textContent = BFQMConfig.labels['JCANCEL'];
                cancel.addEventListener('click', function () {
                    clearInterval(timer);
                    endSave();
                });

                count();
                showSaveMessage('');
                JQuery('#bfSaveQueue').append(text, cancel).bfcenter();
            }

            // The tree is saved at this point: say what is missing and allow a new try.
            function optionsSaveFailed(message) {
                endSave();
                var messages = [BFQMConfig.labels['COM_BREEZINGFORMSNG_QM_SAVE_FAILED']];
                if (message) {
                    messages.push(message);
                }
                Joomla.renderMessages({ error: messages });
            }

            function submitOptionsTab(callback) {
                var $wrap = JQuery('#bfOptionsFieldsWrap');
                if ($wrap.length === 0) {
                    callback();
                    return;
                }

                // title/name/description are stored both in the QuickMode JSON
                // tree (just uploaded above) and as their own SQL columns on
                // #__facileforms_forms, which is what this Options POST writes -
                // see QuickmodeModel::save()'s column list. The Options tab's own
                // jf_title/jf_name/jf_description fields hold whatever they were
                // when this tab was last rendered, which is stale the moment
                // QuickMode's own title/name/description fields get edited in the
                // same session; submitting them as-is would silently revert that
                // edit. Sync from the QuickMode fields immediately before posting.
                JQuery('#jf_title').val(JQuery('#bfFormTitle').val());
                JQuery('#jf_name').val(JQuery('#bfFormName').val());
                JQuery('#jf_description').val(JQuery('#bfFormDescription').val());
                syncOptionsEditors($wrap);

                syncTreeValuesToOptions($wrap);

                var body = new URLSearchParams();
                $wrap.find(':input').serializeArray().forEach(function (field) {
                    body.append(field.name, field.value);
                });

                fetch('index.php?option=com_breezingformsng', { method: 'POST', body: body })
                    .then(function (response) {
                        return response.json();
                    })
                    .then(function (answer) {
                        if (answer.success) {
                            // The note belongs to the version just stored: the next save starts without one.
                            JQuery('#jf_version_note').val('');
                            callback();
                        } else {
                            optionsSaveFailed(answer.message);
                        }
                    })
                    .catch(function () {
                        optionsSaveFailed('');
                    });
            }

            function postTheStuff() {
                var postData = {
                    option: 'com_breezingformsng',
                    task: "quickmode.doAjaxSave",
                    form: document.adminForm.form.value,
                    chunksLength: chunks.length,
                    chunkIdx: chunki,
                    chunk: chunks[chunki],
                    rndAdd: rndAdd,
                    formRevision: formRevision,
                    // The Options tab is posted next and records the version
                    // (forms.save); without it, this save records it.
                    recordVersion: JQuery('#bfOptionsFieldsWrap').length === 0 ? 1 : 0
                };
                postData[BFQMConfig.csrfToken] = '1';

                lockEditor(true);

                if (chunks.length > 1) {
                    showSaveMessage(BFQMConfig.labels['COM_BREEZINGFORMSNG_QM_SAVE_PROGRESS']
                        .replace('%1$s', chunki + 1)
                        .replace('%2$s', chunks.length));
                } else {
                    hideSaveMessage();
                }

                JQuery.ajax({
                    type: 'POST',
                    url: 'index.php',
                    data: postData,
                    success: function (data, _status, xhr) {

                        var answer = JQuery.trim(data);
                        var lastChunk = chunki === chunks.length - 1;
                        if (lastChunk && /^[1-9][0-9]*$/.test(answer)) {

                            formRevision = xhr.getResponseHeader('X-BFNG-Form-Revision') || '';
                            document.adminForm.form.value = answer;
                            var activeTab = JQuery('#menutab > .tab-content > .tab-pane.active').attr('id');
                            var returnUrl = "index.php?option=com_breezingformsng&task=quickmode.display&form=" + encodeURIComponent(answer) + "&active_language_code=" + encodeURIComponent(document.adminForm.active_language_code.value)
                                + (activeTab ? "#" + activeTab : "");
                            // Whatever fails before the page leaves must not leave it locked.
                            try {
                                submitOptionsTab(function () {
                                    window.dispatchEvent(new Event('bfqm:saved'));
                                    // Only the hash would change, whatever the open tab: no reload,
                                    // an old version number and a Save button left locked.
                                    var target = new URL(returnUrl, location.href);
                                    if (target.pathname + target.search === location.pathname + location.search) {
                                        location.hash = target.hash;
                                        location.reload();
                                    } else {
                                        location.href = returnUrl;
                                    }
                                });
                            } catch (error) {
                                window.console.error(error);
                                optionsSaveFailed('');
                            }

                        } else if (!lastChunk && answer === '') {
                            chunki++;
                            postTheStuff();
                        } else {
                            // Not what this request of the save should answer.
                            treeSaveFailed();
                        }
                    },
                    error: function (xhr) {
                        if (xhr.status === 409) {
                            endSave();
                            Joomla.renderMessages({ error: [Joomla.Text._('COM_BREEZINGFORMSNG_QM_SAVE_CONFLICT')] });
                        } else if ([0, 408, 429, 502, 503, 504].indexOf(xhr.status) !== -1) {
                            // The editor stays locked: the same tree is sent again.
                            retrySaveLater();
                        } else {
                            treeSaveFailed();
                        }
                    }
                });
            }

            var loadedSubmittedScript = {};
            var formRevision = Joomla.getOptions('com_breezingformsng.quickmode-save', {}).revision || '';
            var chunki = 0;
            var rndAdd = Math.random();
            var chunks = new Array();
            var saveButtonClicked = false;

            function makeModalDraggable(modalId) {
                var modal = document.getElementById(modalId);

                if (!modal) {
                    return;
                }

                var dialog = modal.querySelector('.modal-dialog');
                var header = modal.querySelector('.modal-header');
                var drag = null;

                if (!dialog || !header) {
                    return;
                }

                header.addEventListener('pointerdown', function (event) {
                    if (event.button !== 0 || event.target.closest('[data-bs-dismiss="modal"]')) {
                        return;
                    }

                    var bounds = dialog.getBoundingClientRect();

                    dialog.style.position = 'fixed';
                    dialog.style.margin = '0';
                    dialog.style.width = bounds.width + 'px';
                    dialog.style.left = bounds.left + 'px';
                    dialog.style.top = bounds.top + 'px';
                    drag = {
                        pointerId: event.pointerId,
                        offsetX: event.clientX - bounds.left,
                        offsetY: event.clientY - bounds.top
                    };
                    header.setPointerCapture(event.pointerId);
                    event.preventDefault();
                });

                header.addEventListener('pointermove', function (event) {
                    if (!drag || drag.pointerId !== event.pointerId) {
                        return;
                    }

                    var bounds = dialog.getBoundingClientRect();
                    var left = Math.max(0, Math.min(event.clientX - drag.offsetX, window.innerWidth - bounds.width));
                    var top = Math.max(0, Math.min(event.clientY - drag.offsetY, window.innerHeight - bounds.height));

                    dialog.style.left = left + 'px';
                    dialog.style.top = top + 'px';
                });

                function stopDragging(event) {
                    if (!drag || drag.pointerId !== event.pointerId) {
                        return;
                    }

                    drag = null;
                    header.releasePointerCapture(event.pointerId);
                }

                header.addEventListener('pointerup', stopDragging);
                header.addEventListener('pointercancel', stopDragging);
            }

            JQuery(document).ready(function () {

                makeModalDraggable('bfPreviewModal');
                makeModalDraggable('bfPreviewModal2');

                // After a redirect from the "Options" tab's own save (bfOptionsForm ->
                // forms.save -> back here with #fragment-3), reopen that tab instead of
                // the default one.
                if (location.hash === '#fragment-3') {
                    var optionsTabEl = document.getElementById('fragment-3-tab');
                    if (optionsTabEl && window.bootstrap && window.bootstrap.Tab) {
                        new bootstrap.Tab(optionsTabEl).show();
                    }
                }

                JQuery('#adminForm').get(0).onsubmit = function () {
                    return false;
                };

                JQuery('joomla-toolbar-button').click(function (e) {

                    let pressbutton = JQuery(this).attr('task');

                    // Buttons without a task, such as Versions, keep their native behaviour.
                    if (!pressbutton) {
                        return;
                    }

                    e.preventDefault();

                    // A keyboard shortcut still reaches the toolbar of a locked editor.
                    if (document.getElementById('bfQuickModeWrapper').inert) {
                        return;
                    }

                    var form = document.adminForm;

                    switch (pressbutton) {

                        case 'close':
                            JQuery('#adminForm').get(0).onsubmit = function () {
                                return false;
                            };
                            // quickmode.close checks the form in before going back to the list.
                            location.href = "index.php?option=com_breezingformsng&task=quickmode.close&form="
                                + encodeURIComponent(form.form.value) + "&" + Joomla.getOptions('csrf.token') + "=1";
                            break;
                        case 'save':

                            JQuery('#adminForm').get(0).onsubmit = function () {
                                return false;
                            };

                            if (!app.saveButton() || !app.stripeAmountFieldsAreSet()) {
                                saveButtonClicked = false;
                                return;
                            }

                            if (saveButtonClicked) {
                                return;
                            }

                            // Said before anything is sent: the tree and the options are saved apart.
                            if (window.bfngValidity.limitWithoutRecords(app.dataObject)) {
                                Joomla.renderMessages({
                                    error: [Joomla.Text._('COM_BREEZINGFORMSNG_VALIDITY_LIMIT_NEEDS_RECORDS')]
                                });
                                return;
                            }

                            saveButtonClicked = true;

                            form.task.value = 'quickmode.display';


                            if (app.lostSofortOnlyPayment && !app.containsPayment(app.dataObject)) {
                                JQuery('#pub0').prop('checked', true);
                            }

                            var bytes = new TextEncoder().encode(JSON.stringify(app.dataObject));
                            var binary = '';
                            for (var byte of bytes) {
                                binary += String.fromCharCode(byte);
                            }
                            var cVal = btoa(binary);
                            rndAdd = Math.random();
                            chunki = 0;
                            chunks = new Array();
                            for (var i = 0; i < cVal.length; i += 20000) {
                                chunks.push(cVal.slice(i, i + 20000));
                            }

                            postTheStuff();

                            break;
                        case 'preview':

                            jQuery('#adminForm').get(0).onsubmit = function () {
                                return false;
                            };
                            bootstrap.Modal.getOrCreateInstance(document.getElementById('bfPreviewModal')).show();

                            break;
                        case 'preview_site':

                            jQuery('#adminForm').get(0).onsubmit = function () {
                                return false;
                            };
                            bootstrap.Modal.getOrCreateInstance(document.getElementById('bfPreviewModal2')).show();

                            break;
                    }

                    return false;
                });

            });

            function addslashes(str) {
                return (str + '').replace(/([\\"'])/g, "\\$1").replace(/\0/g, "\\0");
            }

            function clone_obj(obj) {
                var c = obj instanceof Array ? [] : {};

                for (var i in obj) {
                    var prop = obj[i];

                    if (typeof prop == 'object') {
                        if (prop instanceof Array) {
                            c[i] = [];

                            for (var j = 0; j < prop.length; j++) {
                                if (typeof prop[j] != 'object') {
                                    c[i].push(prop[j]);
                                } else {
                                    c[i].push(clone_obj(prop[j]));
                                }
                            }
                        } else {
                            c[i] = clone_obj(prop);
                        }
                    } else {
                        c[i] = prop;
                    }
                }

                return c;
            }

}());
