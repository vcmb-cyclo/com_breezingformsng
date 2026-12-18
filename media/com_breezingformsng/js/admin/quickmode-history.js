/**
 * Undo/redo history for the QuickMode editor's single mutable form tree.
 */
export function indexQuickmodeTree(root) {
    var result = new Map();

    function visit(node, parentId, position) {
        if (!node || !node.attributes || !node.attributes.id) {
            return;
        }

        result.set(node.attributes.id, { node: node, parentId: parentId, position: position });
        (node.children || []).forEach(function (child, index) {
            visit(child, node.attributes.id, index);
        });
    }

    visit(root, null, 0);

    return result;
}

// A checker belongs to one render pass: build the tree indexes and sibling
// movement sets once, then reuse them for each node in the tree.
export function createQuickmodeModificationCheck(appScope, history, activeMoves) {
    if (!history.baseline) {
        return function () { return false; };
    }
    var currentIndex = indexQuickmodeTree(appScope.dataObject);
    var originalIndex = indexQuickmodeTree(history.baseline);
    var recorded = history.movedIds || new Set();
    var moved = new Set();

    currentIndex.forEach(function (entry, parentId) {
        var siblings = (entry.node.children || []).map(function (child) {
            return child.attributes.id;
        }).filter(function (id) {
            return originalIndex.get(id)?.parentId === parentId;
        });
        var ranks = siblings.map(function (id) { return originalIndex.get(id).position; });
        var suffixMin = [];
        var minimum = Infinity;
        for (var i = ranks.length - 1; i >= 0; i--) {
            suffixMin[i] = minimum;
            minimum = Math.min(minimum, ranks[i]);
        }
        var maximum = -1;
        siblings.forEach(function (id, index) {
            // Explicit actions disambiguate adjacent swaps. A move returned to
            // its original relative order no longer needs a marker.
            if (recorded.has(id) && (maximum > ranks[index] || suffixMin[index] < ranks[index])) {
                moved.add(id);
                if (activeMoves) {
                    activeMoves.add(id);
                }
            }
            maximum = Math.max(maximum, ranks[index]);
        });

        // Unrecorded model changes still get a deterministic longest increasing
        // subsequence, in O(n log n), excluding explicitly moved siblings.
        var remaining = siblings.filter(function (id) { return !recorded.has(id); });
        var tails = [];
        var previous = [];
        remaining.forEach(function (id, index) {
            var rank = originalIndex.get(id).position;
            var low = 0;
            var high = tails.length;
            while (low < high) {
                var middle = (low + high) >>> 1;
                if (originalIndex.get(remaining[tails[middle]]).position < rank) {
                    low = middle + 1;
                } else {
                    high = middle;
                }
            }
            previous[index] = low ? tails[low - 1] : -1;
            tails[low] = index;
        });
        var kept = new Set();
        for (var k = tails.length ? tails[tails.length - 1] : -1; k >= 0; k = previous[k]) {
            kept.add(remaining[k]);
        }
        remaining.forEach(function (id) {
            if (!kept.has(id)) {
                moved.add(id);
            }
        });
    });

    return function (node) {
        if (!node || !node.attributes) {
            return false;
        }
        var current = currentIndex.get(node.attributes.id);
        var original = originalIndex.get(node.attributes.id);
        if (!current || !original || current.parentId !== original.parentId || moved.has(node.attributes.id)) {
            return true;
        }
        return JSON.stringify({ attributes: current.node.attributes, data: current.node.data, properties: current.node.properties })
            !== JSON.stringify({ attributes: original.node.attributes, data: original.node.data, properties: original.node.properties });
    };
}

export function quickmodeNodeIsModified(appScope, history, node) {
    return createQuickmodeModificationCheck(appScope, history)(node);
}

export function createQuickmodeHistory(appScope) {
    var panelEdited = false;

    return {
        snapshots: [],
        moveSnapshots: [],
        movedIds: new Set(),
        recordMove: function (id) {
            this.movedIds.add(id);
        },
        index: -1,
        droppedSteps: 0,
        baseline: null,
        limit: 50,
        clone: function (value) {
            return JSON.parse(JSON.stringify(value));
        },
        same: function (left, right) {
            return JSON.stringify(left) === JSON.stringify(right);
        },
        isPanelEdited: function () {
            return panelEdited;
        },
        getChangeCount: function () {
            return this.droppedSteps + Math.max(0, this.index);
        },
        setPanelEdited: function (edited) {
            panelEdited = edited;
        },
        updateControls: function () {
            var button = document.getElementById('bfUndoButton');
            if (button) {
                button.disabled = this.index <= 0;
            }
        },
        initialize: function () {
            var snapshot = this.clone(appScope.dataObject);
            this.snapshots = [snapshot];
            this.movedIds = new Set();
            this.moveSnapshots = [[]];
            this.index = 0;
            this.droppedSteps = 0;
            this.baseline = this.clone(snapshot);
            this.updateControls();
            appScope.refreshModificationIndicators();
        },
        capture: function () {
            if (this.index < 0) {
                return;
            }
            var snapshot = this.clone(appScope.dataObject);
            // Forget moves whose original relative order has been restored.
            // Otherwise a later adjacent swap could revive the old marker.
            var activeMoves = new Set();
            createQuickmodeModificationCheck(appScope, this, activeMoves);
            var currentIndex = indexQuickmodeTree(appScope.dataObject);
            var originalIndex = indexQuickmodeTree(this.baseline);
            this.movedIds.forEach(function (id) {
                if (currentIndex.get(id)?.parentId !== originalIndex.get(id)?.parentId) {
                    activeMoves.add(id);
                }
            });
            this.movedIds = activeMoves;
            if (this.same(snapshot, this.snapshots[this.index])) {
                return;
            }
            this.snapshots.splice(this.index + 1);
            this.moveSnapshots.splice(this.index + 1);
            this.moveSnapshots.push(Array.from(this.movedIds));
            this.snapshots.push(snapshot);
            if (this.snapshots.length > this.limit) {
                this.snapshots.shift();
                this.moveSnapshots.shift();
                this.droppedSteps++;
            }
            this.index = this.snapshots.length - 1;
            this.updateControls();
            window.dispatchEvent(new Event('bfqm:history-captured'));
            appScope.refreshModificationIndicators();
        },
        // Leaving a panel nobody typed in writes defaults the node did not hold
        // yet: that is no change, and no step to undo.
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
                // Former forms stored a ticked box as "checked": rewriting it as
                // true is the same choice, no change.
                if (before === 'checked' && after === true) {
                    added.push({ nodeId: nodeId, path: path, value: after, replace: true });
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
            // The reference and every step get them: else the node would look
            // modified as soon as undo repaints the tree.
            var clone = this.clone;
            var states = [this.baseline].concat(this.snapshots).map(indexQuickmodeTree);
            added.forEach(function (addition) {
                var key = addition.path[addition.path.length - 1];
                states.forEach(function (nodes) {
                    var entry = nodes.get(addition.nodeId);
                    var owner = entry && entry.node;
                    addition.path.slice(0, -1).forEach(function (step) { owner = owner && owner[step]; });
                    if (owner && (addition.replace || !(key in owner))) {
                        owner[key] = clone(addition.value);
                    }
                });
            });
        },
        // Leaving a panel nobody typed in also rewrites the node's own values
        // (numbers as text, defaults filled in): the same choices, so the
        // reference and every step take them and no change is counted.
        absorbNormalization: function () {
            var selected = appScope.selectedTreeElement;
            if (this.index < 0 || !selected || !selected.attributes) {
                return;
            }
            var id = selected.attributes.id;
            var current = this.clone(appScope.dataObject);
            var currentNode = indexQuickmodeTree(current).get(id);
            var expected = this.clone(this.snapshots[this.index]);
            var expectedNode = indexQuickmodeTree(expected).get(id);
            if (!currentNode || !expectedNode) {
                return;
            }
            var now = currentNode.node.properties || {};
            var before = expectedNode.node.properties || {};
            var rewritten = Object.keys(now).filter(function (key) {
                return !this.same(before[key], now[key]);
            }, this);
            expectedNode.node.properties = this.clone(now);
            // Only this node's own values may differ from the current step.
            if (!rewritten.length || !this.same(expected, current)) {
                return;
            }
            var same = this.same;
            var clone = this.clone;
            // A step that holds something else for the key is a real edit: it stays.
            [this.baseline].concat(this.snapshots).forEach(function (state) {
                var entry = indexQuickmodeTree(state).get(id);
                if (!entry) {
                    return;
                }
                var properties = entry.node.properties = entry.node.properties || {};
                rewritten.forEach(function (key) {
                    if (!(key in properties) || same(properties[key], before[key])
                        || String(properties[key]) === String(before[key])) {
                        properties[key] = clone(now[key]);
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
            this.movedIds = new Set(this.moveSnapshots[index]);
            appScope.treeModel.root = appScope.dataObject;
            appScope.treeModel.rebuildIndex();
            // The old panel still contains the values from before undo. It must
            // not auto-commit those values into the restored tree.
            appScope.selectedTreeElement = null;
            panelEdited = false;
            this.index = index;
            this.updateControls();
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
        undo: function () {
            this.commitCurrent();
            this.restore(this.index - 1);
        },
        redo: function () {
            this.commitCurrent();
            this.restore(this.index + 1);
        }
    };
}
