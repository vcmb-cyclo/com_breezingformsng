import test from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { runInNewContext } from 'node:vm';
import { indexQuickmodeTree, quickmodeNodeIsModified, createQuickmodeModificationCheck } from '../../media/com_breezingformsng/js/admin/quickmode-history.js';

const source = readFileSync(new URL('../../media/com_breezingformsng/js/admin/quickmode-modification-indicators.js', import.meta.url), 'utf8')
    .replace(/^import .*;\r?\n/gm, '').replace('export function ', 'function ');

test('form indicators use persisted slots before lazy controls load and live editor values afterwards', () => {
    let loaded = false;
    let code = '  ';
    const app = { getNodeClass: node => node.kind };
    const context = {
        window: { BFQMConfig: { formIndicators: { script1cond: 1, script1code: 'hidden', piece4cond: 2 } } },
        document: { querySelector: selector => loaded && selector.includes('script1')
            ? selector.includes(':checked') ? { value: '1' } : { id: 'editor', value: 'stale' } : null },
        JoomlaEditor: { get: () => ({ getValue: () => code }) },
        Joomla: { Text: { _: key => key } },
    };
    runInNewContext(source, context);
    context.installQuickmodeModificationIndicators(app, {});
    assert.equal(app.formIndicator('S').warning, true);
    assert.equal(app.formIndicator('P').visible, true);
    assert.equal(app.nodeIndicator({ kind: 'bfQuickModeElementClass' }, 'P').visible, false);
    loaded = true;
    assert.equal(app.formIndicator('S').warning, false);
    code = 'hidden editor code';
    assert.equal(app.formIndicator('S').warning, true);
});

test('HTML edit links track page, section and translated content, including restoring the saved value', () => {
    const keys = ['pageIntro', 'pageIntro_translationfr-FR', 'description', 'description_translationfr-FR'];
    const links = keys.map(key => ({ dataset: { bfHtmlProperty: key }, marked: false,
        classList: { toggle(_name, marked) { links.find(link => link.classList === this).marked = marked; } },
    }));
    const node = { attributes: { id: 'page1' }, properties: Object.fromEntries(keys.map(key => [key, '<p>Saved</p>'])) };
    const history = { baseline: structuredClone(node) };
    const app = { selectedTreeElement: node };
    const context = { indexQuickmodeTree, quickmodeNodeIsModified, createQuickmodeModificationCheck,
        document: { querySelectorAll: () => links } };
    runInNewContext(source, context);
    context.installQuickmodeModificationIndicators(app, history);
    app.refreshHtmlModificationIndicators();
    assert.ok(links.every(link => !link.marked));
    for (const [index, key] of keys.entries()) {
        node.properties[key] = '<p>Edited</p>';
        app.refreshHtmlModificationIndicators();
        assert.equal(links[index].marked, true);
        node.properties[key] = '<p>Saved</p>';
        app.refreshHtmlModificationIndicators();
        assert.equal(links[index].marked, false);
    }
    node.properties.pageIntro = '<p>Saved again</p>';
    history.baseline = structuredClone(node);
    app.refreshHtmlModificationIndicators();
    assert.ok(links.every(link => !link.marked));
});

function treeIndicators({ panelEdited, modifiedIds, debug = false, childrenById = {} }) {
    const anchors = new Map();
    const nodes = ['a', 'b', 'c'].map(id => ({ attributes: { id }, properties: {} }));
    nodes.forEach(node => anchors.set(node.attributes.id, { marked: false }));
    const instance = {
        get_json: () => nodes.map(node => ({ id: node.attributes.id })),
        get_node: id => ({ children: () => ({ get: () => null, toggleClass(name, marked) {
            if (name === 'bfng-tree-modified') { anchors.get(id).marked = marked; }
            if (name === 'bfng-tree-modified-parent') { anchors.get(id).parentMarked = marked; }
            if (name === 'bfng-tree-script') { anchors.get(id).script = marked; }
            return this;
        } }) }),
    };
    const history = { baseline: {}, isPanelEdited: () => panelEdited };
    const app = { selectedTreeElement: nodes[2], treeModel: {
        find: id => nodes.find(node => node.attributes.id === id),
        getChildren: node => (childrenById[node.attributes.id] || []).map(id => nodes.find(child => child.attributes.id === id)),
    } };
    const context = { indexQuickmodeTree, quickmodeNodeIsModified, createQuickmodeModificationCheck,
        JQuery: () => ({ jstree: () => instance }),
        window: { BFQMConfig: { debugMode: debug } }, document: { querySelectorAll: () => [], getElementById: () => null } };
    runInNewContext(source, context);
    context.installQuickmodeModificationIndicators(app, history);
    app.nodeIsModified = node => modifiedIds.includes(node.attributes.id);

    return { app, anchors };
}

test('tree markers are recalculated for every node, so a modified node left stays marked', () => {
    const { app, anchors } = treeIndicators({ panelEdited: false, modifiedIds: ['a'] });
    app.refreshModificationIndicators();
    assert.deepEqual([...anchors].map(([id, anchor]) => [id, anchor.marked]), [['a', true], ['b', false], ['c', false]]);
});

test('the node being typed in keeps its marker until the edit is committed', () => {
    const { app, anchors } = treeIndicators({ panelEdited: true, modifiedIds: [] });
    app.refreshModificationIndicators();
    assert.equal(anchors.get('c').marked, true);
    assert.equal(anchors.get('a').marked, false);
});

test('marks every ancestor of a modified descendant and clears the marks when the change is reverted', () => {
    const modifiedIds = ['c'];
    const { app, anchors } = treeIndicators({
        panelEdited: false, modifiedIds, childrenById: { a: ['b'], b: ['c'] },
    });

    app.refreshModificationIndicators();
    assert.deepEqual([...anchors.values()].map(anchor => anchor.parentMarked), [true, true, false]);
    assert.deepEqual([...anchors.values()].map(anchor => anchor.marked), [false, false, true]);
    assert.ok([...anchors.values()].every(anchor => !anchor.script));

    modifiedIds.length = 0;
    app.refreshModificationIndicators();
    assert.ok([...anchors.values()].every(anchor => !anchor.parentMarked && !anchor.marked));
});

test('in debug mode only a field with an initialisation or action script gets the "S" mark', () => {
    const withScript = { properties: { initCondition: 0, actionCondition: 2 } };
    const withoutScript = { properties: { initCondition: 0, actionCondition: 0 } };
    const getNodeClass = (node) => (node.page ? 'bfQuickModePageClass' : 'bfQuickModeElementClass');

    const off = treeIndicators({ panelEdited: false, modifiedIds: [] }).app;
    off.getNodeClass = getNodeClass;
    assert.equal(off.nodeShowsScriptMark(withScript), false);

    const on = treeIndicators({ panelEdited: false, modifiedIds: [], debug: true }).app;
    on.getNodeClass = getNodeClass;
    assert.equal(on.nodeShowsScriptMark(withScript), true);
    assert.equal(on.nodeShowsScriptMark(withoutScript), false);
    assert.equal(on.nodeShowsScriptMark({ page: true, properties: { initCondition: 2 } }), false);

    const classOf = (node) => node.root ? 'bfQuickModeRootClass' : getNodeClass(node);
    on.getNodeClass = classOf;
    assert.equal(on.nodeShowsScriptMark({ root: true, properties: { submittedScriptCondidtion: 2 } }), true);
    assert.equal(on.nodeShowsScriptMark({ root: true, properties: { submittedScriptCondidtion: 1 } }), true);
    assert.equal(on.nodeShowsScriptMark({ root: true, properties: { submittedScriptCondidtion: 0 } }), false);
    assert.equal(on.nodeShowsScriptMark({ root: true, properties: { submittedScriptCondidtion: -1 } }), false);
});

test('the property baseline also covers the element Scripts tab', () => {
    const selectors = [];
    const chain = { filter: () => chain, find: () => chain, each: () => chain };
    const app = { selectedTreeElement: { attributes: { id: 'e1' } } };
    const context = { indexQuickmodeTree, quickmodeNodeIsModified, createQuickmodeModificationCheck,
        JQuery: (selector) => { selectors.push(selector); return chain; } };
    runInNewContext(source, context);
    context.installQuickmodeModificationIndicators(app, {});
    app.rememberPropertyBaseline();
    assert.ok(selectors.some(selector => selector.includes('#bfQuickModeRight .bfScripts')));
});

test('in debug mode only a field with a library or custom validation gets the "V" mark', () => {
    const getNodeClass = (node) => (node.page ? 'bfQuickModePageClass' : 'bfQuickModeElementClass');
    const off = treeIndicators({ panelEdited: false, modifiedIds: [] }).app;
    off.getNodeClass = getNodeClass;
    assert.equal(off.nodeShowsValidationMark({ properties: { validationCondition: 1 } }), false);

    const on = treeIndicators({ panelEdited: false, modifiedIds: [], debug: true }).app;
    on.getNodeClass = getNodeClass;
    assert.equal(on.nodeShowsValidationMark({ properties: { validationCondition: 1 } }), true);
    assert.equal(on.nodeShowsValidationMark({ properties: { validationCondition: 2 } }), true);
    assert.equal(on.nodeShowsValidationMark({ properties: { validationCondition: 0 } }), false);
    assert.equal(on.nodeShowsValidationMark({ page: true, properties: { validationCondition: 1 } }), false);
});

test('the Validation tab shows one letter and describes the active rules', () => {
    const badge = { classList: { toggle() {} }, hidden: true, textContent: '', title: '', setAttribute(name, value) { this[name] = value; } };
    const node = { attributes: { id: 'e1' }, properties: {} };
    const app = {
        selectedTreeElement: node,
        getNodeClass: () => 'bfQuickModeElementClass',
        elementScripts: { validation: [{ id: 7, name: 'ff_valuenotempty', title: 'Value not empty' }] },
    };
    const context = { indexQuickmodeTree, quickmodeNodeIsModified, createQuickmodeModificationCheck,
        document: { getElementById: (id) => (id === 'bfValidationBadge' ? badge : null) },
        Joomla: { Text: { _: (key) => key } } };
    runInNewContext(source, context);
    context.installQuickmodeModificationIndicators(app, {});

    app.refreshValidationBadge();
    assert.equal(badge.hidden, true);

    node.properties = { required: true, validationCondition: 1, validationId: 7 };
    app.refreshValidationBadge();
    assert.deepEqual([badge.hidden, badge.textContent, badge.title],
        [false, 'V', 'COM_BREEZINGFORMSNG_QM_INDICATOR_VALIDATION_ACTIVE: COM_BREEZINGFORMSNG_ELEMENT_VALIDATION_REQUIRED; COM_BREEZINGFORMSNG_QM_INDICATOR_LIBRARY_ACTIVE: Value not empty']);

    node.properties = { required: false, validationCondition: 2 };
    app.refreshValidationBadge();
    assert.deepEqual([badge.textContent, badge.title], ['V', 'COM_BREEZINGFORMSNG_QM_INDICATOR_VALIDATION_ACTIVE: COM_BREEZINGFORMSNG_QM_INDICATOR_CUSTOM_ACTIVE']);
});

test('hidden custom code takes warning precedence without losing active library details or changing data', () => {
    const app = {
        getNodeClass: node => node.root ? 'bfQuickModeRootClass' : 'bfQuickModeElementClass',
        elementScripts: { init: [{ id: 8, title: 'Initial library' }] },
    };
    const context = { Joomla: { Text: { _: key => key } } };
    runInNewContext(source, context);
    context.installQuickmodeModificationIndicators(app, {});
    const node = { properties: { initCondition: 1, initId: 8, initCode: 'old custom', actionCondition: 2, actionCode: 'active', logging: true } };
    const before = structuredClone(node);
    const state = app.nodeIndicator(node, 'S');
    assert.equal(state.visible, true);
    assert.equal(state.warning, true);
    assert.match(state.details, /Initial library/);
    assert.match(state.details, /CUSTOM_INACTIVE/);
    assert.match(state.details, /CUSTOM_ACTIVE/);
    assert.equal(app.nodeIndicator(node, 'L').visible, false);
    const notLogged = app.nodeIndicator({ properties: { logging: false } }, 'L');
    assert.equal(notLogged.visible, true);
    assert.equal(notLogged.warning, true);
    assert.deepEqual(node, before);
    node.properties.initCode = '  \n ';
    assert.equal(app.nodeIndicator(node, 'S').warning, false);
    node.properties = { validationCondition: 0, validationCode: 'old validation' };
    assert.equal(app.nodeIndicator(node, 'V').warning, true);
    assert.doesNotMatch(app.nodeIndicator(node, 'V').details, /VALIDATION_ACTIVE/);
    node.properties = { required: true };
    assert.equal(app.nodeIndicator(node, 'V').visible, true);
    assert.equal(app.nodeIndicator(node, 'L').visible, false);
    const root = { root: true, properties: { submittedScriptCondidtion: 0, submittedScriptCode: 'old submitted' } };
    assert.equal(app.nodeIndicator(root, 'S').warning, true);
    assert.match(app.nodeIndicator(root, 'S').details, /SUBMITTED_SCRIPT/);
    assert.equal(app.nodeIndicator(root, 'L').visible, false);
});

test('turning debug off clears indicator tooltips while preserving the empty validation warning', () => {
    const config = { debugMode: true };
    const app = { getNodeClass: () => 'bfQuickModeElementClass' };
    const context = {
        window: { BFQMConfig: config },
        Joomla: { Text: { _: key => key } },
        document: { createElement: () => ({ setAttribute() {} }) },
    };
    runInNewContext(source, context);
    context.installQuickmodeModificationIndicators(app, {});
    const anchor = { title: '', querySelectorAll: () => [], appendChild() {},
        setAttribute(name, value) { this[name] = value; } };
    const node = { properties: { initCondition: 1, logging: true } };
    app.syncTreeMarks(anchor, node);
    assert.match(anchor.title, /LIBRARY_ACTIVE/);
    config.debugMode = false;
    app.syncTreeMarks(anchor, node);
    assert.equal(anchor.title, '');
    assert.equal(anchor['data-bf-indicator-tooltip'], '');
    node.properties = { validationCondition: 2, validationCode: '' };
    config.debugMode = true;
    app.syncTreeMarks(anchor, node);
    assert.match(anchor.title, /EMPTY_CUSTOM_VALIDATION/);
    config.debugMode = false;
    app.syncTreeMarks(anchor, node);
    assert.equal(anchor.title, 'COM_BREEZINGFORMSNG_QM_EMPTY_CUSTOM_VALIDATION');
    assert.equal(anchor['data-bf-indicator-tooltip'], anchor.title);
    node.properties = {};
    app.syncTreeMarks(anchor, node, { modified: true, parent: true });
    assert.equal(anchor.title, 'COM_BREEZINGFORMSNG_QM_UNSAVED_CHANGES');
    app.syncTreeMarks(anchor, node, { modified: false, parent: true });
    assert.equal(anchor.title, 'COM_BREEZINGFORMSNG_QM_CONTAINS_UNSAVED_CHANGES');
    app.syncTreeMarks(anchor, node, { modified: false, parent: false });
    assert.equal(anchor.title, '');
});
