// The inline Joomla dialog is mounted outside adminForm. Its controls use
// form="adminForm" so the checked rows and token travel in the same POST.
document.addEventListener('click', (event) => {
    const button = event.target.closest('[data-bf-library-batch]');
    if (!button) {
        return;
    }

    const task = button.dataset.bfLibraryBatch;
    if (task === 'cancel') {
        const dialog = button.closest('joomla-dialog');
        dialog.querySelectorAll('select').forEach((select) => { select.selectedIndex = 0; });
        dialog.close();
    } else if (task === 'pieces.batch' || task === 'scripts.batch') {
        Joomla.submitform(task, document.getElementById('adminForm'));
    }
});
