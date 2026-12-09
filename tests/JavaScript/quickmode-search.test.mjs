import assert from 'node:assert/strict';
import test from 'node:test';
import { initializeQuickmodeSearch } from '../../media/com_breezingformsng/js/admin/quickmode-search.js';

test('searches tree properties and selects a matching node from the result', () => {
    let searchHandler;
    const results = [];
    const resultList = {
        empty() {
            results.length = 0;
            return this;
        },
    };
    globalThis.JQuery = (selector) => {
        if (selector === '#bfFormSearch') {
            return { on: (_event, handler) => { searchHandler = handler; } };
        }
        if (selector === '#bfFormSearchResults') {
            return resultList;
        }
        if (selector.startsWith('<button')) {
            const button = {
                text(value) { this.label = value; return this; },
                on(_event, handler) { this.activate = handler; return this; },
                appendTo() { results.push(this); return this; },
            };
            return button;
        }
        throw new Error(`Unexpected selector: ${selector}`);
    };
    globalThis.document = { getElementById: () => null };

    const selected = [];
    initializeQuickmodeSearch({
        dataObject: {
            attributes: { id: 'root' },
            children: [{
                attributes: { id: 'field-1', mdata: '{}' },
                properties: { label: 'Name', bfName: 'customer_name' },
                children: [],
            }],
        },
        selectTreeBranch: (id) => selected.push(id),
    }, { get: () => null });

    searchHandler.call({ value: 'CUSTOMER_NAME' });

    assert.equal(results.length, 1);
    assert.equal(results[0].label, 'Name');
    results[0].activate();
    assert.deepEqual(selected, ['field-1']);
});

test('clears results for an empty search term', () => {
    let searchHandler;
    const results = [{ label: 'stale' }];
    const resultList = {
        empty() {
            results.length = 0;
            return this;
        },
    };
    globalThis.JQuery = (selector) => selector === '#bfFormSearch'
        ? { on: (_event, handler) => { searchHandler = handler; } }
        : resultList;
    globalThis.document = { getElementById: () => null };

    initializeQuickmodeSearch({ dataObject: {} }, { get: () => null });
    searchHandler.call({ value: '  ' });

    assert.deepEqual(results, []);
});
