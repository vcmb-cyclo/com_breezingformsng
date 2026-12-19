import assert from 'node:assert/strict';
import test from 'node:test';
import {
    FRAGMENT_MAX_LENGTH,
    parseFragment,
    serializeFragment
} from '../../media/com_breezingformsng/js/admin/quickmode-fragment-transfer.js';

function element(name, extra = {}) {
    return {
        attributes: { class: 'bfQuickModeElementClass', id: name },
        properties: { type: 'element', bfType: 'bfTextfield', bfName: name, ...extra },
        data: { title: name },
        children: []
    };
}

function section(children) {
    return {
        attributes: { class: 'bfQuickModeSectionClass', id: 'bfQuickModeSection1' },
        properties: { type: 'section', name: 'Section' },
        data: { title: 'Section' },
        children
    };
}

test('a section copied as text comes back whole', () => {
    const copy = section([element('a'), element('b')]);
    const result = parseFragment(serializeFragment(copy), { canEditCode: true });

    assert.equal(result.error, undefined);
    assert.equal(result.node.children.length, 2);
    assert.deepEqual(result.report, { unknownTypes: [], libraryLinks: 0, removedCode: 0 });
});

test('text that is not a fragment is refused', () => {
    for (const text of ['', '   ', 'https://example.org', '{"a":1}', '[1,2]', 'null']) {
        assert.ok(parseFragment(text).error, text);
    }

    assert.equal(parseFragment('').error, 'empty');
    assert.equal(parseFragment('https://example.org').error, 'not-fragment');
});

test('an unknown version and an oversized text are refused', () => {
    const future = JSON.stringify({ format: 'breezingformsng-fragment', version: 99, node: section([]) });

    assert.equal(parseFragment(future).error, 'version');
    assert.equal(parseFragment('x'.repeat(FRAGMENT_MAX_LENGTH + 1)).error, 'too-large');
});

test('an element of an unknown type is left out and named', () => {
    const copy = section([element('a'), element('b', { bfType: 'bfFuture' })]);
    const result = parseFragment(serializeFragment(copy), { canEditCode: true });

    assert.equal(result.node.children.length, 1);
    assert.deepEqual(result.report.unknownTypes, ['bfFuture']);
});

test('a lone element of an unknown type gives nothing to paste', () => {
    const result = parseFragment(serializeFragment(element('a', { bfType: 'bfFuture' })));

    assert.equal(result.error, 'empty-fragment');
    assert.deepEqual(result.report.unknownTypes, ['bfFuture']);
});

test('custom code is kept only for a user allowed to edit code', () => {
    const copy = section([element('a', { validationCondition: 2, validationCode: 'x()', initCondition: 2, initCode: 'y()' })]);

    const allowed = parseFragment(serializeFragment(copy), { canEditCode: true });
    assert.equal(allowed.node.children[0].properties.validationCode, 'x()');
    assert.equal(allowed.report.removedCode, 0);

    const denied = parseFragment(serializeFragment(copy), { canEditCode: false });
    const props = denied.node.children[0].properties;
    assert.equal(props.validationCode, '');
    assert.equal(props.validationCondition, 0);
    assert.equal(props.initCode, '');
    assert.equal(denied.report.removedCode, 2);
});

test('the script of the form entry is removed without the right to edit code', () => {
    const copy = {
        attributes: { class: 'bfQuickModeRootClass', id: 'root' },
        properties: { type: 'root', submittedScriptCondidtion: 2, submittedScriptCode: 'z()' },
        children: []
    };
    const denied = parseFragment(serializeFragment(copy), { canEditCode: false });

    assert.equal(denied.node.properties.submittedScriptCode, '');
    assert.equal(denied.node.properties.submittedScriptCondidtion, -1);
    assert.equal(denied.report.removedCode, 1);
});

test('a library script of another site is unlinked, whatever the right', () => {
    const copy = section([element('a', { initCondition: 1, initId: 42 })]);
    const result = parseFragment(serializeFragment(copy), { canEditCode: true });
    const props = result.node.children[0].properties;

    assert.equal(props.initCondition, 0);
    assert.equal(props.initId, 0);
    assert.equal(result.report.libraryLinks, 1);
});

test('a malformed node is refused', () => {
    const bad = JSON.stringify({ format: 'breezingformsng-fragment', version: 1, node: { properties: { type: 'nope' } } });

    assert.equal(parseFragment(bad).error, 'not-fragment');
});
