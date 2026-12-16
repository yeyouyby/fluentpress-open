(function () {
    'use strict';

    document.querySelectorAll('[data-hfc-directory]').forEach(function (directory) {
        var filter = directory.querySelector('[data-hfc-directory-filter]');
        var input = directory.querySelector('[data-hfc-directory-query]');
        var empty = directory.querySelector('[data-hfc-directory-empty]');
        if (!filter || !input || !empty) return;

        var groups = Array.from(directory.querySelectorAll('[data-hfc-directory-group]'), function (section) {
            return {
                section: section,
                items: Array.from(section.querySelectorAll('[data-hfc-directory-item]'), function (item) {
                    return { item: item, label: item.textContent.trim().normalize('NFKC').toLowerCase() };
                })
            };
        });

        input.addEventListener('input', function () {
            var query = input.value.trim().normalize('NFKC').toLowerCase();
            var visible = 0;
            groups.forEach(function (group) {
                var matches = 0;
                group.items.forEach(function (entry) {
                    var found = entry.label.indexOf(query) !== -1;
                    entry.item.hidden = !found;
                    if (found) matches++;
                });
                group.section.hidden = matches === 0;
                visible += matches;
            });
            empty.hidden = visible !== 0;
        });
        filter.hidden = false;
    });
}());
