(function () {
    'use strict';

    var page = document.querySelector('.hfc-settings');
    var labels = window.HFC_SETTINGS_ADMIN;
    if (!page || !labels) return;

    var finder = page.querySelector('[data-hfc-finder]');
    var input = finder.querySelector('input[type="search"]');
    var status = finder.querySelector('[data-hfc-result-count]');
    var panel = page.querySelector('.hfc-settings-panel');
    var empty = page.querySelector('[data-hfc-empty]');
    var save = page.querySelector('.hfc-save');
    var sections = Array.from(page.querySelectorAll('section[id^="hfc-group-"]'));
    var links = Array.from(page.querySelectorAll('.hfc-nav a'));
    var contents = sections.map(function (section) {
        return Array.from(section.querySelectorAll('h2, p, label, small, button')).map(function (line) {
            return line.textContent;
        }).join(' ').toLocaleLowerCase();
    });

    function markCurrent() {
        var target = links.find(function (link) {
            return !link.hidden && link.hash === window.location.hash;
        });
        links.forEach(function (link) {
            if (link === target) link.setAttribute('aria-current', 'location');
            else link.removeAttribute('aria-current');
        });
    }

    function filter() {
        var query = input.value.trim().toLocaleLowerCase();
        var words = query ? query.split(/\s+/) : [];
        var matches = 0;
        var editable = false;

        panel.classList.toggle('hfc-settings-panel--filtered', words.length > 0);
        sections.forEach(function (section, index) {
            var match = words.every(function (word) {
                return contents[index].indexOf(word) !== -1;
            });
            section.hidden = !match;
            links[index].hidden = !match;
            if (match) {
                matches += 1;
                editable = editable || !!section.closest('form');
            }
        });
        save.hidden = !editable;
        empty.hidden = matches !== 0;
        status.textContent = query ? labels.matches.replace('%d', String(matches)) : '';
        markCurrent();
    }

    function clear() {
        input.value = '';
        filter();
        input.focus();
    }

    function showAnchor() {
        var section = sections.find(function (item) {
            return '#' + item.id === window.location.hash;
        });
        if (section && section.hidden) {
            input.value = '';
            filter();
            section.scrollIntoView();
        }
        markCurrent();
    }

    finder.hidden = false;
    filter();
    input.addEventListener('input', filter);
    input.addEventListener('search', filter);
    input.addEventListener('keydown', function (event) {
        if (event.key === 'Escape' && input.value) {
            event.preventDefault();
            clear();
        }
    });
    empty.querySelector('[data-hfc-clear]').addEventListener('click', clear);
    save.closest('form').addEventListener('invalid', function (event) {
        if (event.target.closest('section[hidden]')) {
            input.value = '';
            filter();
        }
    }, true);
    window.addEventListener('hashchange', showAnchor);
})();
