import test from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { runInNewContext } from 'node:vm';

const source = readFileSync(new URL('../../media/com_breezingformsng/js/admin/quickmode-app.js', import.meta.url), 'utf8');
const toggle = source.match(/this\.toggleValidation = (function \(property\) \{[\s\S]*?\n {16}\});/)[1];

test('the form shows Availability while field rules retain Validation', () => {
    const label = { textContent: '' };
    const tab = {
        classList: { contains: () => false },
        parentElement: { classList: { toggle() {} } },
    };
    const context = {
        document: {
            getElementById: (id) => id === 'fragment-4-tab' ? tab : (id === 'bfValidationTabLabel' ? label : { style: { display: '' } }),
        },
        JQuery: () => ({ css() {} }),
        Joomla: { Text: { _: (key) => ({
            COM_BREEZINGFORMSNG_AVAILABILITY: 'Availability',
            COM_BREEZINGFORMSNG_ELEMENT_VALIDATION: 'Validation',
        })[key] } },
    };
    const toggleValidation = runInNewContext(`(${toggle})`, context);
    toggleValidation('bfFormValidation');
    assert.equal(label.textContent, 'Availability');
    toggleValidation('bfElementValidationPanel');
    assert.equal(label.textContent, 'Validation');
    toggleValidation('bfFormValidation');
    assert.equal(label.textContent, 'Availability');
});
