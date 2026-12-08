/* Presentation only. No data, credentials, network calls or permission changes. */
(function () {
    'use strict';
    const body = document.body;
    const toggle = document.querySelector('.v5-menu-toggle');
    const sidebar = document.getElementById('v5-sidebar');
    const scrim = document.querySelector('.v5-menu-scrim');
    if (!toggle || !sidebar || !scrim) return;
    const narrow = window.matchMedia('(max-width: 850px)');
    function setOpen(open, focusBack) {
        open = Boolean(open && narrow.matches);
        body.classList.toggle('menu-open', open);
        toggle.setAttribute('aria-expanded', String(open));
        toggle.setAttribute('aria-label', open ? 'Đóng menu' : 'Mở menu');
        scrim.hidden = !open;
        sidebar.inert = narrow.matches && !open;
        if (open) sidebar.querySelector('a')?.focus();
        else if (focusBack && narrow.matches) toggle.focus();
    }
    body.classList.add('js-ready');
    toggle.hidden = false;
    setOpen(false, false);
    toggle.addEventListener('click', () => setOpen(!body.classList.contains('menu-open'), true));
    scrim.addEventListener('click', () => setOpen(false, true));
    document.addEventListener('keydown', event => {
        if (event.key === 'Escape' && body.classList.contains('menu-open')) setOpen(false, true);
    });
    narrow.addEventListener('change', () => setOpen(false, false));
}());
