import assert from 'node:assert/strict';
import test from 'node:test';
import { splitQuickmodeSavePayload } from '../../media/com_breezingformsng/js/admin/quickmode-save.js';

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
