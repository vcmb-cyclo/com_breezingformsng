import test from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { runInNewContext } from 'node:vm';
import { indexQuickmodeTree, quickmodeNodeIsModified, createQuickmodeModificationCheck } from '../../media/com_breezingformsng/js/admin/quickmode-history.js';

const source = readFileSync(new URL('../../media/com_breezingformsng/js/admin/quickmode-modification-indicators.js', import.meta.url), 'utf8')
    .replace(/^import .*;\r?\n/, '').replace('export function ', 'function ');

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

test('the Validation tab counts the rules of the selected field and names them in a tooltip', () => {
    const badge = { hidden: true, textContent: '', title: '', setAttribute(name, value) { this[name] = value; } };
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
        [false, '2', 'COM_BREEZINGFORMSNG_ELEMENT_VALIDATION_REQUIRED, Value not empty']);

    node.properties = { required: false, validationCondition: 2 };
    app.refreshValidationBadge();
    assert.deepEqual([badge.textContent, badge.title], ['1', 'COM_BREEZINGFORMSNG_CUSTOM']);
});
