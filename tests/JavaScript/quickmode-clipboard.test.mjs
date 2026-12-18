import assert from 'node:assert/strict';
import test from 'node:test';
import { createQuickmodeClipboard } from '../../media/com_breezingformsng/js/admin/quickmode-clipboard.js';
import { QuickmodeTreeModel } from '../../media/com_breezingformsng/js/admin/quickmode-tree-model.js';

function memoryStorage() {
    const values = new Map();

    return {
        getItem: (key) => values.get(key) ?? null,
        setItem: (key, value) => values.set(key, value),
        removeItem: (key) => values.delete(key)
    };
}

function element(name) {
    return {
        attributes: { class: 'bfQuickModeElementClass', id: name },
        properties: { type: 'element', bfName: name, name, dbId: 7, label: 'Label' },
        data: { title: name },
        children: []
    };
}

function section(name, children) {
    return {
        attributes: { class: 'bfQuickModeSectionClass', id: `bfQuickModeSection${name}` },
        properties: { type: 'section', name },
        data: { title: name },
        children
    };
}

function form(children = []) {
    return new QuickmodeTreeModel({
        attributes: { class: 'bfQuickModeRootClass', id: 'bfQuickModeRoot' },
        properties: { type: 'root' },
        children: [{
            attributes: { class: 'bfQuickModePageClass', id: 'page1' },
            properties: { type: 'page', pageNumber: 1 },
            children
        }]
    });
}

function paste(model, copy) {
    model.insert('page1', model.recreateIds(copy.node, !copy.sameForm));

    return copy.node;
}

test('a copy made in one form is pasted into another with its names and settings', () => {
    const storage = memoryStorage();
    const source = section('contact', [element('email'), element('phone')]);
    createQuickmodeClipboard({ storage, key: 'k', formId: 1 }).copy(source);

    const clipboard = createQuickmodeClipboard({ storage, key: 'k', formId: 2 });
    const target = form();
    const pasted = paste(target, clipboard.read());

    assert.equal(pasted.properties.name, 'contact');
    assert.deepEqual(pasted.children.map((child) => child.properties.bfName), ['email', 'phone']);
    assert.deepEqual(pasted.children.map((child) => child.attributes.id), ['email', 'phone']);
    assert.equal(pasted.children[0].properties.dbId, 0);
    assert.equal(pasted.children[0].properties.label, 'Label');
    assert.equal(source.children[0].properties.dbId, 7);

    // Pasted a second time, the names are taken: new ones, no collision.
    const again = paste(target, clipboard.read());

    assert.notEqual(again.properties.name, 'contact');
    assert.ok(again.children.every((child) => !['email', 'phone'].includes(child.properties.bfName)));
});

test('a name already used in the target form is not duplicated', () => {
    const target = form([element('email')]);
    const pasted = paste(target, { node: section('contact', [element('email'), element('phone')]), sameForm: false });

    assert.notEqual(pasted.children[0].properties.bfName, 'email');
    assert.equal(pasted.children[1].properties.bfName, 'phone');
});

// The database compares names without case: two of them would share one stored element.
test('names differing only by case count as the same name', () => {
    const target = form([element('Email')]);
    const pasted = paste(target, { node: section('contact', [element('email'), element('Phone'), element('phone')]), sameForm: false });
    const names = target.getElements().map((node) => node.properties.bfName.toLowerCase());

    assert.equal(pasted.children[1].properties.bfName, 'Phone');
    assert.equal(new Set(names).size, names.length);
});

test('a paste into the same form gives new names, even if the original is gone', () => {
    const clipboard = createQuickmodeClipboard({ storage: memoryStorage(), key: 'k', formId: 1 });
    clipboard.copy(element('email'));

    assert.notEqual(paste(form(), clipboard.read()).properties.bfName, 'email');
});

test('the copy is a snapshot and the latest one replaces the previous one', () => {
    const clipboard = createQuickmodeClipboard({ storage: memoryStorage(), key: 'k', formId: 1 });
    const source = element('email');
    clipboard.copy(source);
    source.properties.label = 'Changed';

    assert.equal(clipboard.read().node.properties.label, 'Label');

    clipboard.copy(element('phone'));

    assert.equal(clipboard.read().node.properties.bfName, 'phone');
});

test('a full or missing storage still allows a paste in the page', () => {
    const full = memoryStorage();
    createQuickmodeClipboard({ storage: full, key: 'k', formId: 1 }).copy(element('old'));
    full.setItem = () => { throw new Error('quota'); };

    for (const storage of [full, null]) {
        const clipboard = createQuickmodeClipboard({ storage, key: 'k', formId: 1 });
        clipboard.copy(element('email'));

        assert.equal(clipboard.read().node.properties.bfName, 'email');
    }
});

test('unreadable or unexpected content offers nothing to paste', () => {
    for (const raw of ['not json', '{}', JSON.stringify({ node: { attributes: { id: 'p' }, properties: { type: 'unknown' } } })]) {
        const storage = memoryStorage();
        storage.setItem('k', raw);

        assert.equal(createQuickmodeClipboard({ storage, key: 'k', formId: 1 }).read(), null);
    }
});

function fullForm() {
    return new QuickmodeTreeModel({
        attributes: { class: 'bfQuickModeRootClass', id: 'bfQuickModeRoot' },
        properties: { type: 'root' },
        children: [
            {
                attributes: { class: 'bfQuickModePageClass', id: 'page1' },
                properties: { type: 'page', name: 'Page1' },
                children: [section('contact', [element('email')])]
            },
            {
                attributes: { class: 'bfQuickModePageClass', id: 'page2' },
                properties: { type: 'page', name: 'Page2' },
                children: []
            }
        ]
    });
}

test('a copied page or form is kept by the clipboard', () => {
    const storage = memoryStorage();
    const model = fullForm();
    const clipboard = createQuickmodeClipboard({ storage, key: 'k', formId: 1 });

    clipboard.copy(model.find('page1'));
    assert.equal(clipboard.read().node.properties.type, 'page');

    clipboard.copy(model.root);
    assert.equal(clipboard.read().node.properties.type, 'root');
});

test('a copied page goes to the form level only, a copied form adds its pages there', () => {
    const model = fullForm();
    const page = model.find('page1');
    const root = model.root;
    const sectionNode = model.find('bfQuickModeSectioncontact');

    assert.deepEqual(model.getPasteParts(root, page), [page]);
    assert.deepEqual(model.getPasteParts(model.find('page2'), page), [], 'not into a page');
    assert.deepEqual(model.getPasteParts(sectionNode, page), [], 'not into a section');

    assert.deepEqual(model.getPasteParts(root, root).map((node) => node.attributes.id), ['page1', 'page2']);
    assert.deepEqual(model.getPasteParts(page, root), [], 'a form is not pasted into a page');
    assert.deepEqual(model.getPasteParts(root, sectionNode), [], 'a section is not pasted into the form level');
    assert.deepEqual(model.getPasteParts(page, sectionNode), [sectionNode]);
});

test('pasting a copied form duplicates its pages with identifiers of their own', () => {
    const storage = memoryStorage();
    const model = fullForm();
    const clipboard = createQuickmodeClipboard({ storage, key: 'k', formId: 1 });

    clipboard.copy(model.root);
    const copy = clipboard.read();

    model.getPasteParts(model.root, copy.node).forEach((part) => {
        model.insert('bfQuickModeRoot', model.recreateIds(part, !copy.sameForm));
    });

    const pages = model.getChildren(model.root);
    assert.equal(pages.length, 4);
    assert.equal(new Set(pages.map((node) => node.attributes.id)).size, 4);
    assert.equal(model.getChildren(pages[2]).length, 1, 'the copied page keeps its section');
});
