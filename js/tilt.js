// tilt.js - Apple-style 3D tilt for buttons that have the class "btn-3d".
// The button leans toward the mouse and a soft highlight follows the cursor.
// Skipped if the user has "reduce motion" turned on.
(function () {
    if (window.matchMedia('(prefers-reduced-motion: reduce)').matches) { return; }

    document.querySelectorAll('.btn-3d').forEach(function (btn) {
        btn.addEventListener('mousemove', function (e) {
            var r = btn.getBoundingClientRect();
            var x = (e.clientX - r.left) / r.width;    // 0 to 1 across the button
            var y = (e.clientY - r.top) / r.height;    // 0 to 1 down the button
            var rotY = (x - 0.5) * 18;                 // lean left/right (degrees)
            var rotX = (0.5 - y) * 14;                 // lean up/down
            btn.style.transform = 'perspective(500px) rotateX(' + rotX + 'deg) rotateY(' + rotY + 'deg) translateZ(6px)';
            btn.style.setProperty('--mx', (x * 100) + '%');
            btn.style.setProperty('--my', (y * 100) + '%');
        });
        btn.addEventListener('mouseleave', function () {
            btn.style.transform = '';
        });
    });
})();
