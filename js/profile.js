// Profile page: "Resend code" waits a few seconds (like other sites), and the code box only accepts digits.
(function () {
    var btn = document.querySelector('.resend');
    if (btn) {
        var wait = parseInt(btn.getAttribute('data-wait'), 10) || 0;
        var label = btn.textContent;
        if (wait > 0) {
            btn.disabled = true;
            var timer = setInterval(function () {
                wait--;
                if (wait <= 0) {
                    clearInterval(timer);
                    btn.disabled = false;
                    btn.textContent = label;
                } else {
                    btn.textContent = 'Resend code in ' + wait + 's';
                }
            }, 1000);
            btn.textContent = 'Resend code in ' + wait + 's';
        }
    }
    document.querySelectorAll('.code-input').forEach(function (box) {
        box.addEventListener('input', function () {
            box.value = box.value.replace(/\D/g, '').slice(0, 6);
        });
    });
})();
