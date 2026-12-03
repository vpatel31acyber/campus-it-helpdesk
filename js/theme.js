// theme.js - dark mode toggle. The choice is remembered in localStorage.
(function () {
    var btn = document.getElementById('themeBtn');
    if (!btn) { return; }
    btn.addEventListener('click', function () {
        var now = document.documentElement.getAttribute('data-theme') === 'dark' ? 'light' : 'dark';
        document.documentElement.setAttribute('data-theme', now);
        try { localStorage.setItem('theme', now); } catch (e) {}
    });
})();
