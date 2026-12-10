/* Falling snow for the home page Christmas decoration. */
(function () {
    'use strict';
    if (window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches) {
        return;
    }
    var count = window.innerWidth < 700 ? 18 : 40;
    var layer = document.createElement('div');
    layer.className = 'mb-snow';
    layer.setAttribute('aria-hidden', 'true');
    var glyphs = ['❄', '❅', '•'];
    for (var i = 0; i < count; i++) {
        var f = document.createElement('span');
        f.className = 'mb-snow__flake';
        f.textContent = glyphs[i % glyphs.length];
        f.style.left = (Math.random() * 100) + '%';
        f.style.fontSize = (10 + Math.random() * 16) + 'px';
        f.style.opacity = (0.55 + Math.random() * 0.45).toFixed(2);
        f.style.animationDuration = (9 + Math.random() * 11).toFixed(1) + 's';
        f.style.animationDelay = (-Math.random() * 20).toFixed(1) + 's';
        f.style.setProperty('--mb-drift', (Math.random() * 80 - 40).toFixed(0) + 'px');
        layer.appendChild(f);
    }
    document.body.appendChild(layer);
})();
