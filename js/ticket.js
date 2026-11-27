// ticket.js - live replies and status on the ticket page.
// Every 5 seconds we ask api_ticket.php for the latest data and redraw the replies.
(function () {
    var box = document.getElementById('ticketBox');
    var ticketId = box.dataset.id;
    var csrf = box.dataset.csrf;
    var repliesDiv = document.getElementById('replies');
    var badge = document.getElementById('statusBadge');
    var lastCount = repliesDiv.querySelectorAll('.reply').length;

    // textContent (not innerHTML) so a reply containing <script> is shown as plain text
    function drawReplies(replies) {
        repliesDiv.textContent = '';
        if (replies.length === 0) {
            var none = document.createElement('p');
            none.className = 'meta';
            none.textContent = 'No replies yet.';
            repliesDiv.appendChild(none);
            return;
        }
        replies.forEach(function (r) {
            var div = document.createElement('div');
            div.className = 'reply' + (r.role === 'staff' ? ' staff-reply' : '');
            var who = document.createElement('div');
            who.className = 'who-line';
            who.textContent = r.name + (r.role === 'staff' ? ' (IT staff)' : '') + ' · ' + r.created_at;
            var p = document.createElement('p');
            p.textContent = r.message;
            div.appendChild(who);
            div.appendChild(p);
            repliesDiv.appendChild(div);
        });
    }

    function refresh() {
        fetch('api_ticket.php?id=' + encodeURIComponent(ticketId))
            .then(function (res) { return res.json(); })
            .then(function (data) {
                if (data.error) { return; }
                badge.textContent = data.status.replace('_', ' ');
                badge.className = 'badge status-' + data.status;
                document.getElementById('assignee').textContent = data.assignee;
                if (data.replies.length !== lastCount) {
                    lastCount = data.replies.length;
                    drawReplies(data.replies);
                }
            })
            .catch(function () { /* network hiccup, try again next time */ });
    }
    setInterval(refresh, 5000);

    // Send a reply without reloading the page
    document.getElementById('replyForm').addEventListener('submit', function (event) {
        event.preventDefault();
        var box2 = document.getElementById('message');
        var err = document.getElementById('replyError');
        err.textContent = '';
        if (box2.value.trim() === '') {
            err.textContent = 'Please type a reply.';
            return;
        }
        var body = new URLSearchParams();
        body.append('csrf', csrf);
        body.append('ticket_id', ticketId);
        body.append('message', box2.value);

        fetch('api_reply.php', { method: 'POST', body: body })
            .then(function (res) { return res.json(); })
            .then(function (data) {
                if (data.error) { err.textContent = data.error; return; }
                box2.value = '';
                refresh();
            })
            .catch(function () { err.textContent = 'Could not send. Try again.'; });
    });

    // Staff: change status
    var btn = document.getElementById('statusBtn');
    if (btn) {
        btn.addEventListener('click', function () {
            var body = new URLSearchParams();
            body.append('csrf', csrf);
            body.append('action', 'status');
            body.append('ticket_id', ticketId);
            body.append('status', document.getElementById('statusSelect').value);
            fetch('api_status.php', { method: 'POST', body: body })
                .then(function (res) { return res.json(); })
                .then(function (data) {
                    if (data.error) { alert(data.error); return; }
                    refresh();
                });
        });
    }
})();
