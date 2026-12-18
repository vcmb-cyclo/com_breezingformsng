/**
 * Data model for the QuickMode tree.
 *
 * This module deliberately knows nothing about the DOM, jQuery or jTree. The
 * JSON tree remains the single source of truth while the view is migrated.
 */

const NODE_CLASSES = Object.freeze({
    root: 'bfQuickModeRootClass',
    page: 'bfQuickModePageClass',
    section: 'bfQuickModeSectionClass',
    element: 'bfQuickModeElementClass'
});

/** Textfield presets: widget property value => #bfElementType option. */
const WIDGET_OPTIONS = Object.freeze({
    email: 'bfElementTypeEmail',
    url: 'bfElementTypeUrl',
    robot: 'bfElementTypeRobot',
    phone: 'bfElementTypePhone',
    datetime: 'bfElementTypeDateTime',
    country: 'bfElementTypeCountry',
    address: 'bfElementTypeAddress'
});

/** Defaults of the widget* properties; a missing key means its default. */
const WIDGET_DEFAULTS = Object.freeze({
    widgetDefaultCountry: 'fr',
    widgetCountries: '',
    widgetShowFlags: true,
    widgetShowDialCode: true,
    widgetValidate: true,
    widgetMode: 'datetime',
    widgetMin: '',
    widgetMax: '',
    widgetStep: 15,
    widgetProvider: '',
    widgetMinChars: 3,
    widgetFill: ''
});

export class QuickmodeTreeModel {
    constructor(root) {
        this.root = root;
        this.nextIdentifier = 0;
        this.nodes = new Map();
        this.parents = new Map();
        this.rebuildIndex();
    }

    rebuildIndex() {
        this.nodes.clear();
        this.parents.clear();

        if (this.root) {
            this.indexNode(this.root, null);
        }

        return this;
    }

    indexNode(node, parent) {
        const id = node && node.attributes && node.attributes.id;

        if (!id) {
            throw new Error('QuickMode tree nodes require an identifier.');
        }

        if (this.nodes.has(id)) {
            throw new Error('QuickMode tree node identifiers must be unique.');
        }

        this.nodes.set(id, node);
        this.parents.set(id, parent);

        if (Array.isArray(node.children)) {
            node.children.forEach((child) => this.indexNode(child, node));
        }
    }

    find(id, start = this.root) {
        if (!id || !start) {
            return null;
        }

        if (start === this.root) {
            return this.nodes.get(id) || null;
        }

        if (start.attributes && start.attributes.id === id) {
            return start;
        }

        if (Array.isArray(start.children)) {
            for (const child of start.children) {
                const result = this.find(id, child);

                if (result) {
                    return result;
                }
            }
        }

        return null;
    }

    getParent(id) {
        return this.parents.get(id) || null;
    }

    getNodeClass(node) {
        return node && node.attributes ? (node.attributes.class || '') : '';
    }

    getNodeType(node) {
        if (!node) {
            return '';
        }

        if (node.properties && node.properties.type) {
            return node.properties.type;
        }

        return Object.keys(NODE_CLASSES).find((type) => NODE_CLASSES[type] === this.getNodeClass(node)) || '';
    }

    getChildren(node) {
        return node && Array.isArray(node.children) ? node.children : [];
    }

    getElements(start = this.root, result = []) {
        if (!start) {
            return result;
        }

        if (this.getNodeType(start) === 'element') {
            result.push(start);
        }

        this.getChildren(start).forEach((child) => this.getElements(child, result));

        return result;
    }

    /**
     * The element bearing a name already taken, or null. Case is ignored, as by the database.
     * With a name, the element other than exceptId bearing it; without, the first one repeated.
     */
    findDuplicateName(name = null, exceptId = null) {
        const key = (value) => String(value ?? '').trim().toLowerCase();
        const seen = new Set();

        return this.getElements().find((element) => {
            const current = key(element.properties.bfName);

            if (name !== null) {
                return element.attributes.id !== exceptId && current === key(name);
            }

            const repeated = current !== '' && seen.has(current);
            seen.add(current);

            return repeated;
        }) || null;
    }

    replace(id, replacement) {
        const current = this.find(id);
        const parent = this.getParent(id);

        if (!current || !parent || !replacement || !replacement.attributes || !replacement.attributes.id) {
            return false;
        }

        if (replacement.attributes.id !== id && this.nodes.has(replacement.attributes.id)) {
            throw new Error('QuickMode tree node identifiers must be unique.');
        }

        const index = parent.children.indexOf(current);
        parent.children[index] = replacement;
        this.rebuildIndex();

        return true;
    }

    canContain(target, source) {
        const targetType = this.getNodeType(target);
        const sourceType = this.getNodeType(source);

        if (targetType === 'root') {
            return sourceType === 'page';
        }

        if (targetType === 'page' || targetType === 'section') {
            return sourceType === 'section' || sourceType === 'element';
        }

        return false;
    }

    /**
     * Value of the #bfElementType option describing an element node, or null
     * for any other node.
     */
    getElementTypeOption(node) {
        const bfType = node && node.properties && node.properties.bfType;

        if (this.getNodeType(node) !== 'element' || !bfType) {
            return null;
        }

        if (bfType === 'bfTextfield') {
            return this.getWidgetOption(node.properties.widget)
                || (node.properties.password ? 'bfElementTypePassword' : 'bfElementTypeText');
        }

        if (bfType === 'bfCheckbox' && node.properties.widget === 'consent') {
            return 'bfElementTypeConsent';
        }

        if (bfType === 'bfNumberInput' && node.properties.range) {
            return 'bfElementTypeSlider';
        }

        return 'bfElementType' + bfType.slice(2);
    }

    /** Whether a #bfElementType option is one of the methods of the anti-robot element. */
    isRobotOption(option) {
        return ['bfElementTypeRobot', 'bfElementTypeCaptcha', 'bfElementTypeReCaptcha'].includes(option);
    }

    /**
     * Keeps what the form builder wrote when the anti-robot method changes: names and texts.
     * The settings of the former method stay on its element type only.
     */
    carryRobotSettings(from, to) {
        const kept = /^(label|bfName|hint|hideLabel|labelPosition|off|orderNumber|tabIndex)(_translation.*)?$/;

        for (const [key, value] of Object.entries(from || {})) {
            if (kept.test(key)) {
                to[key] = value;
            }
        }

        return to;
    }

    /**
     * Id of the properties panel of a #bfElementType option: the presets share the panel of
     * their field.
     */
    getPropertiesPanel(option) {
        // The puzzle has no setting of its own besides the label and the method.
        if (option === 'bfElementTypeRobot') {
            return option;
        }

        if (this.getWidgetFromOption(option) || option === 'bfElementTypePassword') {
            return 'bfElementTypeText';
        }

        return { bfElementTypeSlider: 'bfElementTypeNumberInput', bfElementTypeConsent: 'bfElementTypeCheckbox' }[option]
            || option;
    }

    /**
     * #bfElementType option of a Textfield widget preset, or '' for plain text
     * and for any unknown widget.
     */
    getWidgetOption(widget) {
        return Object.hasOwn(WIDGET_OPTIONS, widget) ? WIDGET_OPTIONS[widget] : '';
    }

    /**
     * Widget of a #bfElementType option: 'phone', 'datetime', 'country',
     * 'address', or '' for any other option (plain text included).
     */
    getWidgetFromOption(option) {
        return Object.keys(WIDGET_OPTIONS).find((widget) => WIDGET_OPTIONS[widget] === option) || '';
    }

    /**
     * Turns a Textfield into the given widget preset ('' = plain text) while
     * keeping every other property. Missing widget* keys get their default;
     * existing ones are kept so switching presets does not lose settings.
     */
    applyWidgetPreset(properties, widget) {
        properties.widget = Object.hasOwn(WIDGET_OPTIONS, widget) ? widget : '';

        if (properties.widget) {
            for (const [key, value] of Object.entries(WIDGET_DEFAULTS)) {
                if (!Object.hasOwn(properties, key)) {
                    properties[key] = value;
                }
            }
        }

        return properties;
    }

    /**
     * Why target cannot contain source, or null when it can: "page" (a page
     * only goes in the form), "form" (the form only holds pages), "element"
     * (an element holds nothing).
     */
    getInsertionRefusal(target, source) {
        if (this.canContain(target, source)) {
            return null;
        }

        if (this.getNodeType(source) === 'page') {
            return 'page';
        }

        return this.getNodeType(target) === 'root' ? 'form' : 'element';
    }

    /**
     * What a paste into the target adds: the copied node itself, or, for a copied
     * form, its pages (a form is pasted into the form level only). Empty when the
     * target cannot take it.
     */
    getPasteParts(target, copied) {
        if (this.getNodeType(copied) === 'root') {
            return this.getNodeType(target) === 'root'
                ? this.getChildren(copied).filter((child) => this.getNodeType(child) === 'page')
                : [];
        }

        return this.canContain(target, copied) ? [copied] : [];
    }

    isDescendant(ancestor, candidate) {
        let current = this.getParent(candidate && candidate.attributes && candidate.attributes.id);

        while (current) {
            if (current === ancestor) {
                return true;
            }

            current = this.getParent(current.attributes.id);
        }

        return false;
    }

    remove(id) {
        const node = this.find(id);
        const parent = this.getParent(id);

        if (!node) {
            return null;
        }

        if (!parent) {
            throw new Error('The QuickMode tree root cannot be removed.');
        }

        const index = parent.children.indexOf(node);
        parent.children.splice(index, 1);
        this.rebuildIndex();

        return { node, parent, index };
    }

    insert(targetId, node, index = null) {
        const target = this.find(targetId);

        if (!target || !node || !node.attributes || !node.attributes.id) {
            return false;
        }

        if (!this.canContain(target, node)) {
            throw new Error('This QuickMode tree node cannot contain the new node.');
        }

        if (this.nodes.has(node.attributes.id)) {
            throw new Error('QuickMode tree node identifiers must be unique.');
        }

        const children = this.ensureChildren(target);
        const insertionIndex = index === null ? children.length : this.normalizeIndex(index, children.length);
        children.splice(insertionIndex, 0, node);
        this.rebuildIndex();

        return { node, parent: target, index: insertionIndex };
    }

    move(sourceId, targetId, position = 'inside', index = null) {
        const source = this.find(sourceId);
        const target = this.find(targetId);

        if (!source || !target || source === this.root || source === target) {
            throw new Error('Invalid QuickMode tree move.');
        }

        if (this.isDescendant(source, target)) {
            throw new Error('A QuickMode tree node cannot be moved into its descendant.');
        }

        let destination;
        let children;
        let insertionIndex;

        if (position === 'inside') {
            if (!this.canContain(target, source)) {
                throw new Error('This QuickMode tree node cannot contain the moved node.');
            }

            destination = target;
            children = this.ensureChildren(target);
            insertionIndex = index === null ? children.length : this.normalizeIndex(index, children.length);
        } else if (position === 'before' || position === 'after') {
            destination = this.getParent(targetId);

            if (!destination || !this.canContain(destination, source)) {
                throw new Error('The moved node has no valid sibling destination.');
            }

            children = destination.children;
            insertionIndex = children.indexOf(target) + (position === 'after' ? 1 : 0);
        } else {
            throw new Error('Unknown QuickMode tree move position.');
        }

        const sourceParent = this.getParent(sourceId);
        const sourceIndex = sourceParent.children.indexOf(source);

        if (position !== 'inside' && sourceParent === destination && sourceIndex < insertionIndex) {
            insertionIndex--;
        }

        sourceParent.children.splice(sourceIndex, 1);
        children.splice(insertionIndex, 0, source);
        this.rebuildIndex();

        return { node: source, parent: destination, index: insertionIndex };
    }

    /**
     * Destination of a keyboard move of one step ("up" or "down") of a node,
     * as { parentId, index } for move(id, parentId, 'inside', index), or null
     * when the node cannot move. Within its parent the node swaps with its
     * neighbour; at the edge it crosses into the neighbouring container of the
     * same kind (previous or next page or section) when that one may contain
     * it. index counts in the parent's children once the node is removed.
     */
    getKeyboardMove(id, direction) {
        const node = this.find(id);
        const parent = this.getParent(id);

        if (!node || !parent || node === this.root || (direction !== 'up' && direction !== 'down')) {
            return null;
        }

        const siblings = this.getChildren(parent);
        const position = siblings.indexOf(node);
        const step = direction === 'up' ? -1 : 1;
        const swapWith = position + step;

        if (swapWith >= 0 && swapWith < siblings.length) {
            return { parentId: parent.attributes.id, index: swapWith };
        }

        const grandParent = this.getParent(parent.attributes.id);

        if (!grandParent) {
            return null;
        }

        const containers = this.getChildren(grandParent);
        const neighbour = containers[containers.indexOf(parent) + step];

        if (!neighbour || !this.canContain(neighbour, node)) {
            return null;
        }

        return {
            parentId: neighbour.attributes.id,
            index: direction === 'up' ? this.getChildren(neighbour).length : 0
        };
    }

    cloneInto(sourceId, targetId, index = null) {
        const source = this.find(sourceId);
        const target = this.find(targetId);

        if (!source || !target || !['section', 'element'].includes(this.getNodeType(source))) {
            throw new Error('Only sections and elements can be copied.');
        }

        if (!['page', 'section'].includes(this.getNodeType(target))) {
            throw new Error('A copy can only be pasted into a page or section.');
        }

        const clone = JSON.parse(JSON.stringify(source));
        this.recreateIds(clone);

        return this.insert(targetId, clone, index);
    }

    /**
     * Gives a copied node and its children identifiers of their own. With
     * keepNames (a paste into another form), a name stays when it is free there.
     * An element's identifier is its name, as when the editor saves it.
     */
    recreateIds(node, keepNames = false, reserved = this.getReservedNames()) {
        if (!node) {
            return node;
        }

        const type = this.getNodeType(node);

        if (!node.properties) {
            node.properties = {};
        }

        let id;

        if (type === 'element') {
            const name = node.properties.bfName;

            if (keepNames && name && !this.nodes.has(name) && !reserved.elements.has(name.toLowerCase())) {
                id = name;
            } else {
                do {
                    id = this.createUniqueIdentifier('bfQuickMode');
                } while (reserved.elements.has(id.toLowerCase()));
            }

            reserved.elements.add(id.toLowerCase());
            node.properties.bfName = id;
            node.properties.dbId = 0;
            node.properties.name = id;
        } else {
            id = this.createUniqueIdentifier(type === 'section' ? 'bfQuickModeSection' : 'bfQuickMode');

            const name = node.properties.name;
            node.properties.name = keepNames && name && !reserved.sections.has(name) ? name : id;
            reserved.sections.add(node.properties.name);
        }

        node.attributes.id = id;

        this.getChildren(node).forEach((child) => this.recreateIds(child, keepNames, reserved));

        return node;
    }

    /** Element names are lowercased: the database does not tell their case apart. */
    getReservedNames() {
        const reserved = { elements: new Set(), sections: new Set() };

        this.nodes.forEach((node) => {
            const type = this.getNodeType(node);

            if (type === 'element') {
                reserved.elements.add(String(node.properties?.bfName ?? '').toLowerCase());
            } else if (type === 'section') {
                reserved.sections.add(node.properties?.name);
            }
        });

        return reserved;
    }

    renumberPages(pageLabel = 'Page') {
        const root = this.root;

        if (!root || this.getNodeType(root) !== 'root') {
            return 0;
        }

        const pages = this.getChildren(root);
        const pageNames = new Set(pages
            .filter((page) => this.getNodeType(page) === 'page')
            .map((page) => String(page.properties?.name || '').trim().toLowerCase())
            .filter(Boolean));
        let pageNumber = 0;

        pages.forEach((page) => {
            if (this.getNodeType(page) !== 'page') {
                return;
            }

            pageNumber++;
            page.attributes.id = `bfQuickModePage${pageNumber}`;
            page.data = page.data || {};
            page.properties = page.properties || {};
            page.properties.pageNumber = pageNumber;
            page.properties.title = String(page.properties.title || '').trim() || `${pageLabel.trim()} ${pageNumber}`;
            page.properties.name = String(page.properties.name || '').trim();
            if (!page.properties.name) {
                let nameNumber = pageNumber;
                while (pageNames.has(`page${nameNumber}`)) {
                    nameNumber++;
                }
                page.properties.name = `Page${nameNumber}`;
                pageNames.add(page.properties.name.toLowerCase());
            }
            page.data.title = page.properties.title;
        });

        this.updateThankYouPage(pageNumber);
        this.rebuildIndex();

        return pageNumber;
    }

    updateThankYouPage(pageCount) {
        const root = this.root;

        if (!root || !root.properties) {
            return;
        }

        if (root.properties.lastPageThankYou && pageCount > 1) {
            const chosen = this.getChildren(root).find((page) => this.getNodeType(page) === 'page'
                && page.properties?.thankYouPage === true);
            const thankYouPage = chosen ? chosen.properties.pageNumber : pageCount;
            root.properties.submittedScriptCondidtion = 2;
            root.properties.submittedScriptCode = 'function ff_' + root.properties.name
                + '_submitted(status, message){if(status==0){ff_switchpage(' + thankYouPage
                + ');}else{alert(message);}}';
        } else {
            root.properties.submittedScriptCondidtion = -1;
        }
    }

    ensureChildren(node) {
        if (!Array.isArray(node.children)) {
            node.children = [];
        }

        return node.children;
    }

    normalizeIndex(index, length) {
        const numericIndex = Number(index);

        return Number.isFinite(numericIndex)
            ? Math.max(0, Math.min(numericIndex, length))
            : length;
    }

    createUniqueIdentifier(prefix) {
        let candidate;

        do {
            this.nextIdentifier++;
            candidate = `${prefix}${this.nextIdentifier}`;
        } while (this.nodes.has(candidate));

        return candidate;
    }
}

/**
 * Keyboard command of a keydown on a tree node: "move-up" and "move-down"
 * (Alt+ArrowUp / Alt+ArrowDown), "context-menu" (Shift+F10 or the ContextMenu
 * key), or null for any other key.
 */
export function getTreeKeyCommand(event) {
    if (!event || event.ctrlKey || event.metaKey) {
        return null;
    }

    const key = event.key;

    if (event.altKey && !event.shiftKey) {
        if (key === 'ArrowUp') {
            return 'move-up';
        }

        if (key === 'ArrowDown') {
            return 'move-down';
        }

        return null;
    }

    if (!event.altKey && ((event.shiftKey && key === 'F10') || (!event.shiftKey && key === 'ContextMenu'))) {
        return 'context-menu';
    }

    return null;
}

export default QuickmodeTreeModel;
