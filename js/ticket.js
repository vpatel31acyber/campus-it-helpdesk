// ticket.js - live replies and status on the ticket page.
// Every 5 seconds we ask api_ticket.php for the latest data and redraw the replies.
(function () {
    var box = document.getElementById('ticketBox');
    var ticketId = box.dataset.id;
    var csrf = box.dataset.csrf;
    var repliesDiv = document.getElementById('replies');
    var badge = document.getElementById('statusBadge');
    var lastCount = repliesDiv.querySelectorAll('.reply').length;

    // Put text in the element; http(s) links become real links (still no innerHTML)
    function linkify(el, text) {
        var re = /(https?:\/\/[^\s<>"']+)/g;
        var parts = text.split(re);
        parts.forEach(function (part, i) {
            if (i % 2 === 1) {
                var a = document.createElement('a');
                a.href = part;
                a.target = '_blank';
                a.rel = 'noopener noreferrer';
                a.textContent = part;
                el.appendChild(a);
            } else if (part) {
                el.appendChild(document.createTextNode(part));
            }
        });
    }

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
            div.className = 'reply' + (r.role !== 'student' ? ' staff-reply' : '');
            var who = document.createElement('div');
            who.className = 'who-line';
            who.textContent = r.name + (r.role === 'staff' ? ' (IT staff)' : (r.role === 'manager' ? ' (Manager)' : '')) + ' · ' + r.created_at;
            var p = document.createElement('p');
            linkify(p, r.message);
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
    var replyForm = document.getElementById('replyForm');
    if (replyForm) replyForm.addEventListener('submit', function (event) {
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

    // Staff: send a remote-support link or code
    var rType = document.getElementById('remoteType');
    if (rType) {
        var rValue = document.getElementById('remoteValue');
        var rErr = document.getElementById('remoteError');
        var hints = {
            jitsi: 'A new meeting link is created for you',
            zoom: 'Paste your Zoom meeting link',
            meet: 'Paste your Google Meet link',
            teams: 'Paste your Teams meeting link',
            quickassist: 'Enter the 6-digit code from aka.ms/QuickAssist',
            other: 'Paste the https:// link'
        };
        function syncType() {
            rValue.placeholder = hints[rType.value];
            rValue.disabled = rType.value === 'jitsi';
            if (rValue.disabled) { rValue.value = ''; }
        }
        rType.addEventListener('change', syncType);
        syncType();
        document.getElementById('remoteBtn').addEventListener('click', function () {
            rErr.textContent = '';
            var body = new URLSearchParams();
            body.append('csrf', csrf);
            body.append('ticket_id', ticketId);
            body.append('type', rType.value);
            body.append('value', rValue.value);
            fetch('api_remote.php', { method: 'POST', body: body })
                .then(function (res) { return res.json(); })
                .then(function (data) {
                    if (data.error) { rErr.textContent = data.error; return; }
                    rValue.value = '';
                    rErr.textContent = '';
                    refresh();
                })
                .catch(function () { rErr.textContent = 'Could not send. Try again.'; });
        });
    }

    // Staff: release to the queue or transfer to a colleague
    function assignAction(fields) {
        var body = new URLSearchParams();
        body.append('csrf', csrf);
        body.append('ticket_id', ticketId);
        Object.keys(fields).forEach(function (k) { body.append(k, fields[k]); });
        fetch('api_status.php', { method: 'POST', body: body })
            .then(function (res) { return res.json(); })
            .then(function (data) {
                if (data.error) { alert(data.error); return; }
                location.reload();
            });
    }
    var relBtn = document.getElementById('releaseBtn');
    if (relBtn) { relBtn.addEventListener('click', function () { assignAction({ action: 'release' }); }); }
    var trBtn = document.getElementById('transferBtn');
    if (trBtn) {
        trBtn.addEventListener('click', function () {
            var to = document.getElementById('transferTo').value;
            if (to) { assignAction({ action: 'transfer', to: to }); }
        });
    }
})();
