/** Read an editor without invoking JCE's destructive save()/dirty-state reset. */
const jceStates = new WeakMap();

export function readEditorValue(editor, field) {
    if (!editor) {
        return field.value;
    }
    if (editor.getType?.() !== 'jce') {
        return editor.getValue();
    }

    const instance = editor.getRawInstance();
    const textarea = instance.getElement();
    if (instance.initialized === false || textarea.classList.contains('wf-no-editor')) {
        return textarea.value;
    }
    const container = textarea.parentNode;
    const activeTab = () => container.querySelector('.wf-editor-tabs > button.active')?.getAttribute('aria-controls');
    let state = jceStates.get(instance);
    if (!state) {
        state = { source: textarea.value, visual: instance.isDirty() ? null : instance.getContent() };
        jceStates.set(instance, state);
        const header = container.querySelector('.wf-editor-header');
        let leavingSource = false;
        header?.addEventListener('click', (event) => {
            const tab = event.target.closest('.wf-editor-tabs > button');
            leavingSource = Boolean(tab && !tab.classList.contains('active') && activeTab() === 'wf-editor-source');
            if (leavingSource) {
                const source = instance.plugins.source.getContent();
                if (typeof source === 'string') {
                    state.source = source;
                }
            }
        }, true);
        header?.addEventListener('click', () => {
            if (leavingSource) {
                state.visual = instance.getContent();
                leavingSource = false;
            }
        });
    }
    if (activeTab() === 'wf-editor-source') {
        const source = instance.plugins.source.getContent();
        if (typeof source !== 'string') {
            throw new Error('JCE source editor is not ready');
        }
        return source;
    }
    const visual = instance.getContent();
    return visual === state.visual ? state.source : visual;
}
