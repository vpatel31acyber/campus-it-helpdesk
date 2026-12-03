// kb.js - live search for help articles. Waits 250ms after typing stops, then asks api_kb.php.
(function () {
    var box = document.getElementById('kbSearch');
    var list = document.getElementById('kbList');
    var timer = null;

    function draw(articles) {
        list.textContent = '';
        if (articles.length === 0) {
            var li = document.createElement('li');
            li.className = 'meta';
            li.textContent = 'No articles match your search.';
            list.appendChild(li);
            return;
        }
        articles.forEach(function (a) {
            var li = document.createElement('li');
            var link = document.createElement('a');
            link.href = 'kb_article.php?id=' + encodeURIComponent(a.id);
            link.textContent = a.title;       // textContent keeps titles safe
            li.appendChild(link);
            list.appendChild(li);
        });
    }

    box.addEventListener('input', function () {
        clearTimeout(timer);
        timer = setTimeout(function () {
            fetch('api_kb.php?q=' + encodeURIComponent(box.value))
                .then(function (res) { return res.json(); })
                .then(function (data) { if (!data.error) { draw(data.articles); } })
                .catch(function () {});
        }, 250);
    });
})();
