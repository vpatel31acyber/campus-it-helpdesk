// staff.js - change status / assign tickets from the queue without reloading, plus search + filters.
(function () {
    var table = document.getElementById('staffTable');
    if (!table) { return; }
    var csrf = table.dataset.csrf;
    var msg = document.getElementById('staffMsg');

    function showError(text) {
        msg.textContent = text;
        msg.style.display = 'block';
    }

    function send(fields) {
        var body = new URLSearchParams();
        body.append('csrf', csrf);
        Object.keys(fields).forEach(function (k) { body.append(k, fields[k]); });
        return fetch('api_status.php', { method: 'POST', body: body })
            .then(function (res) { return res.json(); });
    }

    // ---- filters: hide rows that don't match the search box and dropdowns ----
    var fSearch = document.getElementById('fSearch');
    var fAssign = document.getElementById('fAssign');
    var fStatus = document.getElementById('fStatus');
    var fPriority = document.getElementById('fPriority');
    var fCategory = document.getElementById('fCategory');

    var countEl = document.getElementById('ticketCount');
    function applyFilters() {
        var shown = 0;
        var q = fSearch.value.trim().toLowerCase();
        table.querySelectorAll('tr[data-id]').forEach(function (row) {
            var ok = (q === '' || row.dataset.text.indexOf(q) !== -1) &&
                     (fAssign.value === '' || row.dataset.assign === fAssign.value) &&
                     (fStatus.value === '' || row.dataset.status === fStatus.value) &&
                     (fPriority.value === '' || row.dataset.priority === fPriority.value) &&
                     (fCategory.value === '' || row.dataset.category === fCategory.value);
            row.style.display = ok ? '' : 'none';
            if (ok) { shown++; }
        });
        if (countEl) {
            var total = table.querySelectorAll('tr[data-id]').length;
            countEl.textContent = shown === total ? total + ' ticket' + (total === 1 ? '' : 's') : 'Showing ' + shown + ' of ' + total + ' tickets';
        }
    }
    [fSearch, fAssign, fStatus, fPriority, fCategory].forEach(function (el) {
        el.addEventListener('input', applyFilters);
    });

    // One listener on the whole table (event delegation)
    table.addEventListener('change', function (event) {
        var row = event.target.closest('tr');
        if (event.target.classList.contains('assignSelect')) {
            msg.style.display = 'none';
            send({ action: 'assign_to', ticket_id: row.dataset.id, to: event.target.value })
                .then(function (data) {
                    if (data.error) { showError(data.error); return; }
                    // keep the "assigned to me / unassigned" filter in sync
                    row.dataset.assign = data.to === 0 ? 'free' : (String(data.to) === table.dataset.me ? 'mine' : 'other');
                    applyFilters();
                })
                .catch(function () { showError('Could not assign. Try again.'); });
            return;
        }
        if (!event.target.classList.contains('statusSelect')) { return; }
        msg.style.display = 'none';
        send({ action: 'status', ticket_id: row.dataset.id, status: event.target.value })
            .then(function (data) {
                if (data.error) { showError(data.error); return; }
                row.dataset.status = data.status;   // keep the filter in sync
                applyFilters();
            })
            .catch(function () { showError('Could not update. Try again.'); });
    });

    table.addEventListener('click', function (event) {
        if (!event.target.classList.contains('assignBtn')) { return; }
        var row = event.target.closest('tr');
        var cell = event.target.closest('td');
        msg.style.display = 'none';
        send({ action: 'assign', ticket_id: row.dataset.id })
            .then(function (data) {
                if (data.error) { showError(data.error); return; }
                cell.textContent = 'Me';
                row.dataset.assign = 'mine';
                applyFilters();
            })
            .catch(function () { showError('Could not assign. Try again.'); });
    });
})();
