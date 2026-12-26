/*
 * Resolves the "auto" theme mode before the first paint, and follows the
 * device when it switches; and, at larger text sizes, switches the main
 * menu to the drawer on wider screens (nav-drawer on <html>, see app.css),
 * telling the page with a streamorg:navmode event.
 * Also keeps a sign-in form (form[data-once]) from being sent twice by a
 * second tap: only the first counts, for ten seconds.
 */
(function () {
    'use strict';

    const root = document.documentElement;
    const query = window.matchMedia ? window.matchMedia('(prefers-color-scheme: dark)') : null;

    function apply() {
        const mode = root.dataset.themeMode || 'light';
        const dark = mode === 'dark' || (mode === 'auto' && query && query.matches);
        const variant = dark ? root.dataset.themeDark : root.dataset.themeLight;

        if (variant) root.dataset.theme = variant;
    }

    function setMode(mode) {
        root.dataset.themeMode = mode;
        apply();
    }

    if (query) {
        if (query.addEventListener) query.addEventListener('change', apply);
        else if (query.addListener) query.addListener(apply);
    }

    const NAV_WIDTH = 900;
    const SCALES = { large: 1.125, larger: 1.25, huge: 1.35 };

    function navMode() {
        const scale = SCALES[root.dataset.textSize] || 1;
        const drawer = window.innerWidth <= NAV_WIDTH * scale;

        if (drawer !== root.classList.contains('nav-drawer')) {
            root.classList.toggle('nav-drawer', drawer);
            document.dispatchEvent(new CustomEvent('streamorg:navmode', { detail: { drawer: drawer } }));
        }
    }

    window.addEventListener('resize', navMode);

    let onceSentAt = 0;

    document.addEventListener('submit', function (event) {
        if (!event.target.matches('form[data-once]')) return;
        if (Date.now() - onceSentAt < 10000) event.preventDefault();
        else onceSentAt = Date.now();
    });

    window.addEventListener('pageshow', function () { onceSentAt = 0; });

    window.StreamOrgTheme = { apply: apply, setMode: setMode, navMode: navMode };
    apply();
    navMode();
})();
