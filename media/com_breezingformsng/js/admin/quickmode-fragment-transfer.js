/**
 * A copied form, page, section or element as text, so it can travel to another site through
 * the system clipboard. The text is a small envelope (a format name and a version, as in a
 * package file) around the node of the tree.
 *
 * Nothing here touches the DOM: the controller reads and writes the clipboard.
 */

export const FRAGMENT_FORMAT = 'breezingformsng-fragment';
export const FRAGMENT_VERSION = 1;

/** Pasting a text larger than this is refused: a fragment of a form is far smaller. */
export const FRAGMENT_MAX_LENGTH = 1048576;

/** Element types the editor can create; any other one is unknown to this site. */
export const KNOWN_ELEMENT_TYPES = Object.freeze([
    'bfCalendar', 'bfCalendarResponsive', 'bfCaptcha', 'bfCheckbox', 'bfCheckboxGroup', 'bfFile',
    'bfHidden', 'bfNumberInput', 'bfPayPal', 'bfRadioGroup', 'bfReCaptcha', 'bfSelect',
    'bfSeparator', 'bfSignature', 'bfStripe', 'bfSubmitButton', 'bfSummarize', 'bfTextarea',
    'bfTextfield'
]);

const NODE_TYPES = ['root', 'page', 'section', 'element'];

/**
 * Custom code, by stage: the condition says what runs (0 nothing, 1 a library script of the
 * site, 2 the code written in the element).
 */
const CODE_STAGES = Object.freeze([
    { condition: 'validationCondition', id: 'validationId', code: 'validationCode' },
    { condition: 'initCondition', id: 'initId', code: 'initCode' },
    { condition: 'actionCondition', id: 'actionId', code: 'actionCode' }
]);

export function serializeFragment(node) {
    return JSON.stringify({ format: FRAGMENT_FORMAT, version: FRAGMENT_VERSION, node });
}

function isNode(node) {
    return Boolean(node) && typeof node === 'object'
        && node.attributes && typeof node.attributes === 'object' && !Array.isArray(node.attributes)
        && node.properties && typeof node.properties === 'object' && !Array.isArray(node.properties)
        && NODE_TYPES.includes(node.properties.type);
}

/** Cleans a node and its children in place; returns false when the node must be dropped. */
function sanitize(node, options, report, depth) {
    if (depth > 20 || !isNode(node)) {
        return false;
    }

    if (node.properties.type === 'element'
        && !KNOWN_ELEMENT_TYPES.includes(node.properties.bfType)) {
        report.unknownTypes.add(String(node.properties.bfType ?? ''));

        return false;
    }

    CODE_STAGES.forEach((stage) => {
        const props = node.properties;
        const condition = Number(props[stage.condition] ?? 0);

        if (condition === 1) {
            // A library script has an identifier of the other site.
            props[stage.condition] = 0;
            props[stage.id] = 0;
            report.libraryLinks += 1;
        } else if (condition === 2 && !options.canEditCode) {
            props[stage.condition] = 0;
            props[stage.code] = '';
            report.removedCode += 1;
        }
    });

    if (!options.canEditCode && typeof node.properties.submittedScriptCode === 'string'
        && node.properties.submittedScriptCode !== '') {
        node.properties.submittedScriptCondidtion = -1;
        node.properties.submittedScriptCode = '';
        report.removedCode += 1;
    }

    if (Array.isArray(node.children)) {
        node.children = node.children.filter((child) => sanitize(child, options, report, depth + 1));
    } else {
        node.children = [];
    }

    return true;
}

/**
 * Reads the text pasted by the user.
 *
 * @returns {{error: string}|{node: object, report: {unknownTypes: string[], libraryLinks: number, removedCode: number}}}
 *          error is one of: empty, too-large, not-fragment, version, empty-fragment.
 */
export function parseFragment(text, { canEditCode = false } = {}) {
    const raw = String(text ?? '').trim();

    if (raw === '') {
        return { error: 'empty' };
    }

    if (raw.length > FRAGMENT_MAX_LENGTH) {
        return { error: 'too-large' };
    }

    let payload;

    try {
        payload = JSON.parse(raw);
    } catch {
        return { error: 'not-fragment' };
    }

    if (!payload || payload.format !== FRAGMENT_FORMAT) {
        return { error: 'not-fragment' };
    }

    if (payload.version !== FRAGMENT_VERSION) {
        return { error: 'version' };
    }

    const report = { unknownTypes: new Set(), libraryLinks: 0, removedCode: 0 };

    if (!sanitize(payload.node, { canEditCode }, report, 0)) {
        return report.unknownTypes.size > 0
            ? { error: 'empty-fragment', report: finish(report) }
            : { error: 'not-fragment' };
    }

    return { node: payload.node, report: finish(report) };
}

function finish(report) {
    return {
        unknownTypes: [...report.unknownTypes],
        libraryLinks: report.libraryLinks,
        removedCode: report.removedCode
    };
}
