import assert from 'node:assert/strict';
import test from 'node:test';
import { readEditorValue } from '../../media/com_breezingformsng/js/admin/editor-value.js';

function jce(mode, content = '<p>Saved mail</p>') {
    const field = {
        value: '<p>Original mail</p>',
        classList: { contains: () => mode === 'disabled' },
        parentNode: {
            querySelector: (selector) => selector === '.wf-editor-tabs > button.active'
                ? { getAttribute: () => `wf-editor-${mode}` } : null,
        },
    };
    const instance = {
        getElement: () => field,
        getContent: () => content,
        isDirty: () => true,
        plugins: { source: { getContent: () => content } },
    };
    const editor = {
        getType: () => 'jce',
        getRawInstance: () => instance,
        getValue: () => { throw new Error('JCE decorator must not save or reset dirty state'); },
    };
    return { field, instance, editor };
}

for (const mode of ['editor', 'preview']) {
    test(`reads JCE ${mode} without invoking the destructive decorator`, () => {
        const { editor, field } = jce(mode);
        assert.equal(readEditorValue(editor, field), '<p>Saved mail</p>');
        assert.equal(field.value, '<p>Original mail</p>');
    });
}

test('reads edited source rather than the older visual body', () => {
    const { editor, instance, field } = jce('source', '<table><tr><td>Edited code</td></tr></table>');
    instance.getContent = () => '<p>Older visual body</p>';
    assert.equal(readEditorValue(editor, field), '<table><tr><td>Edited code</td></tr></table>');
    assert.equal(field.value, '<p>Original mail</p>');
});

test('allows an intentional empty source or visual body', () => {
    for (const mode of ['source', 'editor', 'preview']) {
        const { editor, field } = jce(mode, '');
        assert.equal(readEditorValue(editor, field), '');
    }
});

test('preserves original raw HTML when JCE normalizes an unchanged visual body', () => {
    const { editor, instance, field } = jce('editor', '<p>Normalized mail</p>');
    instance.isDirty = () => false;
    assert.equal(readEditorValue(editor, field), '<p>Original mail</p>');
    instance.getContent = () => '';
    instance.isDirty = () => true;
    assert.equal(readEditorValue(editor, field), '');
    assert.equal(field.value, '<p>Original mail</p>');
});

test('reads the textarea when the JCE editor is switched off', () => {
    const { editor, field } = jce('disabled');
    field.value = 'Edited plain content';
    assert.equal(readEditorValue(editor, field), field.value);
});

test('an unavailable source value aborts rather than overwriting the saved content', () => {
    const { editor, instance, field } = jce('source');
    instance.plugins.source.getContent = () => null;
    assert.throws(() => readEditorValue(editor, field));
    assert.equal(field.value, '<p>Original mail</p>');
});

test('uses the editor API for other editors and textarea for unmounted editors', () => {
    const field = { value: 'Unchanged textarea' };
    assert.equal(readEditorValue(null, field), field.value);
    assert.equal(readEditorValue({ getType: () => 'codemirror', getValue: () => 'Edited code' }, field), 'Edited code');
});
