import assert from 'node:assert/strict';
import test from 'node:test';
import { readFileSync } from 'node:fs';
import { runInNewContext } from 'node:vm';
import { QuickmodeTreeModel } from '../../media/com_breezingformsng/js/admin/quickmode-tree-model.js';
import { createQuickmodeHistory, quickmodeNodeIsModified } from '../../media/com_breezingformsng/js/admin/quickmode-history.js';

const source = readFileSync(new URL('../../media/com_breezingformsng/js/admin/quickmode-tree-controller.js', import.meta.url), 'utf8')
    .replace(/^import .*;\r?\n/gm, '').replaceAll('export function ', 'function ');

test('the shared keyboard and drag adapter records the moved field, not its neighbour', () => {
    const node = (id, type, children = []) => ({ attributes: { id }, properties: { type }, children });
    const root = node('root', 'root', [node('page', 'page', [node('a', 'element'), node('b', 'element')])]);
    const app = { dataObject: root, treeModel: new QuickmodeTreeModel(root), refreshModificationIndicators() {} };
    const context = { document: { getElementById: () => null }, window: { dispatchEvent() {} } };
    // The history module uses the same minimal browser globals as the editor.
    globalThis.document = context.document;
    globalThis.window = context.window;
    app.history = createQuickmodeHistory(app);
    app.history.initialize();
    runInNewContext(source, context);
    context.installQuickmodeTreeMethods(app);

    assert.equal(app.moveDataObjectItem('b', 'page', 0, root), true);
    assert.equal(quickmodeNodeIsModified(app, app.history, app.treeModel.find('b')), true);
    assert.equal(quickmodeNodeIsModified(app, app.history, app.treeModel.find('a')), false);
});
