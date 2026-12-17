import assert from 'node:assert/strict';
import test from 'node:test';
import { readFileSync } from 'node:fs';

const source = readFileSync(new URL('../../media/com_breezingformsng/js/admin/quickmode-save.js', import.meta.url), 'utf8')
    .replace('com_breezingformsng.editor-value', new URL('../../media/com_breezingformsng/js/admin/editor-value.js', import.meta.url).href);
const { splitQuickmodeSavePayload, markEditorSaved } = await import('data:text/javascript;base64,' + Buffer.from(source).toString('base64'));

test('acknowledges saved rich text without rewriting its content', () => {
    for (const type of ['jce', 'tinymce']) {
        let dirty = true;
        const raw = { setDirty: (value) => { dirty = value; } };
        markEditorSaved({ getType: () => type, getRawInstance: () => raw });
        assert.equal(dirty, false);
    }
    assert.doesNotThrow(() => markEditorSaved(undefined));
    assert.doesNotThrow(() => markEditorSaved({ getType: () => 'codemirror' }));
});

test('splits the base64 payload at the server chunk limit without losing bytes', () => {
    const payload = 'x'.repeat(40001);
    const chunks = splitQuickmodeSavePayload(payload);

    assert.deepEqual(chunks.map((chunk) => chunk.length), [20000, 20000, 1]);
    assert.equal(chunks.join(''), payload);
});

test('keeps a short payload in one chunk and an empty payload empty', () => {
    assert.deepEqual(splitQuickmodeSavePayload('abc'), ['abc']);
    assert.deepEqual(splitQuickmodeSavePayload(''), []);
});
