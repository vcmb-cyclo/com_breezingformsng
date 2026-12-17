import assert from 'node:assert/strict';
import test from 'node:test';
import { splitQuickmodeSavePayload, markEditorSaved } from '../../media/com_breezingformsng/js/admin/quickmode-save.js';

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
