// bell.js - notification bell. Asks api_notifications.php for recent replies from other people
// and shows how many are new since the bell was last opened.
(function () {
    var btn = document.getElementById('bellBtn');
    var panel = document.getElementById('bellPanel');
    var count = document.getElementById('bellCount');
    var items = [];

    function lastSeen() {
        try { return parseInt(localStorage.getItem('bellSeen') || '0', 10); } catch (e) { return 0; }
    }

    function draw() {
        var seen = lastSeen();
        var fresh = items.filter(function (n) { return n.id > seen; }).length;
        count.textContent = fresh;
        count.hidden = fresh === 0;

        panel.textContent = '';
        if (items.length === 0) {
            var none = document.createElement('div');
            none.className = 'bell-empty';
            none.textContent = 'No new replies.';
            panel.appendChild(none);
            return;
        }
        items.forEach(function (n) {
            var a = document.createElement('a');
            a.href = 'ticket.php?id=' + encodeURIComponent(n.ticket_id);
            a.className = 'bell-item' + (n.id > seen ? ' is-new' : '');
            var title = document.createElement('strong');
            title.textContent = n.name + ' on #' + n.ticket_id;
            var msg = document.createElement('span');
            msg.textContent = n.message;      // textContent: safe against injected HTML
            a.appendChild(title);
            a.appendChild(msg);
            panel.appendChild(a);
        });
    }

    function load() {
        fetch('api_notifications.php')
            .then(function (res) { return res.json(); })
            .then(function (data) {
                if (data.error) { return; }
                items = data.items;
                draw();
            })
            .catch(function () {});
    }

    btn.addEventListener('click', function () {
        panel.hidden = !panel.hidden;
        if (!panel.hidden && items.length) {
            // opening the panel marks everything as seen (badge clears next draw)
            try { localStorage.setItem('bellSeen', String(items[0].id)); } catch (e) {}
            setTimeout(function () { count.hidden = true; }, 0);
        }
    });
    document.addEventListener('click', function (e) {
        if (!panel.hidden && !panel.contains(e.target) && !btn.contains(e.target)) { panel.hidden = true; }
    });

    load();
    setInterval(load, 15000);
})();
