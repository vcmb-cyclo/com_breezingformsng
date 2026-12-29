(function () {
    'use strict';

    /**
     * Filters the fields of the record screen by name. The filter box has no
     * name attribute, so it is never submitted nor counted as a change.
     */
    function normalize(text) {
        return text.normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLowerCase().trim();
    }

    function initialize() {
        var input = document.getElementById('bfRecordFieldFilter');

        if (!input) {
            return;
        }

        var groups = Array.from(document.querySelectorAll('#record-section-values .control-group, #record-orphan-values .control-group'))
            .filter(function (group) {
                return !group.parentElement.closest('.control-group');
            })
            .map(function (group) {
                var label = group.querySelector('.control-label');

                return { group: group, name: normalize((label || group).textContent || '') };
            });

        input.addEventListener('input', function () {
            var term = normalize(input.value);

            groups.forEach(function (entry) {
                entry.group.hidden = term !== '' && !entry.name.includes(term);
            });
        });
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', initialize);
    } else {
        initialize();
    }
}());
