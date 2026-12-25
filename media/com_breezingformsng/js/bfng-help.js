/*
 * Help of a field reachable by keyboard and touch (site forms and form editor).
 *
 * Hovering the label still shows the bubble. A button added inside it opens the same bubble on focus,
 * Enter, Space or a tap; Escape, a second activation or a tap elsewhere closes it. It takes no room:
 * it holds the icon or picture the theme already shows, or else stays unseen and the text is tapped.
 */
(() => {
    'use strict';

    // Site: the hint of a field. Editor: a label with a help text, and the elements marked as such.
    const SOURCES = '.bfQuickMode :is(label, legend) .hasTooltip, .bfQuickMode :is(label, legend).hasTooltip,'
        + ' #bfQuickModeWrapper label[title], [data-bfng-help]';

    // The text of a help, for screen readers: read from the string, which is never handed to the HTML parser.
    const ENTITIES = { amp: '&', lt: '<', gt: '>', quot: '"', apos: '\'', nbsp: ' ' };
    const decode = (match, name) => {
        if (name[0] !== '#') {
            return ENTITIES[name.toLowerCase()] ?? match;
        }
        const code = name[1].toLowerCase() === 'x' ? parseInt(name.slice(2), 16) : parseInt(name.slice(1), 10);
        return code <= 0x10ffff ? String.fromCodePoint(code) : match;
    };
    const plainText = (html) => String(html)
        .split(/<br\b[^<>]*>/i).join(' ')
        .split(/<\/?[a-z!][^<>]*>/i).join('')
        .replace(/&(#x[0-9a-f]+|#\d+|[a-z]+);/gi, decode)
        .replace(/\s+/g, ' ').trim();

    let count = 0;
    // One bubble at a time: opening a help closes the one shown before.
    let shown = null;

    const attach = (source) => {
        if (source.querySelector(':scope > .bfng-help')) {
            return;
        }
        const title = source.getAttribute('data-bs-original-title') || source.getAttribute('title') || '';
        const help = plainText(title);
        const name = source.textContent.replace(/\s+/g, ' ').trim();
        // A title that only repeats the visible text helps nobody; a hint of the site is shown as configured.
        if (help === '' || (!source.classList.contains('hasTooltip') && help.toLowerCase() === name.toLowerCase())) {
            return;
        }
        const id = `bfng-help-${++count}`;

        const host = source.closest('label, legend');
        const button = document.createElement('button');
        button.type = 'button';
        button.className = 'bfng-help';
        button.setAttribute('aria-expanded', 'false');
        // The text keeps naming the field: the button must not become part of that name.
        const text = document.createElement('bfng-name');
        text.id = `${id}-name`;
        if (name === '' && host && host !== source) {
            // Classic engine: the trigger is only a picture, followed by the text of the label.
            button.append(...source.childNodes);
            source.append(button);
            text.append(...[...host.childNodes].filter((node) => node !== source));
            host.append(text);
        } else {
            text.append(...source.childNodes);
            const icon = text.querySelector('i[class*="question"]');
            if (icon) {
                icon.setAttribute('aria-hidden', 'true');
                button.append(icon);
            } else {
                button.classList.add('bfng-help--unseen');
            }
            source.append(button, text);
        }
        const template = window.Joomla?.Text?._('COM_BREEZINGFORMSNG_FIELD_HELP', '%s') || '%s';
        button.setAttribute('aria-label', template.replace('%s', text.textContent.replace(/\s+/g, ' ').trim()));

        const description = document.createElement('span');
        description.id = id;
        description.hidden = true;
        description.textContent = help;
        (host || source).parentElement.append(description);
        button.setAttribute('aria-describedby', id);

        // A label without "for" takes the button itself as its control.
        const field = host?.tagName === 'LEGEND' ? host.parentElement : host?.control;
        if (field && field !== button) {
            const described = (field.getAttribute('aria-describedby') || '').split(' ').filter(Boolean);
            field.setAttribute('aria-describedby', [...described, id].join(' '));
            if (!field.hasAttribute('aria-label') && !field.hasAttribute('aria-labelledby')) {
                field.setAttribute('aria-labelledby', text.id);
            }
        }

        window.bootstrap.Tooltip.getInstance(source)?.dispose();
        source.setAttribute('title', title);
        const tooltip = new window.bootstrap.Tooltip(source, { animation: false, container: 'body', html: true, trigger: 'manual' });
        let open = false;
        let pinned = false;
        const show = () => {
            if (!open && source.getClientRects().length > 0) {
                shown?.hide();
                shown = { hide, isPinned: () => pinned };
                open = true;
                button.setAttribute('aria-expanded', 'true');
                tooltip.show();
            }
        };
        const hide = () => {
            pinned = false;
            if (open) {
                open = false;
                button.setAttribute('aria-expanded', 'false');
                tooltip.hide();
            }
        };

        // A help opened by a click or a tap stays while the pointer rests on another label. The pointer has
        // to move: a label the page scrolls under it, as the keyboard goes down a form, takes nothing.
        let entered = false;
        source.addEventListener('mouseenter', () => {
            entered = true;
        });
        source.addEventListener('mousemove', () => {
            if (entered && !shown?.isPinned()) {
                show();
            }
            entered = false;
        });
        source.addEventListener('mouseleave', () => {
            if (!pinned && document.activeElement !== button) {
                hide();
            }
        });
        // While the label itself is pressed, the focus leaving the button does not close the help: the click decides.
        let pressed = false;
        source.addEventListener('pointerdown', (event) => {
            pressed = !button.contains(event.target);
        });
        ['click', 'pointercancel'].forEach((type) => source.addEventListener(type, () => {
            pressed = false;
        }));
        button.addEventListener('focus', show);
        button.addEventListener('blur', () => {
            if (!pressed) {
                hide();
            }
        });
        const toggle = () => {
            if (pinned) {
                hide();
            } else {
                show();
                pinned = true;
            }
        };
        button.addEventListener('click', (event) => {
            event.preventDefault();
            event.stopPropagation();
            toggle();
        });
        if (button.classList.contains('bfng-help--unseen')) {
            // A finger or a pen opens the help from the text. The label keeps its own effect.
            let touched = false;
            source.addEventListener('pointerdown', (event) => {
                touched = event.pointerType !== 'mouse';
            });
            source.addEventListener('click', (event) => {
                // A label without "for" passes the click on to the button, which answers it.
                if (touched && host?.control !== button && !event.target.closest('a, button, input, select, textarea')) {
                    toggle();
                }
            });
        }
        document.addEventListener('keydown', (event) => {
            if (event.key === 'Escape' && open) {
                event.preventDefault();
                hide();
            }
        });
        document.addEventListener('pointerdown', (event) => {
            if (open && !source.contains(event.target)) {
                hide();
            }
        });
    };

    const start = () => {
        for (const tip of document.querySelectorAll('#pane-permissions [data-bf-policy] tr [role="tooltip"]')) {
            const label = tip.closest('tr').cells[0].querySelector('label');
            if (label) label.title = tip.textContent.trim();
        }
        if (window.bootstrap?.Tooltip) {
            document.querySelectorAll(SOURCES).forEach(attach);
        }
    };

    if (document.readyState === 'complete') {
        start();
    } else {
        window.addEventListener('load', start, { once: true });
    }
})();
