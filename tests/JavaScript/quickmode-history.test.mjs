import assert from 'node:assert/strict';
import test from 'node:test';
import { createQuickmodeHistory, createQuickmodeModificationCheck, indexQuickmodeTree, quickmodeNodeIsModified } from '../../media/com_breezingformsng/js/admin/quickmode-history.js';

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

test('marks the explicitly moved sibling across undo, redo, branching and reset', () => {
    const child = (id) => ({ attributes: { id }, properties: {}, children: [] });
    const app = appWith({ attributes: { id: 'root' }, properties: {}, children: ['a', 'b', 'c', 'd'].map(child) });
    const history = createQuickmodeHistory(app);
    history.initialize();
    const marked = () => {
        const check = createQuickmodeModificationCheck(app, history);
        return app.dataObject.children.filter(check).map(node => node.attributes.id);
    };
    const move = (from, to) => {
        const children = app.dataObject.children;
        const [node] = children.splice(from, 1);
        children.splice(to, 0, node);
        history.recordMove(node.attributes.id);
        history.capture();
    };
    move(1, 0);
    assert.deepEqual(marked(), ['b'], 'B before A must mark B');
    history.undo();
    assert.deepEqual(marked(), []);
    history.redo();
    assert.deepEqual(marked(), ['b']);
    move(0, 1);
    assert.deepEqual(marked(), [], 'restoring the baseline order clears the marker');
    assert.equal(history.movedIds.size, 0);
    history.undo();
    assert.deepEqual(marked(), ['b']);
    history.undo();
    move(0, 1);
    assert.deepEqual(marked(), ['a'], 'the new branch must forget the undone B move');
    history.redo();
    assert.deepEqual(marked(), ['a']);
    history.initialize();
    assert.deepEqual(marked(), []);
    assert.equal(history.movedIds.size, 0);
});

test('keeps moved IDs aligned when old undo steps are discarded', () => {
    const root = tree();
    root.children.push({ attributes: { id: 'field-2' }, properties: {}, children: [] });
    const app = appWith(root);
    const history = createQuickmodeHistory(app);
    history.limit = 2;
    history.initialize();
    root.children.reverse();
    history.recordMove('field-1');
    history.capture();
    root.properties.title = 'Second';
    history.capture();
    history.undo();
    assert.deepEqual([...history.movedIds], ['field-1']);
    history.redo();
    assert.deepEqual([...history.movedIds], ['field-1']);
});

test('inserting and deleting siblings leaves surviving neighbours unchanged', () => {
    const root = tree();
    const app = appWith(root);
    const history = createQuickmodeHistory(app);
    history.initialize();
    const added = { attributes: { id: 'new' }, properties: {}, children: [] };
    root.children.unshift(added);
    let check = createQuickmodeModificationCheck(app, history);
    assert.equal(check(added), true);
    assert.equal(check(root.children[1]), false);
    root.children.shift();
    check = createQuickmodeModificationCheck(app, history);
    assert.equal(check(root.children[0]), false);
});

test('a shared checker indexes a large sibling list once for the complete render', () => {
    const root = { attributes: { id: 'root' }, children: Array.from({ length: 1000 }, (_, i) => ({ attributes: { id: `field-${i}` } })) };
    const baseline = structuredClone(root);
    let reads = 0;
    const children = root.children;
    Object.defineProperty(root, 'children', { get() { reads++; return children; } });
    const check = createQuickmodeModificationCheck({ dataObject: root }, { baseline });
    const indexedReads = reads;
    assert.ok(indexedReads <= 3, 'the sibling list must not be rescanned for every node');
    children.forEach(node => assert.equal(check(node), false));
    assert.equal(reads, indexedReads);
});


test('a no-op move does not later mark its node as a displaced neighbour', () => {
    const child = id => ({ attributes: { id }, properties: {}, children: [] });
    const app = appWith({ attributes: { id: 'root' }, properties: {}, children: ['a', 'b', 'c'].map(child) });
    const history = createQuickmodeHistory(app);
    history.initialize();
    history.recordMove('b');
    history.capture();
    assert.equal(history.movedIds.size, 0);
    const [a] = app.dataObject.children.splice(0, 1);
    app.dataObject.children.splice(1, 0, a);
    history.recordMove('a');
    history.capture();
    const check = createQuickmodeModificationCheck(app, history);
    assert.deepEqual(app.dataObject.children.filter(check).map(node => node.attributes.id), ['a']);
});
