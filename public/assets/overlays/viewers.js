/**
 * Viewer count overlay: the channel's live viewer count, with an icon and
 * a label, asked of StreamOrg every so often (StreamOrg asks Twitch at
 * most once a minute per channel, whatever the number of overlays). The
 * number counts up or down to its new value. Offline, the pill hides,
 * shows 0 or shows a text, as chosen. In the settings page's preview it
 * shows a sample count.
 */
(function () {
    'use strict';

    const overlay = window.StreamOrgOverlay;
    const stage = document.getElementById('overlay-stage');
    const pill = document.createElement('div');
    pill.className = 'viewers-pill offline';
    pill.innerHTML = '<span class="viewers-icon"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M2 12s3.6-7 10-7 10 7 10 7-3.6 7-10 7S2 12 2 12z"/><circle cx="12" cy="12" r="3"/></svg></span>';
    const number = document.createElement('b');
    number.className = 'viewers-number';
    const label = document.createElement('span');
    label.className = 'viewers-label';
    pill.append(number, label);
    stage.append(pill);

    let shown = 0;
    let timer = null;
    let tween = null;
    let last = null;

    function s() { return overlay.settings || {}; }

    function format(n) {
        return Math.round(n).toLocaleString();
    }

    function countTo(target) {
        cancelAnimationFrame(tween);
        const from = shown;
        const start = performance.now();
        const step = function (now) {
            const t = Math.min(1, (now - start) / 900);
            shown = from + (target - from) * (1 - Math.pow(1 - t, 3));
            number.textContent = format(shown);
            if (t < 1) tween = requestAnimationFrame(step);
        };
        tween = requestAnimationFrame(step);
        if (Math.round(from) !== target) {
            pill.classList.remove('bump');
            void pill.offsetWidth;
            pill.classList.add('bump');
        }
    }

    function paint(state) {
        const settings = s();
        last = state;
        const live = state.live && state.viewers !== null;
        pill.classList.toggle('live', live);
        pill.classList.toggle('offline', !live);
        pill.hidden = !live && (settings.when_offline || 'hide') === 'hide';
        label.textContent = !live && settings.when_offline === 'text' ? (settings.offline_text || '') : (settings.label || '');

        if (live) countTo(state.viewers);
        else if (settings.when_offline === 'zero') countTo(0);
        else number.textContent = '';
    }

    function check() {
        clearTimeout(timer);
        overlay.viewers().then(paint);
        timer = setTimeout(check, Math.max(30, s().refresh || 60) * 1000);
    }

    overlay.on('settings', function (settings) {
        const root = document.documentElement.style;
        root.setProperty('--viewers-accent', settings.accent || '#9146ff');
        root.setProperty('--viewers-text', settings.text_color || '#ffffff');
        root.setProperty('--viewers-size', (settings.font_size || 40) + 'px');
        pill.classList.toggle('no-icon', settings.show_icon === false);
        if (last) paint(last);
        if (!timer) check();
    });

    overlay.on('stop', function () { pill.classList.remove('bump'); });
})();
