/** Search form-tree content and fields in the QuickMode Options tab. */
/* global bootstrap */
export function initializeQuickmodeSearch(appScope, JoomlaEditor) {
    JQuery('#bfFormSearch').on('input', function () {
        var term = this.value.trim().toLocaleLowerCase();
        var results = JQuery('#bfFormSearchResults').empty();
        if (!term) {
            return;
        }

        function visit(node) {
            if (!node || typeof node !== 'object') {
                return;
            }
            var title = String((node.properties && (node.properties.label || node.properties.title || node.properties.name)) || (node.data && node.data.title) || '');
            var content = JSON.stringify([node.properties || {}, node.attributes && node.attributes.mdata || '']).toLocaleLowerCase();
            if (content.includes(term) && node.attributes && node.attributes.id) {
                JQuery('<button type="button" class="list-group-item list-group-item-action"></button>')
                    .text(title)
                    .on('click', function () {
                        appScope.selectTreeBranch(node.attributes.id);
                    })
                    .appendTo(results);
            }
            (node.children || []).forEach(visit);
        }

        visit(appScope.dataObject);

        var optionsWrap = document.getElementById('bfOptionsFieldsWrap');
        if (!optionsWrap) {
            return;
        }

        ['pane-scripts', 'pane-form-pieces', 'pane-submit-pieces'].forEach(function (paneId) {
            var pane = document.getElementById(paneId);
            if (!pane || !optionsWrap.contains(pane)) {
                return;
            }

            pane.querySelectorAll('.card').forEach(function (card) {
                var values = [];
                card.querySelectorAll('input, select, textarea').forEach(function (field) {
                    if (field.type === 'hidden' || field.type === 'password') {
                        return;
                    }
                    values.push(field.value || '');
                    if (field.tagName === 'SELECT') {
                        values.push(field.selectedOptions[0]?.textContent || '');
                    }
                });
                card.querySelectorAll('[data-bf-search-code]').forEach(function (code) {
                    values.push(code.dataset.bfSearchCode || '');
                    var textarea = code.querySelector('textarea');
                    if (textarea) {
                        try {
                            values.push(JoomlaEditor.get(textarea.id)?.getValue() || '');
                        } catch {
                            // The saved code and textarea remain searchable.
                        }
                    }
                });
                if (!values.join(' ').toLocaleLowerCase().includes(term)) {
                    return;
                }

                var paneTab = optionsWrap.querySelector('[data-bs-target="#' + paneId + '"]');
                var label = [document.getElementById('fragment-3-tab')?.firstChild?.textContent,
                    paneTab?.firstChild?.textContent, card.querySelector('.card-header')?.textContent]
                    .map(function (part) { return (part || '').trim(); }).filter(Boolean).join(' / ');
                JQuery('<button type="button" class="list-group-item list-group-item-action"></button>')
                    .text(label)
                    .on('click', function () {
                        appScope.selectTreeBranch('bfQuickModeRoot');
                        new bootstrap.Tab(document.getElementById('fragment-3-tab')).show();
                        new bootstrap.Tab(paneTab).show();
                        card.scrollIntoView({ block: 'center' });
                    })
                    .appendTo(results);
            });
        });
    });
}
