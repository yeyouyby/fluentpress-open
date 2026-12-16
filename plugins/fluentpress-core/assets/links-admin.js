(function () {
    'use strict';
    var form = document.getElementById('hfc-links-bulk');
    var settings = window.HFC_LINKS_ADMIN;
    if (!form || !settings) return;

    var table = document.getElementById('hfc-links-table');
    var selectAll = document.getElementById('hfc-links-all');
    var status = document.getElementById('hfc-sort-status');
    var selection = form.querySelector('[data-hfc-selection]');
    var remove = form.querySelector('button[type="submit"]');
    var tbody = table.tBodies[0];
    var dragRow = null;
    var saving = false;

    function rows() {
        return Array.from(tbody.querySelectorAll('tr[data-lid]'));
    }

    function checkboxes() {
        return Array.from(tbody.querySelectorAll('input[name="lid[]"]'));
    }

    function syncSelection() {
        var items = checkboxes();
        var checked = items.filter(function (item) { return item.checked; }).length;
        selectAll.checked = items.length > 0 && checked === items.length;
        selectAll.indeterminate = checked > 0 && checked < items.length;
        selectAll.disabled = items.length === 0;
        remove.disabled = checked === 0;
        selection.hidden = items.length === 0;
        selection.textContent = settings.selected.replace('%d', String(checked));
    }

    function syncControls() {
        var items = rows();
        items.forEach(function (row, index) {
            row.draggable = !saving && items.length > 1;
            row.querySelector('[data-hfc-sort="up"]').disabled = saving || index === 0;
            row.querySelector('[data-hfc-sort="down"]').disabled = saving || index === items.length - 1;
        });
        table.setAttribute('aria-busy', saving ? 'true' : 'false');
    }

    async function saveOrder(original, focusRow, direction) {
        saving = true;
        syncControls();
        status.classList.remove('is-error');
        status.textContent = settings.saving;
        var body = new URLSearchParams();
        body.set('action', 'hfc_links_sort');
        body.set('nonce', settings.nonce);
        body.set('order', rows().map(function (row) { return row.dataset.lid; }).join(','));
        try {
            var response = await fetch(settings.url, { method: 'POST', credentials: 'same-origin', body: body });
            var result = await response.json();
            if (!response.ok || result.code !== 0) throw new Error('sort');
            status.textContent = settings.saved;
        } catch (error) {
            original.forEach(function (row) { tbody.appendChild(row); });
            status.textContent = settings.failed;
            status.classList.add('is-error');
        } finally {
            saving = false;
            syncControls();
            if (focusRow) {
                var preferred = focusRow.querySelector('[data-hfc-sort="' + direction + '"]');
                var other = focusRow.querySelector('[data-hfc-sort]:not(:disabled)');
                if (!preferred.disabled) preferred.focus();
                else if (other) other.focus();
            }
        }
    }

    selectAll.addEventListener('change', function () {
        checkboxes().forEach(function (item) { item.checked = selectAll.checked; });
        syncSelection();
    });
    table.addEventListener('change', syncSelection);
    form.addEventListener('submit', function (event) {
        if (!checkboxes().some(function (item) { return item.checked; }) || !window.confirm(settings.confirm)) {
            event.preventDefault();
        }
    });
    table.addEventListener('click', function (event) {
        var button = event.target.closest('[data-hfc-sort]');
        if (!button || saving) return;
        var row = button.closest('tr');
        var direction = button.dataset.hfcSort;
        var adjacent = direction === 'up' ? row.previousElementSibling : row.nextElementSibling;
        if (!adjacent || !adjacent.dataset.lid) return;
        var original = rows();
        if (direction === 'up') adjacent.before(row);
        else adjacent.after(row);
        saveOrder(original, row, direction);
    });
    rows().forEach(function (row) {
        row.querySelector('.hfc-sort-controls').hidden = false;
        row.addEventListener('dragstart', function (event) {
            dragRow = saving ? null : row;
            if (dragRow) event.dataTransfer.setData('text/plain', row.dataset.lid);
        });
        row.addEventListener('dragover', function (event) {
            if (dragRow && dragRow !== row) {
                event.preventDefault();
                row.classList.add('hfc-dragover');
            }
        });
        row.addEventListener('dragleave', function () { row.classList.remove('hfc-dragover'); });
        row.addEventListener('drop', function (event) {
            if (!dragRow || dragRow === row || saving) return;
            event.preventDefault();
            row.classList.remove('hfc-dragover');
            var original = rows();
            if (original.indexOf(dragRow) < original.indexOf(row)) row.after(dragRow);
            else row.before(dragRow);
            dragRow = null;
            saveOrder(original);
        });
        row.addEventListener('dragend', function () {
            dragRow = null;
            rows().forEach(function (item) { item.classList.remove('hfc-dragover'); });
        });
    });
    syncSelection();
    syncControls();
})();
