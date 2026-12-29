/** Add native title hints without changing toolbar actions or existing hints. */
(() => {
    const toolbar = document.getElementById('toolbar');

    if (!toolbar) {
        return;
    }

    const options = Joomla.getOptions('com_breezingformsng.toolbar-tooltips');
    const hints = Object.entries(options.buttons).sort(([a], [b]) => b.length - a.length);

    for (const control of toolbar.querySelectorAll('button, a')) {
        if (control.title || control.getAttribute('data-bs-title')) {
            continue;
        }

        const command = control.closest('joomla-toolbar-button');
        const task = command ? command.getAttribute('task') : '';
        const item = control.closest('[id^="toolbar-"]');
        const ids = [control.id, item ? item.id : ''];
        const match = hints.find(([name]) => ids.some(id => id.endsWith(`-${name}`)));
        const hint = options.tasks[task] || (match ? match[1] : '');

        if (hint) {
            control.title = hint;
        }
    }
})();
