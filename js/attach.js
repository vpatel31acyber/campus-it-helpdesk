// attach.js - Gmail-style file picker: an "Attach files" button, a list of chosen files with sizes, and an x to remove one.
(function () {
    var MAX_BYTES = 10 * 1024 * 1024;

    function sizeText(n) {
        if (n >= 1048576) { return (Math.round(n / 104857.6) / 10) + ' MB'; }
        if (n >= 1024) { return Math.round(n / 1024) + ' KB'; }
        return n + ' B';
    }

    document.querySelectorAll('input[type=file][data-attach]').forEach(function (input) {
        if (typeof DataTransfer === 'undefined') {
            var plain = input.form ? input.form.querySelector('.attach-submit') : null;
            if (plain) { plain.hidden = false; }
            return;
        }   // very old browser: the plain file box still works
        var maxFiles = parseInt(input.getAttribute('data-max-files') || '10', 10);
        var files = [];
        var submitBtn = input.form ? input.form.querySelector('.attach-submit') : null;   // staff ticket form: only show Upload once files are picked

        var button = document.createElement('button');
        button.type = 'button';
        button.className = 'btn-small attach-btn';
        button.textContent = 'Attach files';
        var note = document.createElement('div');
        note.className = 'field-error';
        var list = document.createElement('ul');
        list.className = 'attach-list';
        input.style.display = 'none';
        input.parentNode.insertBefore(button, input);
        input.parentNode.insertBefore(note, input);
        input.parentNode.insertBefore(list, input);

        button.addEventListener('click', function () { input.click(); });

        function sync() {
            var dt = new DataTransfer();
            files.forEach(function (f) { dt.items.add(f); });
            input.files = dt.files;
            list.innerHTML = '';
            files.forEach(function (f, i) {
                var li = document.createElement('li');
                var name = document.createElement('span');
                name.className = 'attach-name';
                name.textContent = f.name;
                var size = document.createElement('span');
                size.className = 'attach-size';
                size.textContent = sizeText(f.size);
                var x = document.createElement('button');
                x.type = 'button';
                x.className = 'attach-x';
                x.setAttribute('aria-label', 'Remove ' + f.name);
                x.textContent = '×';
                x.addEventListener('click', function () { files.splice(i, 1); note.textContent = ''; sync(); });
                li.appendChild(name);
                li.appendChild(size);
                li.appendChild(x);
                list.appendChild(li);
            });
            button.textContent = files.length ? 'Attach more' : 'Attach files';
            if (submitBtn) {
                submitBtn.hidden = files.length === 0;
                submitBtn.textContent = 'Upload ' + files.length + (files.length === 1 ? ' file' : ' files');
            }
        }

        input.addEventListener('change', function () {
            note.textContent = '';
            Array.prototype.forEach.call(input.files, function (f) {
                if (f.size > MAX_BYTES) { note.textContent = f.name + ' is over 10 MB, so it was skipped.'; return; }
                if (files.length >= maxFiles) { note.textContent = 'You can attach up to ' + maxFiles + ' files here.'; return; }
                var dupe = files.some(function (x) { return x.name === f.name && x.size === f.size; });
                if (!dupe) { files.push(f); }
            });
            sync();
        });
    });
})();
