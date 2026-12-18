import assert from 'node:assert/strict';
import test from 'node:test';
import { createQuickmodeHistory, indexQuickmodeTree, quickmodeNodeIsModified } from '../../media/com_breezingformsng/js/admin/quickmode-history.js';

// Node has no DOM: the history only needs to find its Undo button.
const undoButton = { disabled: false };
globalThis.document = { getElementById: (id) => (id === 'bfUndoButton' ? undoButton : null) };
globalThis.window = { dispatchEvent() {} };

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

test('counts functional undo steps rather than properties, including redo and branches', () => {
    const app = appWith(tree());
    const history = createQuickmodeHistory(app);
    history.initialize();
    assert.equal(history.getChangeCount(), 0);
    Object.assign(app.dataObject.children[0].properties, {
        bfType: 'bfTextarea', label: 'Description', value: '', rows: 5,
        cols: 40, readonly: false, required: true, logging: true,
    });
    history.capture();
    assert.equal(history.getChangeCount(), 1, 'eight property changes are one action');
    app.dataObject.children[0].properties.label = 'Details';
    history.capture();
    assert.equal(history.getChangeCount(), 2);
    history.undo();
    assert.equal(history.getChangeCount(), 1);
    history.redo();
    assert.equal(history.getChangeCount(), 2);
    history.undo();
    app.dataObject.children[0].properties.label = 'New branch';
    history.capture();
    history.redo();
    assert.equal(history.getChangeCount(), 2);
    assert.equal(app.dataObject.children[0].properties.label, 'New branch');
});

test('keeps counting after old undo snapshots are discarded and resets on initialization', () => {
    const app = appWith(tree());
    const history = createQuickmodeHistory(app);
    history.initialize();
    for (let change = 1; change <= 65; change++) {
        app.dataObject.properties.title = `Edit ${change}`;
        history.capture();
        assert.equal(history.getChangeCount(), change);
    }
    assert.equal(history.snapshots.length, 50);
    history.undo();
    assert.equal(history.getChangeCount(), 64);
    history.redo();
    assert.equal(history.getChangeCount(), 65);
    history.initialize();
    assert.equal(history.getChangeCount(), 0);
    app.dataObject.properties.defaultValue = '';
    history.absorbDefaults();
    assert.equal(history.getChangeCount(), 0);
});

test('absorbs the rewrite of an untouched node (numbers as text, defaults, "checked") as no change', () => {
    const root = tree();
    root.children[0].properties = { label: 'Name', tabIndex: -1, validationMessage: '', required: 'checked' };
    const app = appWith(root);
    const history = createQuickmodeHistory(app);
    history.initialize();

    Object.assign(app.dataObject.children[0].properties, { tabIndex: '-1', validationMessage: 'Enter a name.', required: true });
    history.absorbNormalization();
    history.capture();

    assert.equal(history.index, 0);
    assert.equal(history.getChangeCount(), 0);
    assert.equal(history.baseline.children[0].properties.tabIndex, '-1');
    assert.equal(history.baseline.children[0].properties.validationMessage, 'Enter a name.');
    assert.equal(history.baseline.children[0].properties.required, true);
});

test('keeps a real edit a change when the node is left and rewritten afterwards', () => {
    const app = appWith(tree());
    const history = createQuickmodeHistory(app);
    history.initialize();

    app.dataObject.children[0].properties.label = 'Full name';
    history.capture();
    app.dataObject.children[0].properties.tabIndex = '-1';
    history.absorbNormalization();

    assert.equal(history.baseline.children[0].properties.label, 'Name');
    assert.equal(history.snapshots[0].children[0].properties.label, 'Name');
    assert.equal(history.getChangeCount(), 1);

    history.undo();
    assert.equal(app.dataObject.children[0].properties.label, 'Name');
    assert.equal(history.getChangeCount(), 0);
});

test('does not absorb a rewrite when another node also changed', () => {
    const app = appWith(tree());
    const history = createQuickmodeHistory(app);
    history.initialize();

    app.dataObject.children[0].properties.tabIndex = '-1';
    app.dataObject.properties.title = 'Renamed';
    history.absorbNormalization();

    assert.equal('tabIndex' in history.baseline.children[0].properties, false);
});

test('moving a node does not mark the siblings whose order is unchanged', () => {
    const child = (id) => ({ attributes: { id }, properties: {}, children: [] });
    const root = { attributes: { id: 'root' }, properties: {}, children: ['a', 'b', 'c', 'd'].map(child) };
    const app = appWith(root);
    const history = { baseline: JSON.parse(JSON.stringify(root)) };
    const marked = () => root.children.map(node => quickmodeNodeIsModified(app, history, node));

    assert.equal(quickmodeNodeIsModified(app, history, root), false);
    assert.deepEqual(marked(), [false, false, false, false]);

    root.children.push(root.children.shift());
    assert.deepEqual(root.children.map(node => node.attributes.id), ['b', 'c', 'd', 'a']);
    assert.deepEqual(marked(), [false, false, false, true]);

    root.children.unshift(root.children.pop());
    root.children.unshift(root.children.pop());
    assert.deepEqual(root.children.map(node => node.attributes.id), ['d', 'a', 'b', 'c']);
    assert.deepEqual(marked(), [true, false, false, false]);
});
