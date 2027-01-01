/**
 * BreezingForms NG - QuickMode "unsaved changes" badge (charte graphique).
 *
 * Scope: tracks both edits to the current page/section/element's fields
 * across the Proprietes/Avance/Options tabs (form#bfForm, including its
 * CodeMirror editors) and tree structure changes - create/move/delete of a
 * page/section/element - which quickmode-app.js makes directly against its
 * in-memory app.dataObject, outside of any form. Renaming a node happens
 * through the Proprietes tab's Titre/Nom fields (already covered by
 * bfForm), not a separate tree-inline-rename control, so it doesn't need
 * its own hook. window.BFQMApp is quickmode-app.js's own app instance,
 * exposed there specifically for this file to read app.dataObject.
 *
 * @package BreezingFormsNG
 * @copyright Copyright (C) 2024-2026 by XDA+GIL
 * @license GNU General Public License version 2 or later; see LICENSE.txt
 */

import { JoomlaEditor } from 'editor-api';
import { readEditorValue } from 'com_breezingformsng.editor-value';

document.addEventListener('DOMContentLoaded', function () {
    var form = document.forms.bfForm;
    var badge = document.getElementById('bfUnsavedBadge');

    if (!form || !badge) {
        return;
    }

    function treeState() {
        try {
            return JSON.stringify(window.BFQMApp.dataObject, function (key, value) {
                return key === 'state' && this.attributes && this.properties ? undefined : value;
            });
        } catch (e) {
            return '';
        }
    }

    function treeStructure() {
        function nodes(value) {
            if (Array.isArray(value)) {
                return value.map(nodes);
            }
            if (!value || typeof value !== 'object') {
                return null;
            }
            return [value.attributes?.id || null, nodes(value.children || [])];
        }
        return JSON.stringify(nodes(window.BFQMApp.dataObject));
    }

    function formState(options) {
        // QuickMode property controls usually have an id but no name, so
        // FormData misses edits to element labels, Stripe settings, etc.
        var fields = Array.from(form.querySelectorAll('input, select, textarea')).filter(function (field) {
            return Boolean(field.closest('#fragment-3')) === options
                && field.id !== 'bfAclFilter' && !field.hasAttribute?.('data-bf-mail-filter')
                && !field.hasAttribute?.('data-bfng-value-custom')
                && !['button', 'submit', 'reset'].includes(field.type);
        }).map(function (field) {
            var value = field.value;
            if (field.type === 'checkbox' || field.type === 'radio') {
                value = field.checked;
            } else if (field.multiple) {
                value = Array.from(field.selectedOptions, function (option) { return option.value; });
            } else if (field.tagName === 'TEXTAREA' && field.id) {
                try {
                    var editor = JoomlaEditor.get(field.id);
                    if (editor && typeof editor.getValue === 'function') {
                        value = readEditorValue(editor, field);
                    }
                } catch (e) {
                    value = field.value;
                }
            }
            // The radio buttons of one choice count as a single setting.
            return [field.id || field.name, value, field.type === 'radio' && field.name || field.id || field.name];
        });
        return JSON.stringify(fields);
    }

    // Settings whose value differs between two states of the same fields.
    function changedFields(before, after) {
        var values = new Map(JSON.parse(before).map(function (field) { return [field[0], JSON.stringify(field[1])]; }));
        return new Set(JSON.parse(after).filter(function (field) {
            return field[0] && values.has(field[0]) && values.get(field[0]) !== JSON.stringify(field[1]);
        }).map(function (field) { return field[2]; })).size;
    }

    // quickmode-app.js creates BFQMApp during the load event. Capturing the
    // baseline at DOMContentLoaded would therefore record an empty tree and
    // mark the form as dirty as soon as the QuickMode app is initialized.
    // Wait for the QuickMode tree and Options fields to settle before taking
    // the baseline. Unmounted editors use their textarea value, so opening
    // an editor later does not count as a change.
    var REQUIRED_STABLE_TICKS = 6;
    var MAX_BASELINE_TICKS = 20;

    var initialState = null;
    var initialOptions = null;
    var initialTree = null;
    var initialStructure = null;
    var selectedNode = null;
    var selectedNodeState = null;
    var committedNodeState = null;
    var previousTree = null;
    var previousHistoryIndex = null;
    var nodeEdited = false;
    var pendingState = null;
    var lastSnapshot = null;
    var stableTicks = 0;
    var totalTicks = 0;
    var saved = false;
    var userEdited = false;

    function showBadge(visible, count) {
        badge.hidden = !visible;
        var text = window.Joomla?.Text;
        if (!visible || !text) {
            return;
        }
        // Without anything left to count (a value typed back), the badge keeps its plain wording.
        var label = count === 0 ? text._('COM_BREEZINGFORMSNG_QM_UNSAVED_CHANGES')
            : count === 1 ? text._('COM_BREEZINGFORMSNG_QM_UNSAVED_CHANGES_ONE')
                : text._('COM_BREEZINGFORMSNG_QM_UNSAVED_CHANGES_COUNT').replace('%d', String(count));
        if (badge.textContent !== label) {
            badge.textContent = label;
        }
    }

    function syncSaveButton(dirty) {
        if (typeof document.querySelector !== 'function') {
            return;
        }
        var editor = document.getElementById('bfQuickModeWrapper');

        // The editor locks itself during an AJAX save; the periodic dirty check
        // must not enable Save again while that request is in progress.
        document.querySelectorAll('joomla-toolbar-button[task="save"], joomla-toolbar-button[task="save_close"]')
            .forEach(function (toolbarButton) {
                if (typeof toolbarButton.setDisabled === 'function') {
                    toolbarButton.setDisabled(!dirty || editor?.inert === true);
                }
            });
    }

    function syncSaveChangeCount(count) {
        if (typeof document.querySelector !== 'function') {
            return;
        }
        var toolbarButton = document.querySelector('joomla-toolbar-button[task="save"]');

        if (!toolbarButton) {
            return;
        }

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
            countBadge.setAttribute('aria-label', badge.textContent);
        }
    }

    function countChanges(options, node) {
        var history = window.BFQMApp.history;
        var completed = history?.getChangeCount() || 0;
        // A pending panel edit is one future undo step, regardless of how many
        // controls it affects. Once committed, the history already counts it.
        var pending = history ? history.isPanelEdited() && changedFields(committedNodeState || selectedNodeState, node) > 0
            : treeState() !== initialTree || changedFields(selectedNodeState, node) > 0;
        // Options are saved separately and are not part of undo/redo.
        return completed + Number(pending) + changedFields(initialOptions, options);
    }

    function sync() {
        if (!window.BFQMApp) {
            return;
        }

        var options = formState(true);
        var tree = treeState();
        var structure = treeStructure();
        var node = formState(false);
        var nodeId = window.BFQMApp.selectedTreeElement?.attributes?.id || null;
        var currentState = options + ' ' + tree + ' ' + node;

        // A user can edit a field before the settling window has captured the
        // initial baseline (notably while an E2E test creates a new element).
        // Keep the last observed clean snapshot so that the first real edit
        // cannot accidentally become the baseline and disable Save again.
        if (initialState === null && userEdited && lastSnapshot && lastSnapshot.state !== currentState) {
            initialState = lastSnapshot.state;
            initialOptions = lastSnapshot.options;
            initialTree = lastSnapshot.tree;
            initialStructure = lastSnapshot.structure;
            selectedNode = lastSnapshot.nodeId;
            selectedNodeState = lastSnapshot.node;
            previousTree = lastSnapshot.tree;
        }

        if (initialState === null) {
            if (initialStructure === null) {
                initialStructure = structure;
            }
            totalTicks++;
            stableTicks = (pendingState === currentState) ? stableTicks + 1 : 0;
            pendingState = currentState;

            if (stableTicks >= REQUIRED_STABLE_TICKS || totalTicks >= MAX_BASELINE_TICKS) {
                initialState = currentState;
                initialOptions = options;
                initialTree = tree;
                selectedNode = nodeId;
                selectedNodeState = node;
                previousTree = tree;
                previousHistoryIndex = window.BFQMApp.history?.index;
                var early = userEdited || structure !== initialStructure;
                var earlyCount = early ? countChanges(options, node) : 0;
                showBadge(early, earlyCount);
                syncSaveButton(early);
                syncSaveChangeCount(earlyCount);
            } else {
                syncSaveButton(false);
                syncSaveChangeCount(0);
            }

            lastSnapshot = { state: currentState, options: options, tree: tree, structure: structure,
                nodeId: nodeId, node: node };

            return;
        }

        if (nodeId !== selectedNode) {
            // QuickMode commits the previous panel on every selection. That
            // commit can normalize stored properties even when nothing was
            // edited; treat that result as the new clean baseline.
            // An undo or redo also clears the selection: the tree it restores
            // is a real change, never a new clean baseline.
            if (!nodeEdited && previousTree === initialTree && structure === initialStructure
                && window.BFQMApp.history?.index === previousHistoryIndex) {
                initialTree = tree;
            }
            selectedNode = nodeId;
            selectedNodeState = node;
        }
        nodeEdited = node !== selectedNodeState;
        previousTree = tree;
        previousHistoryIndex = window.BFQMApp.history?.index;
        // userEdited stays true to protect navigation during initialisation, but
        // it is not a persistent difference: a value restored to its baseline
        // must clear the badge and disable Save again.
        var dirty = options !== initialOptions || tree !== initialTree
            || structure !== initialStructure || node !== selectedNodeState;
        var count = dirty ? countChanges(options, node) : 0;
        showBadge(dirty, count);
        syncSaveButton(dirty);
        syncSaveChangeCount(count);
        // From now on, any difference from the saved state is reported.
        form.setAttribute('data-bfng-baseline', 'ready');
        lastSnapshot = { state: currentState, options: options, tree: tree, structure: structure,
            nodeId: nodeId, node: node };
    }

    function onFieldEdit(event) {
        // Programmatic population while browsing nodes must stay clean: reading
        // the panel while it is being filled would take it, half empty, as its
        // clean state. The next tick reads it once filled.
        if (event.isTrusted === false || event.target?.id === 'bfAclFilter' || event.target?.hasAttribute?.('data-bf-mail-filter')) {
            return;
        }
        // A real field edit must still warn even during baseline settling.
        userEdited = true;
        sync();
    }

    form.addEventListener('input', onFieldEdit);
    form.addEventListener('change', onFieldEdit);
    window.addEventListener('bfqm:ready', sync);
    window.addEventListener('bfqm:leaving', sync);
    function rememberCommittedPanel() {
        committedNodeState = formState(false);
    }
    window.addEventListener('bfqm:history-captured', function () {
        // Type pickers also create history steps through scripted events.
        // Do not absorb that first action into the initial saved baseline.
        userEdited = true;
        rememberCommittedPanel();
    });
    window.addEventListener('bfqm:selected', function () {
        rememberCommittedPanel();
        sync();
    });
    window.addEventListener('load', sync);
    window.addEventListener('bfqm:saved', function () { saved = true; });
    function hasUnsavedChanges() {
        sync();
        // userEdited protects navigation only until the baseline exists; after
        // that the badge is the truth, so an undo back to zero is clean again.
        return !saved && (initialState === null && userEdited
            || initialState !== null && !badge.hidden
            || initialStructure !== null && treeStructure() !== initialStructure);
    }

    // Read by the Close button of quickmode-app.js, which asks the shared confirmation.
    window.bfngQuickModeUnsaved = {
        isDirty: hasUnsavedChanges,
        discard: function () { saved = true; }
    };

    window.addEventListener('beforeunload', function (event) {
        if (hasUnsavedChanges()) {
            event.preventDefault();
            event.returnValue = '';
        }
    });

    // Neither CodeMirror (via JoomlaEditor) nor tree structure
    // edits (app.dataObject, mutated directly by quickmode-app.js's
    // create/move/delete handlers) fire native input/change events on
    // bfForm - poll instead, matching the 500ms interval already used
    // elsewhere in quickmode-app.js for editor visibility.
    setInterval(sync, 500);
});
