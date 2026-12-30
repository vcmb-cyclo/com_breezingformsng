import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';

// jQuery reads instead of writes on .prop('checked', undefined): an element saved without an
// option (an element made by MCP, for instance) kept the box of the element shown before it,
// and its next save stored that option, such as "Hide label", without anyone ticking it.
test('each property box of the editor is set from a boolean, never from a missing option', () => {
    const source = readFileSync(
        new URL('../../media/com_breezingformsng/js/admin/quickmode-app-properties.js', import.meta.url),
        'utf8'
    );
    const raw = source.match(/\.prop\('checked',\s*mdata\.[A-Za-z0-9_]+\s*\)/g) ?? [];

    assert.deepEqual(raw, []);
    assert.ok(source.includes(".prop('checked', !!mdata.hideLabel)"));
});
