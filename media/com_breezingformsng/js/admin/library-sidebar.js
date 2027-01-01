// Pieces and Scripts belong to Dashboard but have no menu entries of their own.
window.addEventListener('load', () => {
    const sidebar = document.querySelector('#wrapper:not(.closed) #sidebarmenu');
    const dashboard = sidebar?.querySelector('a[href*="com_breezingformsng&view=dashboard"]');
    if (!dashboard) {
        return;
    }

    // Two simultaneous MetisMenu clicks can discard the inner expansion.
    // Set the initial path once, leaving subsequent toggles to Joomla.
    for (let group = dashboard.closest('ul'); group && sidebar.contains(group);) {
        const parent = group.parentElement.closest('li.parent');
        if (!parent || !sidebar.contains(parent)) {
            break;
        }
        parent.classList.add('mm-active');
        group.classList.add('mm-collapse', 'mm-show');
        parent.querySelector('.has-arrow')?.setAttribute('aria-expanded', 'true');
        group = parent.closest('ul');
    }
}, { once: true });
