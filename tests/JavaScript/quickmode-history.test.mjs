import assert from 'node:assert/strict';
import test from 'node:test';
import { createQuickmodeHistory, indexQuickmodeTree, quickmodeNodeIsModified } from '../../media/com_breezingformsng/js/admin/quickmode-history.js';

// Node has no DOM: the history only needs to find its Undo button.
const undoButton = { disabled: false };
globalThis.document = { getElementById: (id) => (id === 'bfUndoButton' ? undoButton : null) };

function tree() {
    return {
        attributes: { id: 'bfQuickModeRoot' },
        properties: { title: 'Original' },
        children: [{ attributes: { id: 'field-1' }, properties: { label: 'Name' }, children: [] }],
    };
}

function appWith(root) {
    const app = {
        dataObject: root,
        selectedTreeElement: { attributes: { id: 'field-1' } },
        modificationRefreshes: 0,
        selectedBranch: null,
        refreshModificationIndicators() {
            this.modificationRefreshes++;
        },
        refreshTree(callback) {
            callback();
        },
        selectTreeBranch(id) {
            this.selectedBranch = id;
            this.selectedTreeElement = this.treeModel.find(id);
        },
        treeModel: {
            root,
            rebuildIndex() {},
            find(id) {
                return indexQuickmodeTree(this.root).get(id)?.node || null;
            },
        },
    };

    return app;
}

test('captures, undoes and redoes changes while preserving the selected tree node', () => {
    const app = appWith(tree());
    const history = createQuickmodeHistory(app);
    history.initialize();
    assert.equal(undoButton.disabled, true);

    app.dataObject.children[0].properties.label = 'Full name';
    history.capture();
    assert.equal(history.index, 1);
    assert.equal(undoButton.disabled, false);

    history.undo();
    assert.equal(undoButton.disabled, true);
    assert.equal(app.dataObject.children[0].properties.label, 'Name');
    assert.equal(app.selectedBranch, 'field-1');
    assert.equal(history.index, 0);

    history.redo();
    assert.equal(app.dataObject.children[0].properties.label, 'Full name');
    assert.equal(app.selectedBranch, 'field-1');
    assert.equal(history.index, 1);
    assert.equal(app.modificationRefreshes, 4);
});

test('absorbs defaults added while opening a panel into the baseline and snapshots', () => {
    const app = appWith(tree());
    const history = createQuickmodeHistory(app);
    history.initialize();

    app.dataObject.children[0].properties.defaultValue = '';
    history.absorbDefaults();

    assert.equal(history.baseline.children[0].properties.defaultValue, '');
    assert.equal(history.snapshots[0].children[0].properties.defaultValue, '');
    assert.equal(history.index, 0);
});

test('indexes nodes with their parent and sibling position', () => {
    const nodes = indexQuickmodeTree(tree());

    assert.equal(nodes.get('field-1').node.attributes.id, 'field-1');
    assert.equal(nodes.get('field-1').parentId, 'bfQuickModeRoot');
    assert.equal(nodes.get('field-1').position, 0);
});

test('detects changed properties, moved nodes, and nodes absent from the baseline', () => {
    const root = tree();
    const app = appWith(root);
    const history = { baseline: JSON.parse(JSON.stringify(root)) };
    const field = root.children[0];

    assert.equal(quickmodeNodeIsModified(app, history, field), false);

    field.properties.label = 'Changed';
    assert.equal(quickmodeNodeIsModified(app, history, field), true);

    field.properties.label = 'Name';
    root.children.push({ attributes: { id: 'field-2' }, properties: {}, children: [] });
    assert.equal(quickmodeNodeIsModified(app, history, root.children[1]), true);
    assert.equal(quickmodeNodeIsModified(app, history, { attributes: { id: 'removed' } }), true);
});

test('does not mark nodes modified before the history baseline exists', () => {
    const app = appWith(tree());

    assert.equal(quickmodeNodeIsModified(app, { baseline: null }, app.dataObject.children[0]), false);
});
