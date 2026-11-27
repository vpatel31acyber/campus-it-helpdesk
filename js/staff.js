// staff.js - change status / assign tickets from the queue without reloading.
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

    // One listener on the whole table (event delegation)
    table.addEventListener('change', function (event) {
        if (!event.target.classList.contains('statusSelect')) { return; }
        var row = event.target.closest('tr');
        msg.style.display = 'none';
        send({ action: 'status', ticket_id: row.dataset.id, status: event.target.value })
            .then(function (data) { if (data.error) { showError(data.error); } })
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
                cell.textContent = data.assignee;
            })
            .catch(function () { showError('Could not assign. Try again.'); });
    });
})();
