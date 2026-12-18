/**
 * The copied form, page, section or element of the QuickMode tree. It is kept in the browser
 * storage so it can be pasted into another form; the page memory takes over
 * when the storage is unavailable or full.
 */
export function createQuickmodeClipboard({ storage, key, formId }) {
    let memory = null;

    return {
        copy(node) {
            memory = JSON.stringify({ formId, node });

            try {
                storage.setItem(key, memory);
            } catch {
                // The previous copy must not come back in place of this one.
                try {
                    storage.removeItem(key);
                } catch {
                    // No storage at all: the page memory is enough.
                }
            }
        },

        /** A new object at each call, or null when there is nothing to paste. */
        read() {
            let raw = null;

            try {
                raw = storage.getItem(key);
            } catch {
                // No storage at all.
            }

            try {
                const copy = JSON.parse(raw ?? memory);
                const type = copy?.node?.properties?.type;

                if (!copy?.node?.attributes?.id || !['root', 'page', 'section', 'element'].includes(type)) {
                    return null;
                }

                return { node: copy.node, sameForm: copy.formId === formId };
            } catch {
                return null;
            }
        }
    };
}
