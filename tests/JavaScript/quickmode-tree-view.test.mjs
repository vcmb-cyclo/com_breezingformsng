import assert from 'node:assert/strict';
import test from 'node:test';
import { QuickmodeTreeModel } from '../../media/com_breezingformsng/js/admin/quickmode-tree-model.js';
import { createQuickmodeTreeView } from '../../media/com_breezingformsng/js/admin/quickmode-tree-view.js';

test('projects the canonical tree to jsTree labels, validation state and icons', () => {
    const root = {
        attributes: { id: 'root', class: 'bfQuickModeRootClass' },
        properties: { type: 'root', title: 'Form' },
        data: { title: 'Form' },
        children: [{
            attributes: { id: 'field-1', class: 'bfQuickModeElementClass' },
            properties: {
                type: 'element', bfType: 'bfTextfield', dbId: 7,
                validationCondition: 2, validationCode: '', title: 'Name',
            },
            data: { title: 'Name', icon: 'persisted-icon.png' },
            children: [],
        }],
    };
    const events = new Map();
    globalThis.BFQMConfig = { debugMode: true, formId: 125 };
    globalThis.Joomla = { Text: { _: () => 'Custom validation is empty' } };
    globalThis.JQuery = (selector) => ({
        length: selector.startsWith('#bfElementType option') ? 1 : 0,
        jstree: () => null,
    });
    globalThis.window = { addEventListener: (name, callback) => events.set(name, callback) };
    globalThis.document = { getElementById: () => null };

    let checksCreated = 0;
    const app = {
        dataObject: root,
        history: { capture() {} },
        createModificationCheck: () => { checksCreated++; return () => false; },
        nodeIsModified: (_node, check) => check(_node),
        nodeShowsScriptMark: () => false,
        treeModel: new QuickmodeTreeModel(root),
    };
    const view = createQuickmodeTreeView(app);
    const projected = view.toJsTreeNode(root);

    assert.equal(checksCreated, 1, 'one shared check for the entire tree projection');
    assert.equal(projected.text, '125 - Form');
    assert.equal(projected.children[0].text, '7 - Name');
    assert.equal(projected.children[0].icon, 'bfng-tree__icon bfng-type-icon--bfElementTypeText');
    assert.equal(projected.children[0].a_attr.class, 'bfng-tree-validation-error');
    assert.equal(projected.children[0].a_attr.title, 'Custom validation is empty');
    assert.equal(projected.children[0].state.opened, true);
    assert.equal(typeof events.get('bfqm:debug'), 'function');
});

test('keeps refresh and selection methods available on the editor app', () => {
    const root = {
        attributes: { id: 'root', class: 'bfQuickModeRootClass' },
        properties: { type: 'root' },
        children: [],
    };
    let completed = false;
    globalThis.BFQMConfig = { debugMode: false, formId: 0 };
    globalThis.Joomla = { Text: { _: (key) => key } };
    globalThis.JQuery = () => ({ jstree: () => null });
    globalThis.window = { addEventListener() {} };
    globalThis.document = { getElementById: () => null };

    const app = {
        dataObject: root,
        history: { capture() {} },
        createModificationCheck: () => () => false,
        nodeIsModified: (_node, check) => check(_node),
        nodeShowsScriptMark: () => false,
        treeModel: new QuickmodeTreeModel(root),
    };
    createQuickmodeTreeView(app);
    app.refreshTree(() => { completed = true; });
    app.selectTreeBranch('root');

    assert.equal(completed, true);
});
