/**
 * @package BreezingFormsNG
 * @copyright Copyright (C) 2026 by XDA+GIL
 * @license GNU General Public License version 2 or later; see LICENSE.txt
 */

/*
 * The single theme list of the form editor. A theme belongs to one engine, so
 * choosing it sets the hidden fields the form is saved from: the engine and the
 * theme of that engine. The theme of the other engine stays as stored.
 */
(() => {
    const element = (id) => document.getElementById(id);

    const display = (id, shown) => {
        const block = element(id);

        if (block) {
            block.style.display = shown ? '' : 'none';
        }
    };

    window.bfngThemeChoice = {
        // Selects the stored theme; nothing is selected when it is not installed.
        sync(properties) {
            const choice = element('bfThemeChoice');

            if (!choice) {
                return;
            }

            choice.value = properties.themebootstrapThemeEngine === 'bootstrap'
                ? `bootstrap:${properties.themebootstrap || ''}`
                : `classic:${properties.theme || ''}`;
        },
    };

    document.addEventListener('change', (event) => {
        if (event.target.id !== 'bfThemeChoice') {
            return;
        }

        const separator = event.target.value.indexOf(':');
        const bootstrap = event.target.value.slice(0, separator) === 'bootstrap';
        const theme = element(bootstrap ? 'bfThemeBootstrap' : 'bfTheme');

        element('bfThemeBootstrapThemeBootstrap').checked = bootstrap;
        element('bfThemeBootstrapThemeBreezingForms').checked = !bootstrap;
        theme.value = event.target.value.slice(separator + 1);
        display('bfThemeBootstrapDiv', bootstrap);
        display('bfThemeBreezingFormsDiv', !bootstrap);

        // Settings only the classic engine reads.
        ['bfRollOverToggle', 'bfLabelPositionToggle', 'bfFadingEffectToggle']
            .forEach((id) => display(id, !bootstrap));
    });
})();
