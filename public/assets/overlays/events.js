/**
 * Events overlay: a card for each follow, sub and resub, gifted sub, cheer
 * and raid in the channel, with its own line of text, emblem and sound,
 * shown for a few seconds at the top, middle or bottom of the screen; one
 * after another when several come together. Everything comes from the
 * channel's chat, read by the overlay itself (ComfyJS), except follows,
 * which Twitch never puts in chat: StreamOrg's chat bot sends those.
 *
 * Each card has the viewer's picture (or their initial, while it loads or
 * when there is none), the kind's label, the name, the rest of the line
 * and the kind's emblem: a beating heart (follow), a badge with the months
 * and the tier (sub), a gift box whose lid pops open with the count (gift),
 * a gem in the colour of the amount with the bits (cheer) and charging
 * arrows with the viewers (raid). Numbers count up; bigger amounts get a
 * bigger emblem, more particles and a glow (.event-lv1 to .event-lv4).
 *
 * Gifts are grouped: a community gift ("gave 20 subs") is one card and
 * its single gifts are left out; single gifts from the same person within
 * a moment of each other also become one card. Cheers below the minimum
 * and raids below theirs are left out. A resub's or cheer's message can
 * show under the line, and be read aloud (text-to-speech, with its own
 * minimum of bits, length, language, volume and words that keep a message
 * from being read); emotes, cheer words and links are not read. Tests
 * show each kind with sample values.
 */
(function () {
    'use strict';

    const overlay = window.StreamOrgOverlay;
    const stage = document.getElementById('overlay-stage');
    const queue = [];
    const gifts = {};
    let busy = false;
    let run = 0;

    const LEVELS = { sub: [6, 12, 24], gift: [5, 20, 50], cheer: [100, 1000, 10000], raid: [10, 50, 200] };
    const PARTICLES = [7, 12, 18, 28];
    const GEMS = [10000, 5000, 1000, 100, 1];
    const TIERS = { 1000: 'Tier 1', 2000: 'Tier 2', 3000: 'Tier 3', Prime: 'Prime' };

    const SEAL = points(24, 30, 25.5, 0);
    const STAR = points(10, 11, 4.6, 0);

    const EMBLEMS = {
        follow: '<path class="event-shape" pathLength="1" d="M32 56S10 42.5 5.6 29.6C2.4 20.4 8 10.5 17.6 10.5c6 0 10 3.3 14.4 8.4 4.4-5.1 8.4-8.4 14.4-8.4 9.6 0 15.2 9.9 12 19.1C54 42.5 32 56 32 56z"/>'
            + '<path class="event-gleam" pathLength="1" d="M13.5 22.5c.8-3.6 3.6-6 7.2-6"/>',
        sub: '<polygon class="event-shape" pathLength="1" points="' + SEAL + '"/><circle class="event-inner" pathLength="1" cx="32" cy="32" r="19.5"/>'
            + '<polygon class="event-star" pathLength="1" points="' + STAR + '"/>',
        gift: '<g class="event-box"><rect class="event-shape" pathLength="1" x="10" y="30" width="44" height="28" rx="3"/><rect class="event-ribbon" pathLength="1" x="28.5" y="30" width="7" height="28"/></g>'
            + '<g class="event-lid"><path class="event-bow" pathLength="1" d="M32 20c-4-9-16-11-15-3 .8 5 9 4 15 3zM32 20c4-9 16-11 15-3-.8 5-9 4-15 3z"/>'
            + '<rect class="event-shape" pathLength="1" x="6" y="19.5" width="52" height="11" rx="3"/><rect class="event-ribbon" pathLength="1" x="28.5" y="19.5" width="7" height="11"/></g>',
        cheer: '<polygon class="event-shape" pathLength="1" points="16,8 48,8 60,24 32,58 4,24"/>'
            + '<polygon class="event-facet f1" points="4,24 16,8 24,24"/><polygon class="event-facet f2" points="16,8 48,8 40,24 24,24"/>'
            + '<polygon class="event-facet f3" points="48,8 60,24 40,24"/><polygon class="event-facet f4" points="4,24 24,24 32,58"/>'
            + '<polygon class="event-facet f5" points="24,24 40,24 32,58"/><polygon class="event-facet f6" points="40,24 60,24 32,58"/>'
            + '<path class="event-edges" pathLength="1" d="M4 24h56M24 24l8 34 8-34M16 8l8 16 8-16 8 16 8-16"/>',
        raid: '<path class="event-chev" pathLength="1" d="M8 14l13 18-13 18"/><path class="event-chev" pathLength="1" d="M23 14l13 18-13 18"/><path class="event-chev" pathLength="1" d="M38 14l13 18-13 18"/>'
    };

    const BITS = {
        follow: 'M12 21S3.8 16 2.1 11.1C.9 7.7 3 4 6.6 4c2.2 0 3.8 1.2 5.4 3.1C13.6 5.2 15.2 4 17.4 4 21 4 23.1 7.7 21.9 11.1 20.2 16 12 21 12 21z',
        sub: 'M12 1c.8 5.6 5.4 10.2 11 11-5.6.8-10.2 5.4-11 11-.8-5.6-5.4-10.2-11-11C6.6 11.2 11.2 6.6 12 1z',
        cheer: 'M12 1l7 11-7 11-7-11z'
    };

    function s() { return overlay.settings || {}; }

    /** A star's corners, as SVG points: every other one on the inner radius. */
    function points(count, outer, inner, turn) {
        const list = [];
        for (let i = 0; i < count; i++) {
            const r = i % 2 ? inner : outer;
            const a = Math.PI * 2 * i / count - Math.PI / 2 + turn;
            list.push((32 + r * Math.cos(a)).toFixed(2) + ',' + (32 + r * Math.sin(a)).toFixed(2));
        }
        return list.join(' ');
    }

    function style(settings) {
        const root = document.documentElement.style;
        root.setProperty('--event-accent', settings.accent || '#9146ff');
        root.setProperty('--event-text', settings.text_color || '#ffffff');
        root.setProperty('--event-size', (settings.font_size || 60) + 'px');
        stage.dataset.position = settings.position || 'center';
    }

    function still() { return window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches; }

    function el(tag, className, text) {
        const node = document.createElement(tag);
        if (className) node.className = className;
        if (text !== undefined) node.textContent = text;
        return node;
    }

    function safeUrl(value) {
        return typeof value === 'string' && /^https:\/\/[^\s"'()\\]+$/.test(value) ? value : null;
    }

    function format(n) {
        try { return new Intl.NumberFormat().format(n); } catch (e) { return String(n); }
    }

    /** How big the moment is, 1 to 4, from the amount (months, gifts, bits or viewers). */
    function level(item) {
        const steps = LEVELS[item.kind];
        if (!steps || !(item.amount > 0)) return 1;
        return 1 + steps.filter(function (n) { return item.amount >= n; }).length;
    }

    function tierOf(tier) {
        const plan = tier && typeof tier === 'object' ? (tier.prime ? 'Prime' : tier.plan) : tier;
        return TIERS[plan] ? String(plan) : '';
    }

    function initial(name) {
        const text = String(name || '?').trim() || '?';
        if (window.Intl && Intl.Segmenter) {
            const first = new Intl.Segmenter().segment(text)[Symbol.iterator]().next().value;
            if (first) return first.segment.toLocaleUpperCase();
        }
        return Array.from(text)[0].toLocaleUpperCase();
    }

    /** The viewer's picture in its frame: the initial at once, the picture when (and if) it comes. */
    function medal(item, mine) {
        const box = el('div', 'event-medal');
        const face = el('span', 'event-face');
        face.append(el('b', 'event-initial', initial(item.user)));
        box.append(el('span', 'event-blob b1'), el('span', 'event-blob b2'), el('span', 'event-blob b3'), el('span', 'event-halo'), face);

        if (item.userId) {
            overlay.avatar(item.userId).then(function (url) {
                url = safeUrl(url);
                if (!url || mine !== run) return;
                const img = new Image();
                img.className = 'event-pic';
                img.alt = '';
                img.decoding = 'async';
                img.onload = function () { if (mine === run) face.classList.add('has-pic'); };
                img.src = url;
                face.append(img);
            });
        }
        return box;
    }

    /** The kind's emblem, with its number (the months inside the badge; the rest under the emblem). */
    function hero(item) {
        const box = el('div', 'event-hero');
        const emblem = el('span', 'event-emblem');
        emblem.innerHTML = '<span class="event-rays"></span><svg viewBox="0 0 64 64" aria-hidden="true">' + EMBLEMS[item.kind] + '</svg>';
        box.append(emblem);

        const shown = item.kind === 'gift' ? item.amount > 1 : item.amount > 0;
        if (!shown) return { box: box, num: null };

        const num = el('span', 'event-num');
        const digits = el('span', 'event-digits', format(item.amount));
        if (item.kind === 'gift') num.append(el('span', 'event-times', '×'));
        num.append(digits);
        if (String(Math.round(item.amount)).length >= (item.kind === 'sub' ? 3 : 5)) num.classList.add('wide');
        (item.kind === 'sub' ? emblem : box).append(num);
        box.classList.add('has-num');
        return { box: box, num: digits };
    }

    /** The small things that fly out of the emblem (or the picture, or across the card for a raid). */
    function particles(kind, lv) {
        const fx = el('span', 'event-fx');
        fx.setAttribute('aria-hidden', 'true');
        const count = kind === 'follow' ? 9 : kind === 'raid' ? PARTICLES[lv - 1] - 2 : PARTICLES[lv - 1];
        const spread = 1 + (lv - 1) * 0.28;
        const r = Math.random;

        for (let i = 0; i < count; i++) {
            const p = el('i', 'event-p');
            const set = function (name, value) { p.style.setProperty('--' + name, value); };
            let size;

            if (kind === 'follow') {
                set('x', ((r() * 2 - 1) * 1.5).toFixed(2) + 'em');
                set('y', (-(1.6 + r() * 2)).toFixed(2) + 'em');
                set('r', ((r() * 2 - 1) * 30).toFixed(0) + 'deg');
                set('d', (0.7 + i * 0.32 + r() * 0.2).toFixed(2) + 's');
                set('t', (1.8 + r()).toFixed(2) + 's');
                size = 0.24 + r() * 0.28;
            } else if (kind === 'gift') {
                set('x', ((r() * 2 - 1) * 2.4 * spread).toFixed(2) + 'em');
                set('y', (-(1.2 + r() * 1.8) * spread).toFixed(2) + 'em');
                set('f', (2.4 + r() * 1.6).toFixed(2) + 'em');
                set('r', ((r() * 2 - 1) * 540).toFixed(0) + 'deg');
                set('d', (1 + r() * 0.15).toFixed(2) + 's');
                set('t', (1.5 + r() * 0.9).toFixed(2) + 's');
                size = 0.12 + r() * 0.12;
            } else if (kind === 'raid') {
                set('y', (6 + r() * 88).toFixed(1) + '%');
                set('d', (r() * 1.4).toFixed(2) + 's');
                set('t', (0.55 + r() * 0.5).toFixed(2) + 's');
                size = 0.8 + r() * 2.4;
            } else {
                const a = Math.PI * 2 * i / count + r() * 0.6;
                const dist = (1.5 + r() * 1.2) * spread;
                set('x', (Math.cos(a) * dist).toFixed(2) + 'em');
                set('y', (Math.sin(a) * dist).toFixed(2) + 'em');
                set('r', ((r() * 2 - 1) * 180).toFixed(0) + 'deg');
                set('d', (0.62 + r() * 0.3).toFixed(2) + 's');
                set('t', (0.9 + r() * 0.7).toFixed(2) + 's');
                size = (kind === 'sub' ? 0.18 : 0.14) + r() * 0.2;
            }

            set('s', size.toFixed(2) + 'em');
            if (BITS[kind]) p.innerHTML = '<svg viewBox="0 0 24 24"><path d="' + BITS[kind] + '"/></svg>';
            fx.append(p);
        }
        return fx;
    }

    /** The plus signs, dots and stars around the card (only the "pastel" theme shows them). */
    function decorations() {
        const deco = el('span', 'pastel-deco');
        deco.setAttribute('aria-hidden', 'true');
        ['plus', 'dot', 'star', 'dot', 'plus', 'star'].forEach(function (shape) { deco.append(el('i', shape)); });
        return deco;
    }

    /** The line, without the name when it starts with it (the name is shown above it, big). */
    function lineOf(item) {
        const fragment = overlay.rich(item.line, item.data);
        const first = fragment.firstChild;
        if (first && first.nodeName === 'STRONG' && first.textContent.trim() === String(item.user).trim()) {
            first.remove();
            const after = fragment.firstChild;
            if (after && after.nodeType === 3) after.textContent = after.textContent.replace(/^[\s,:—-]+/, '');
            if (after && after.nodeType === 3 && !after.textContent) after.remove();
        }
        return fragment;
    }

    function countUp(node, amount, mine) {
        if (still() || amount < 2) return;
        const from = performance.now() + 650;
        const span = Math.min(1400, 700 + Math.log10(amount) * 180);
        node.textContent = format(0);
        const step = function (now) {
            if (mine !== run || !node.isConnected) return;
            const t = Math.max(0, Math.min(1, (now - from) / span));
            node.textContent = format(Math.round(amount * (1 - Math.pow(1 - t, 3))));
            if (t < 1) requestAnimationFrame(step);
        };
        requestAnimationFrame(step);
    }

    /**
     * What may be read aloud of a message: without its emotes (Twitch's,
     * by position), cheer words, links and extra spaces, cut at the
     * length set; empty when it has a blocked word.
     */
    function speakable(text, emotes) {
        const settings = s();
        let chars = Array.from(String(text || ''));

        if (emotes && typeof emotes === 'object') {
            const ranges = [];
            Object.keys(emotes).forEach(function (id) {
                (emotes[id] || []).forEach(function (r) { const e = String(r).split('-').map(Number); ranges.push(e); });
            });
            ranges.sort(function (a, b) { return b[0] - a[0]; }).forEach(function (r) { chars.splice(r[0], r[1] - r[0] + 1); });
        }

        let clean = chars.join('')
            .replace(/https?:\/\/\S+/gi, ' ')
            .replace(/\b[A-Za-z]+\d+\b/g, ' ')
            .replace(/\s+/g, ' ')
            .trim();

        const blocked = (settings.tts_blocklist || []).some(function (word) {
            return word && clean.toLowerCase().indexOf(String(word).toLowerCase()) !== -1;
        });
        if (blocked) return '';

        const max = settings.tts_max_chars || 200;
        if (clean.length > max) clean = clean.slice(0, max).replace(/\s+\S*$/, '');
        return clean;
    }

    /**
     * Reads an event's message aloud, when it is set to: the message alone,
     * after the name, or in the announcement's sentence ("… cheered 500
     * bits and said: …"). Resolves when it has been read (at once when
     * nothing is read).
     */
    function speakFor(item) {
        const settings = s();
        if (!item.message) return Promise.resolve();
        if (item.kind === 'cheer' && (!settings.tts_cheers || item.amount < (settings.tts_min_bits || 1))) return Promise.resolve();
        if (item.kind === 'sub' && !settings.tts_subs) return Promise.resolve();

        const text = speakable(item.message, item.emotes);
        if (!text) return Promise.resolve();

        const name = String(item.user).replace(/_+/g, ' ');
        const months = item.data && item.data.months;
        const sentence = settings[item.kind === 'cheer' ? 'tts_text_cheer' : (months ? 'tts_text_resub' : 'tts_text_sub')] || '';
        const values = { user: name, bits: item.amount || '', months: months || '', message: text };
        const said = settings.tts_announce && sentence.indexOf('{message}') !== -1
            ? sentence.replace(/\{(user|bits|months|message)\}/g, function (all, key) { return String(values[key]); })
            : (settings.tts_read_name ? name + ': ' : '') + text;

        return overlay.speak(said, {
            provider: settings.tts_provider || 'streamorg',
            voice: settings.tts_voice || '',
            lang: settings.tts_lang && settings.tts_lang !== 'auto' ? settings.tts_lang : '',
            volume: (settings.tts_volume ?? 80) / 100,
            rate: settings.tts_rate || 1
        });
    }

    function card(item, mine) {
        const settings = s();
        const lv = level(item);
        const scene = el('div', 'event-scene event-' + item.kind + ' event-lv' + lv);
        const box = el('div', 'event-card');
        const tier = item.kind === 'sub' ? tierOf(item.tier) : '';
        const resub = item.kind === 'sub' && item.amount > 0;

        if (tier) scene.classList.add('event-tier-' + tier.toLowerCase());
        if (resub) scene.classList.add('event-resub');
        if (item.kind === 'cheer') scene.classList.add('event-gem-' + GEMS.find(function (n) { return (item.amount || 0) >= n; }));
        scene.style.setProperty('--event-time', Math.max(2, settings.show_seconds || 6) + 's');

        const main = el('div', 'event-main');
        const tags = el('div', 'event-tags');
        const label = settings['tag_' + (resub ? 'resub' : item.kind)];
        if (label) tags.append(el('span', 'event-tag', label));
        if (tier) tags.append(el('span', 'event-tier', TIERS[tier]));
        if (tags.childNodes.length) main.append(tags);

        const name = el('div', 'event-name', item.user);
        name.dir = 'auto';
        if (Array.from(String(item.user)).length > 14) name.classList.add('long');
        main.append(name);

        const line = el('div', 'event-line');
        line.dir = 'auto';
        line.append(lineOf(item));
        if (line.textContent.trim()) main.append(line);

        if (item.message && settings.show_event_message !== false) {
            const message = el('div', 'event-message');
            const said = el('div', 'event-said');
            said.dir = 'auto';
            said.append(overlay.message(item.message, item.emotes, { mentions: true, cheer: item.kind === 'cheer' }));
            message.append(said);
            if (said.childNodes.length) main.append(message);
        }

        const big = hero(item);
        const face = medal(item, mine);
        const motion = !still();
        if (motion && item.kind === 'follow') face.append(particles('follow', lv));
        if (motion && item.kind !== 'follow' && item.kind !== 'raid') big.box.querySelector('.event-emblem').append(particles(item.kind, lv));

        if (motion && item.kind === 'raid') box.append(particles('raid', lv));
        box.append(face, main, big.box, el('span', 'event-timer'));
        scene.append(el('span', 'event-aura'), box, decorations());
        return { scene: scene, num: big.num };
    }

    function show(item) {
        const settings = s();
        const mine = ++run;
        busy = true;

        const built = card(item, mine);
        const scene = built.scene;
        stage.replaceChildren(scene);
        scene.getBoundingClientRect();
        scene.classList.add('in');
        if (built.num) countUp(built.num, item.amount, mine);

        const sound = settings['sound_' + item.kind];
        const played = sound ? overlay.playSound(sound) : null;
        const wait = function (ms) { return new Promise(function (resolve) { setTimeout(resolve, ms); }); };
        const soundDone = played && played.done ? Promise.race([played.done, wait(15000)]) : Promise.resolve();
        const spoken = soundDone.then(function () { return mine === run ? speakFor(item) : null; });

        Promise.all([wait(Math.max(2, settings.show_seconds || 6) * 1000), spoken]).then(function () {
            if (mine !== run) return;
            scene.classList.add('out');
            overlay.sound.stop(0.6);
            setTimeout(function () {
                if (mine !== run) return;
                scene.remove();
                busy = false;
                setTimeout(next, Math.max(0, settings.queue_gap ?? 1) * 1000);
            }, 650);
        });
    }

    function next() {
        if (busy || !queue.length) return;
        show(queue.shift());
    }

    function fire(item) {
        if (queue.length >= 50) return;
        queue.push(item);
        next();
    }

    function event(kind, line, data, extra) {
        fire(Object.assign({ kind: kind, line: line, data: data, user: data.user }, extra || {}));
    }

    /** Single gifts from the same person a moment apart become one card ("gave 3 subs"). */
    function singleGift(user, recipient, extra) {
        const key = String(user).toLowerCase();
        const held = gifts[key] || (gifts[key] = { recipients: [], timer: null });
        held.recipients.push(recipient);
        held.userId = held.userId || userId({ extra: extra });
        clearTimeout(held.timer);
        held.timer = setTimeout(function () {
            delete gifts[key];
            const settings = s();
            const count = held.recipients.length;
            if (count === 1) event('gift', settings.text_gift_one, { user: user, recipient: held.recipients[0], count: 1 }, { userId: held.userId, amount: 1 });
            else event('gift', settings.text_gift, { user: user, count: count }, { userId: held.userId, amount: count });
        }, 1500);
    }

    overlay.on('settings', style);

    overlay.on('stop', function () {
        queue.length = 0;
        run++;
        busy = false;
        Object.keys(gifts).forEach(function (key) { clearTimeout(gifts[key].timer); delete gifts[key]; });
        stage.replaceChildren();
    });

    function userId(c) { return (c.extra && (c.extra.userId || (c.extra.userState && c.extra.userState['user-id']))) || ''; }

    overlay.on('follow', function (f) {
        if (s().show_follows === false || !f.user) return;
        event('follow', s().text_follow, { user: f.user }, { userId: f.id || '' });
    });

    overlay.on('sub', function (c) {
        if (s().show_subs === false) return;
        event('sub', s().text_sub, { user: c.user }, { userId: userId(c), tier: c.tier, message: c.message, emotes: c.extra && c.extra.messageEmotes });
    });

    overlay.on('resub', function (c) {
        if (s().show_subs === false) return;
        event('sub', s().text_resub, { user: c.user, months: c.months, streak: c.streak }, { userId: userId(c), tier: c.tier, amount: c.months, message: c.message, emotes: c.extra && c.extra.messageEmotes });
    });

    overlay.on('mysterygift', function (c) {
        if (s().show_gifts === false) return;
        event('gift', s().text_gift, { user: c.user, count: c.count }, { userId: userId(c), amount: c.count });
    });

    overlay.on('subgift', function (c) {
        if (s().show_gifts === false || c.community) return;
        singleGift(c.user, c.recipient, c.extra);
    });

    overlay.on('cheer', function (c) {
        const settings = s();
        if (settings.show_cheers === false || (c.bits || 0) < (settings.min_bits || 1)) return;
        event('cheer', settings.text_cheer, { user: c.user, bits: c.bits }, { userId: userId(c), amount: c.bits, message: c.message, emotes: c.extra && c.extra.messageEmotes });
    });

    overlay.on('raid', function (c) {
        const settings = s();
        if (settings.show_raids === false || (c.viewers || 0) < (settings.min_raid || 1)) return;
        event('raid', settings.text_raid, { user: c.user, viewers: c.viewers }, { userId: userId(c), amount: c.viewers });
    });

    overlay.on('test', function (payload) {
        const settings = s();
        const user = payload.user || 'StreamOrg';
        const sample = 'Thanks for the stream! Kappa';
        const emotes = { 25: ['23-27'] };

        if (payload.event === 'follow') event('follow', settings.text_follow, { user: user });
        else if (payload.event === 'subscribe') event('sub', settings.text_sub, { user: user }, { tier: '1000', message: sample, emotes: emotes });
        else if (payload.event === 'resub') event('sub', settings.text_resub, { user: user, months: 12, streak: 3 }, { tier: '1000', amount: 12, message: sample, emotes: emotes });
        else if (payload.event === 'gift') event('gift', settings.text_gift, { user: user, count: 5 }, { amount: 5 });
        else if (payload.event === 'cheer') event('cheer', settings.text_cheer, { user: user, bits: 500 }, { amount: 500, message: 'Cheer500 ' + sample, emotes: { 25: ['32-36'] } });
        else if (payload.event === 'raid') event('raid', settings.text_raid, { user: user, viewers: 42 }, { amount: 42 });
    });
})();
