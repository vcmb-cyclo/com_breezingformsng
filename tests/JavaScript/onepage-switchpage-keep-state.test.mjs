import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { runInNewContext } from 'node:vm';

const source = readFileSync(new URL('../../media/com_breezingformsng/js/site/quickmode-onepage-switchpage.js', import.meta.url), 'utf8');

function run(args) {
    const initialized = [];
    const element = { css() { return element; }, ScrollTo() {} };
    const context = {
        ff_currentpage: 1,
        ff_initialize: (condition) => initialized.push(condition),
        JQuery: () => element,
    };
    runInNewContext(`${source}\nff_switchpage(...args);`, { ...context, args });

    return initialized;
}

// A normal page change still runs the page initializers.
assert.deepEqual(run([2]), ['pageentry']);

// Returning to a failing field after a validation error must keep the visitor's entries.
assert.deepEqual(run([1, true]), []);
console.log('onepage-switchpage-keep-state: ok');
