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

// Moving one node shifts the index of its neighbours without changing their order.
// Among the siblings that kept their parent, the longest run still in the original
// order is left alone: only the nodes outside it count as moved.
function movedAmongSiblings(currentIndex, originalIndex, parentId, nodeId) {
    var siblings = (currentIndex.get(parentId)?.node.children || []).map(function (child) {
        return child.attributes.id;
    }).filter(function (id) {
        return originalIndex.get(id)?.parentId === parentId;
    });
    if (parentId === null) {
        return false;
    }

    var ranks = siblings.map(function (id) { return originalIndex.get(id).position; });
    var length = ranks.map(function () { return 1; });
    var previous = ranks.map(function () { return -1; });
    var best = -1;

    ranks.forEach(function (rank, i) {
        for (var j = 0; j < i; j++) {
            if (ranks[j] < rank && length[j] + 1 > length[i]) {
                length[i] = length[j] + 1;
                previous[i] = j;
            }
        }
        if (best < 0 || length[i] > length[best]) {
            best = i;
        }
    });

    var kept = new Set();
    for (var k = best; k >= 0; k = previous[k]) {
        kept.add(siblings[k]);
    }

    return !kept.has(nodeId);
}

export function quickmodeNodeIsModified(appScope, history, node) {
    if (!history.baseline || !node || !node.attributes) {
        return false;
    }

    var currentIndex = indexQuickmodeTree(appScope.dataObject);
    var originalIndex = indexQuickmodeTree(history.baseline);
    var current = currentIndex.get(node.attributes.id);
    var original = originalIndex.get(node.attributes.id);

    if (!current || !original || current.parentId !== original.parentId
        || movedAmongSiblings(currentIndex, originalIndex, current.parentId, node.attributes.id)) {
        return true;
    }

    return JSON.stringify({ attributes: current.node.attributes, data: current.node.data, properties: current.node.properties })
        !== JSON.stringify({ attributes: original.node.attributes, data: original.node.data, properties: original.node.properties });
}

export function createQuickmodeHistory(appScope) {
    var panelEdited = false;

    return {
        snapshots: [],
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
            if (this.same(snapshot, this.snapshots[this.index])) {
                return;
            }
            this.snapshots.splice(this.index + 1);
            this.snapshots.push(snapshot);
            if (this.snapshots.length > this.limit) {
                this.snapshots.shift();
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
