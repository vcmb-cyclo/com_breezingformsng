import test from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { runInNewContext } from 'node:vm';
import { QuickmodeTreeModel } from '../../media/com_breezingformsng/js/admin/quickmode-tree-model.js';

const source = readFileSync(new URL('../../media/com_breezingformsng/js/admin/quickmode-app-properties.js', import.meta.url), 'utf8');
const handler = source.match(/appScope\.createTreeItem = (function \(obj, onComplete\) \{[\s\S]*?\n {8}\});/)[1];

function node(id, type, children = []) {
    return { attributes: { id }, properties: { type }, children };
}

for (const parentType of ['page', 'section']) {
    for (const index of [0, 1, 2]) {
        test(`inserts after element ${index + 1} of a ${parentType}, preserving siblings and data`, () => {
            const children = ['first', 'middle', 'last'].map(id => node(id, 'element'));
            children[1].properties.bfName = 'saved_name';
            const parent = node('parent', parentType, children);
            const root = node('root', 'root', [parentType === 'page' ? parent : node('page', 'page', [parent])]);
            const appScope = {
                selectedTreeElement: children[index],
                treeModel: new QuickmodeTreeModel(root),
                refreshTree: callback => callback(),
                showEditorErrors: message => assert.fail(message),
            };
            const create = runInNewContext(`(${handler})`, { appScope, BFQMConfig: { labels: {} } });
            let selected;
            create(node('new', 'element'), () => { selected = 'new'; });
            const expected = ['first', 'middle', 'last'];
            expected.splice(index + 1, 0, 'new');
            assert.deepEqual(parent.children.map(child => child.attributes.id), expected);
            assert.equal(appScope.treeModel.getParent('new'), parent);
            assert.equal(selected, 'new');
            assert.equal(appScope.treeModel.find('middle').properties.bfName, 'saved_name');
            const reloaded = new QuickmodeTreeModel(JSON.parse(JSON.stringify(root)));
            assert.deepEqual(reloaded.find('parent').children.map(child => child.attributes.id), expected);
        });
    }

    test(`still appends inside a selected ${parentType}`, () => {
        const parent = node('parent', parentType, [node('existing', 'element')]);
        const root = node('root', 'root', [parentType === 'page' ? parent : node('page', 'page', [parent])]);
        const appScope = {
            selectedTreeElement: parent,
            treeModel: new QuickmodeTreeModel(root),
            refreshTree() {},
            showEditorErrors: message => assert.fail(message),
        };
        const create = runInNewContext(`(${handler})`, { appScope, BFQMConfig: { labels: {} } });
        create(node('new', 'element'));
        assert.deepEqual(parent.children.map(child => child.attributes.id), ['existing', 'new']);
    });
}
