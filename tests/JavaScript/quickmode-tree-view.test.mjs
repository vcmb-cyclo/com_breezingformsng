import assert from 'node:assert/strict';
import test from 'node:test';
import { QuickmodeTreeModel } from '../../media/com_breezingformsng/js/admin/quickmode-tree-model.js';
import { createQuickmodeTreeView } from '../../media/com_breezingformsng/js/admin/quickmode-tree-view.js';

// Stand-in for the few jQuery calls the tree view makes: option lookups, the
// ready callback, delegated handlers, the escaping text()/html() pair and the
// jsTree instance of the tree.
function installJQuery({ instance = null, optionCount = 0 } = {}) {
    const delegated = new Map();
    const escape = (value) => String(value).replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;');

    globalThis.JQuery = (target) => {
        if (typeof target === 'function') {
            target();
            return undefined;
        }

        if (typeof target !== 'string') {
            return { on: (_event, selector, handler) => delegated.set(selector, handler) };
        }

        if (target.startsWith('<div')) {
            let text = '';
            const element = {
                text: (value) => { text = value; return element; },
                html: () => escape(text),
            };

            return element;
        }

        return {
            length: target.startsWith('#bfElementType option') ? optionCount : 0,
            jstree: () => (target === '#bfElementExplorer' ? instance : null),
            prop: () => undefined,
        };
    };

    return delegated;
}

function installBrowser({ debugMode = false, formId = 0 } = {}) {
    const storage = new Map();
    const events = new Map();

    globalThis.BFQMConfig = { debugMode, formId };
    globalThis.Joomla = { Text: { _: (key) => key } };
    globalThis.window = {
        addEventListener: (name, callback) => events.set(name, callback),
        localStorage: {
            getItem: (key) => (storage.has(key) ? storage.get(key) : null),
            setItem: (key, value) => storage.set(key, value),
        },
    };
    globalThis.document = { getElementById: () => null };

    return { storage, events };
}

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
    const { events } = installBrowser({ debugMode: true, formId: 125 });
    globalThis.Joomla = { Text: { _: () => 'Custom validation is empty' } };
    installJQuery({ optionCount: 1 });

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
    installBrowser();
    installJQuery();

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

test('the "Show names" switch relabels the rows with names, keeps the choice and escapes it', () => {
    const root = {
        attributes: { id: 'root', class: 'bfQuickModeRootClass' },
        properties: { type: 'root', title: 'Contact form', name: 'contact_form' },
        data: { title: 'Contact form' },
        children: [{
            attributes: { id: 'section-1', class: 'bfQuickModeSectionClass' },
            properties: { type: 'section', title: 'About you', name: 'about_you' },
            data: { title: 'About you' },
            children: [{
                attributes: { id: 'field-1', class: 'bfQuickModeElementClass' },
                properties: { type: 'element', bfType: 'bfTextfield', title: 'Full name', bfName: 'full<name>' },
                data: { title: 'Full name' },
                children: [],
            }],
        }],
    };
    const texts = new Map();
    const instance = {
        get_node: () => ({}),
        set_text: (id, text) => texts.set(id, text),
    };
    const { storage } = installBrowser();
    const delegated = installJQuery({ instance });
    let indicatorsRefreshed = 0;
    const app = {
        dataObject: root,
        history: { capture() {} },
        createModificationCheck: () => () => false,
        nodeIsModified: () => false,
        nodeShowsScriptMark: () => false,
        refreshModificationIndicators: () => { indicatorsRefreshed++; },
        treeModel: new QuickmodeTreeModel(root),
    };
    const view = createQuickmodeTreeView(app);

    assert.equal(view.toJsTreeNode(root).children[0].children[0].text, 'Full name', 'labels by default');
    assert.equal(typeof delegated.get('#treeShowNames'), 'function');

    delegated.get('#treeShowNames').call({ checked: true });

    assert.equal(texts.get('root'), 'contact_form');
    assert.equal(texts.get('section-1'), 'about_you');
    assert.equal(texts.get('field-1'), 'full&lt;name&gt;', 'element names live in bfName and are escaped');
    assert.equal(storage.get('bfng.quickmode.treeNames'), '1');
    assert.equal(indicatorsRefreshed, 1);
    assert.equal(view.toJsTreeNode(root).children[0].text, 'about_you');

    delegated.get('#treeShowNames').call({ checked: false });

    assert.equal(texts.get('field-1'), 'Full name');
    assert.equal(storage.get('bfng.quickmode.treeNames'), '0');

    storage.set('bfng.quickmode.treeNames', '1');
    const reopened = createQuickmodeTreeView(app);

    assert.equal(reopened.toJsTreeNode(root).children[0].text, 'about_you', 'the choice is read back at start-up');
});
