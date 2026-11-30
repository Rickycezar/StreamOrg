/**
 * Chat (from the chat_*_new pages): the channel's chat with Twitch, BTTV,
 * FFZ and 7TV emotes, GIFs (with their text, up to a set size),
 * highlighted messages, chosen rewards (or all), subs, resubs, bits (a
 * cheer's amount as a gem) and watch streaks, each with its own look and
 * line of text. Bots are left out (the known-bots list and the streamer's
 * own list); messages can fade after a while, and only the latest few are
 * kept. A message shows once (by its id) and disappears when a moderator
 * deletes it, or with all of a chatter's when they are banned or timed
 * out. "/me" messages are in italics and @mentions in bold; a chatter's
 * first message ever in the channel is marked, and chosen roles get their
 * messages highlighted.
 *
 * Options: newest at the top, right-to-left, the line a message replies
 * to, big emotes when a message is only emotes, chatters' Twitch pictures,
 * entry effects (the name typed letter by letter, emotes popping in),
 * boxes with the last emote and how many messages in a row used it, and
 * "… is typing" shown a moment before each message. A sound can play for
 * each message. Tests show sample messages. With badges on, each
 * chatter's Twitch badges show as Twitch's own images (the channel's and
 * the global ones, from StreamOrg); a badge with no image known falls back
 * to a symbol for the broadcaster, mods, VIPs and subscribers.
 */
(function () {
    'use strict';

    const overlay = window.StreamOrgOverlay;
    const stage = document.getElementById('overlay-stage');
    const container = document.createElement('div');
    container.className = 'chatContainer';
    stage.append(container);

    const emoteBox = document.createElement('div');
    emoteBox.className = 'emoteBoxes';
    emoteBox.hidden = true;
    stage.append(emoteBox);

    let bots = new Set();
    let badgeImages = {};
    let lastEmote = null;
    let emoteStreak = 0;
    let typingChain = Promise.resolve();
    const seen = [];
    const FALLBACK = { broadcaster: '👑', moderator: '⚔️', vip: '💎', subscriber: '⭐', founder: '⭐' };
    const TYPING_MS = 800;

    function s() { return overlay.settings || {}; }

    function el(tag, className, text) {
        const node = document.createElement(tag);
        if (className) node.className = className;
        if (text !== undefined) node.textContent = text;
        return node;
    }

    function ignored(user) {
        const login = String(user || '').toLowerCase();
        return (s().ignored_users || []).indexOf(login) !== -1 || (s().hide_known_bots !== false && bots.has(login));
    }

    function safeColor(value) {
        return /^#[0-9a-f]{3,8}$/i.test(value || '') ? value : '#ffffff';
    }

    /** Whether a message id was shown already (a chat line can arrive twice); remembers the last 500. */
    function duplicate(id) {
        if (!id) return false;
        if (seen.indexOf(id) !== -1) return true;
        seen.push(id);
        if (seen.length > 500) seen.shift();
        return false;
    }

    /**
     * A chatter's badges as "set/version" ids, from ComfyJS ({set: version})
     * or a raw chat line ("set/version,set/version"); the flags stand in
     * when neither came.
     */
    function badgeIds(item) {
        const raw = item.badges;
        let ids = [];

        if (typeof raw === 'string') {
            ids = raw.split(',').filter(Boolean);
        } else if (raw && typeof raw === 'object') {
            ids = Object.keys(raw).map(function (set) { return set + '/' + raw[set]; });
        } else {
            const flags = item.flags || {};
            ids = [['broadcaster', 'broadcaster/1'], ['mod', 'moderator/1'], ['vip', 'vip/1'], ['subscriber', 'subscriber/0']]
                .filter(function (b) { return flags[b[0]]; }).map(function (b) { return b[1]; });
        }

        return ids.filter(function (id) { return /^[a-z0-9_-]{1,80}\/[a-z0-9_-]{1,20}$/i.test(id); }).slice(0, 6);
    }

    function badgeNodes(ids) {
        const nodes = [];

        ids.forEach(function (id) {
            const set = id.split('/')[0];
            const src = badgeImages[id] || badgeImages[set + '/1'] || badgeImages[set + '/0'];

            if (typeof src === 'string' && /^https:\/\/[^\s"'<>]+$/.test(src)) {
                const img = el('img', 'badge');
                img.alt = '';
                img.src = src;
                nodes.push(img);
            } else if (FALLBACK[set]) {
                nodes.push(el('span', 'badge-symbol', FALLBACK[set]));
            }
        });

        return nodes;
    }

    /** Whether the chatter has one of the roles whose messages are highlighted. */
    function roleHighlighted(flags) {
        const roles = s().highlight_roles || [];
        flags = flags || {};
        return (flags.broadcaster && roles.indexOf('broadcaster') !== -1) || (flags.mod && roles.indexOf('mod') !== -1)
            || (flags.vip && roles.indexOf('vip') !== -1) || ((flags.subscriber || flags.founder) && roles.indexOf('subscriber') !== -1);
    }

    function avatarNode(item) {
        const box = el('span', 'avatar');
        box.append(el('span', 'avatar-initial', Array.from(String(item.user || '?'))[0].toUpperCase()));
        overlay.avatar(item.userId).then(function (url) {
            if (!url) return;
            const img = el('img');
            img.alt = '';
            img.src = url;
            box.replaceChildren(img);
        });
        return box;
    }

    /** The name, typed letter by letter (the entry effect). */
    function typeName(node, text) {
        const letters = Array.from(text);
        let shown = 0;
        node.textContent = '';
        node.classList.add('typing-name');
        const timer = setInterval(function () {
            shown++;
            node.textContent = letters.slice(0, shown).join('');
            if (shown >= letters.length) {
                clearInterval(timer);
                node.classList.remove('typing-name');
            }
        }, Math.max(18, Math.min(45, 500 / Math.max(letters.length, 1))));
    }

    /** The last emote and how many messages in a row used it (the emote boxes option). */
    function countEmote(message) {
        const first = message.querySelector('img.emote');
        if (!first) {
            lastEmote = null;
            emoteStreak = 0;
            return;
        }

        emoteStreak = lastEmote === first.src ? emoteStreak + 1 : 1;
        lastEmote = first.src;
        if (!s().emote_box) return;

        const last = el('div', 'emoteBox last');
        const img = el('img');
        img.alt = '';
        img.src = lastEmote;
        last.append(img);
        const nodes = [last];

        if (emoteStreak > 1) {
            const streak = el('div', 'emoteBox streak');
            const copy = img.cloneNode();
            streak.append(copy, el('b', '', '×' + emoteStreak));
            nodes.push(streak);
        }

        emoteBox.replaceChildren.apply(emoteBox, nodes);
        emoteBox.hidden = false;
        emoteBox.classList.remove('bump');
        void emoteBox.offsetWidth;
        emoteBox.classList.add('bump');
    }

    /** Adds a message: kind is chat, highlight, reward or event (subs, bits, streaks). */
    function add(kind, item) {
        if (!overlay.settings || ignored(item.user) || duplicate(item.id)) return;

        if (s().typing && kind !== 'event') {
            typingChain = typingChain.then(function () { return showTyping(item.user); }).then(function () { show(kind, item); });
        } else {
            show(kind, item);
        }
    }

    /** "… is typing" for a moment, before a message (the typing option). */
    function showTyping(user) {
        return new Promise(function (resolve) {
            const row = el('div', 'chatTyping');
            row.append(el('span', 'typing-text', overlay.fill(s().text_typing, { user: user })), el('span', 'typing-dots'));
            container.append(row);
            setTimeout(function () { row.remove(); resolve(); }, TYPING_MS);
        });
    }

    function show(kind, item) {
        const settings = s();
        const classes = ['chatMessage'];
        if (kind === 'event') classes.push('gradient-bg');
        else if (kind !== 'chat') classes.push(kind);
        if (item.action) classes.push('action');
        if (item.first && settings.show_first) classes.push('first');
        if (kind === 'chat' && roleHighlighted(item.flags)) classes.push('role-highlight');
        if (settings.effects) classes.push('fx');

        const card = el('div', classes.join(' '));
        if (item.id) card.dataset.id = item.id;
        card.dataset.user = String(item.login || item.user || '').toLowerCase();

        if (settings.show_avatars) card.append(avatarNode(item));

        const body = el('div', 'body');
        const head = el('div', 'username');
        const badges = el('div', 'badges');
        if (settings.show_badges) {
            const ids = badgeIds(item);
            badges.dataset.ids = ids.join(',');
            badges.append.apply(badges, badgeNodes(ids));
        }
        const name = el('div', 'name', item.user);
        name.style.setProperty('--name-color', safeColor(item.color));
        head.append(badges, name);
        body.append(head);

        if (item.first && settings.show_first) body.append(el('div', 'first-tag', settings.text_first || ''));
        if (item.system) body.append(el('div', 'system-text', item.system));
        if (item.reply && settings.show_replies) {
            const reply = el('div', 'reply');
            reply.append(el('b', '', item.reply.user), document.createTextNode(': ' + item.reply.text));
            body.append(reply);
        }

        const message = el('div', 'message');
        message.dir = 'auto';
        if (item.gif) {
            const img = el('img', 'gif');
            img.alt = '';
            img.src = item.gif;
            message.append(img);
        }
        let text = String(item.message || '');
        if (item.reply && settings.show_replies) text = text.replace(new RegExp('^@' + item.reply.login + '\\s+', 'i'), '');
        if (!item.gif || text.trim() !== '') message.append(overlay.message(text, item.emotes, { mentions: true, cheer: !!item.bits }));

        const emotes = message.querySelectorAll('img.emote');
        if (settings.big_emotes && emotes.length && !item.gif && message.textContent.trim() === '') {
            card.classList.add('big-emotes', emotes.length === 1 ? 'one' : 'many');
        }
        emotes.forEach(function (img, i) { img.style.setProperty('--i', i); });

        if (item.gif || message.childNodes.length) body.append(message);
        card.append(body);
        container.append(card);

        if (settings.effects) typeName(name, String(item.user || ''));
        if (kind !== 'event') countEmote(message);

        while (container.querySelectorAll('.chatMessage').length > (settings.max_messages || 30)) container.querySelector('.chatMessage').remove();

        if (settings.hide_after > 0) {
            setTimeout(function () { leave(card); }, settings.hide_after * 1000);
        }

        if (settings.message_sound) overlay.playSound(settings.message_sound);
    }

    function leave(card) {
        if (!card.isConnected || card.classList.contains('leaving')) return;
        card.classList.add('leaving');
        setTimeout(function () { card.remove(); }, 650);
    }

    function systemText(template, data) { return overlay.fill(template, data); }

    /** What a chat line carries besides its text: id, reply, first message, /me, GIF, picture. */
    function details(c) {
        const extra = c.extra || {};
        const tags = extra.userState || {};
        const gif = String(tags.gifs || '').split('|')[2] || '';
        const replyLogin = String(tags['reply-parent-user-login'] || '');

        return {
            id: extra.id || tags.id || '',
            userId: extra.userId || tags['user-id'] || '',
            login: extra.username || tags.login || '',
            first: tags['first-msg'] === '1' || tags['first-msg'] === true,
            action: extra.messageType === 'action',
            gif: s().show_gifs !== false && /^https:\/\/[^\s"'<>]+$/.test(gif) ? gif : '',
            reply: replyLogin && /^[a-z0-9_]{1,25}$/i.test(replyLogin) ? {
                login: replyLogin,
                user: String(tags['reply-parent-display-name'] || replyLogin),
                text: String(tags['reply-parent-msg-body'] || '').slice(0, 90)
            } : null
        };
    }

    overlay.on('settings', function (settings) {
        const root = document.documentElement.style;
        root.setProperty('--chat-font-size', (settings.font_size || 22) + 'px');
        root.setProperty('--chat-emote-size', (settings.emote_size || 32) + 'px');
        root.setProperty('--chat-gif-max', (settings.gif_max || 300) + 'px');
        root.setProperty('--chat-card', settings.card_color || '#0f0f12');
        root.setProperty('--chat-text', settings.text_color || '#e0e0e0');
        root.setProperty('--chat-highlight', settings.highlight_color || '#ffd700');
        root.setProperty('--chat-reward', settings.reward_color || '#00e5ff');
        document.body.className = document.body.className.replace(/\b(theme|align)-[a-z_]+\b/g, '').trim();
        document.body.classList.add('theme-' + (settings.theme || 'cards'), 'align-' + (settings.align || 'left'));
        document.body.classList.remove('side-start', 'side-end');
        document.body.classList.add((settings.align === 'right') === (settings.direction === 'rtl') ? 'side-start' : 'side-end');
        document.body.classList.toggle('show-badges', !!settings.show_badges);
        document.body.classList.toggle('show-avatars', !!settings.show_avatars);
        document.body.classList.toggle('new-on-top', !!settings.new_on_top);
        container.dir = settings.direction === 'rtl' ? 'rtl' : 'ltr';
        emoteBox.dir = container.dir;
        if (!settings.emote_box) emoteBox.hidden = true;
        if (settings.show_badges) {
            overlay.badges().then(function (map) {
                badgeImages = map || {};
                container.querySelectorAll('.badges[data-ids]').forEach(function (box) {
                    box.replaceChildren.apply(box, badgeNodes(box.dataset.ids.split(',').filter(Boolean)));
                });
            });
        }

        if (settings.hide_known_bots !== false) overlay.knownBots().then(function (set) { bots = set; });
    });

    overlay.on('chat', function (c) {
        if (c.shared && s().shared_chat === false) return;
        const highlighted = c.flags && c.flags.highlighted;
        if (highlighted && s().show_highlights === false) return;
        add(highlighted ? 'highlight' : 'chat', Object.assign(details(c), {
            user: c.user, message: c.message, emotes: c.extra && c.extra.messageEmotes, color: c.extra && c.extra.userColor,
            flags: c.flags, badges: c.extra && c.extra.userBadges, system: highlighted ? s().text_highlight : ''
        }));
    });

    overlay.on('reward', function (c) {
        const settings = s();
        if (settings.show_rewards === false) return;
        if ((settings.rewards || []).length && settings.rewards.map(function (r) { return r.toLowerCase(); }).indexOf(String(c.reward).toLowerCase()) === -1) return;
        add('reward', Object.assign(details(c), {
            user: c.user, message: c.message, emotes: c.extra && c.extra.messageEmotes, color: c.extra && c.extra.userColor,
            badges: c.extra && c.extra.userBadges, system: systemText(settings.text_reward, { user: c.user, reward: c.reward, cost: c.cost })
        }));
    });

    overlay.on('sub', function (c) {
        if (s().show_subs === false) return;
        add('event', Object.assign(details(c), { user: c.user, message: c.message, emotes: c.extra && c.extra.messageEmotes, color: c.extra && c.extra.userColor, badges: c.extra && c.extra.userBadges, system: systemText(s().text_sub, { user: c.user }) }));
    });

    overlay.on('resub', function (c) {
        if (s().show_subs === false) return;
        add('event', Object.assign(details(c), {
            user: c.user, message: c.message, emotes: c.extra && c.extra.messageEmotes, color: c.extra && c.extra.userColor,
            badges: c.extra && c.extra.userBadges, system: systemText(s().text_resub, { user: c.user, months: c.months, streak: c.streak })
        }));
    });

    overlay.on('cheer', function (c) {
        if (s().show_cheers === false) return;
        add('event', Object.assign(details(c), { user: c.user, message: c.message, bits: c.bits, emotes: c.extra && c.extra.messageEmotes, color: c.extra && c.extra.userColor, flags: c.flags, badges: c.extra && c.extra.userBadges, system: systemText(s().text_cheer, { user: c.user, bits: c.bits }) }));
    });

    overlay.on('delete', function (d) {
        container.querySelectorAll('.chatMessage').forEach(function (card) {
            if ((d.id && card.dataset.id === d.id) || (d.user && card.dataset.user === d.user)) leave(card);
        });
    });

    /**
     * Watch streaks, which arrive only as raw chat lines (their emotes as
     * Twitch's raw tag, "25:0-4/1902:6-10", read by the same renderer as
     * the watch-streak alert).
     */
    function raw(event) {
        const tags = event.tags;
        const user = tags['display-name'] || tags.login;

        if (event.command === 'USERNOTICE' && tags['msg-param-category'] === 'watch-streak' && s().show_streaks !== false) {
            add('event', {
                id: tags.id || '', user: user, login: tags.login, userId: tags['user-id'], message: event.params[1] || '', emotes: tags.emotes || null,
                color: tags.color, flags: event.flags, badges: tags.badges, test: event.test,
                system: systemText(s().text_streak, { user: user, streak: tags['msg-param-value'] })
            });
        }
    }

    overlay.on('raw', raw);
    overlay.on('stop', function () {
        container.replaceChildren();
        emoteBox.replaceChildren();
        emoteBox.hidden = true;
        lastEmote = null;
        emoteStreak = 0;
    });

    overlay.on('test', function (payload) {
        const settings = s();
        const user = payload.user || 'StreamOrg';
        const sample = { user: user, message: 'Hello chat! Kappa', emotes: { 25: ['12-16'] }, color: '#9146ff', flags: { broadcaster: true }, badges: { broadcaster: '1', subscriber: '12' }, test: true };

        if (payload.event === 'highlight') add('highlight', Object.assign(sample, { system: settings.text_highlight }));
        else if (payload.event === 'reward') add('reward', Object.assign(sample, { system: systemText(settings.text_reward, { user: user, reward: (settings.rewards || [])[0] || 'Hydrate', cost: 500 }) }));
        else if (payload.event === 'sub') add('event', Object.assign(sample, { system: systemText(settings.text_resub, { user: user, months: 12, streak: 3 }) }));
        else if (payload.event === 'cheer') add('event', Object.assign(sample, { message: 'Cheer100 GG @streamorg', emotes: null, bits: 100, system: systemText(settings.text_cheer, { user: user, bits: 100 }) }));
        else if (payload.event === 'first') add('chat', Object.assign(sample, { user: 'NewViewer', color: '#2ec4b6', flags: {}, badges: {}, first: true, message: 'First time here, hi everyone!', emotes: null }));
        else if (payload.event === 'reply') add('chat', Object.assign(sample, { user: 'Viewer', color: '#ff6b6b', flags: {}, badges: {}, message: '@StreamOrg me too!', emotes: null, reply: { login: 'streamorg', user: user, text: 'Who else is having fun today?' } }));
        else if (payload.event === 'emotes') add('chat', Object.assign(sample, { message: 'Kappa', emotes: { 25: ['0-4'] } }));
        else if (payload.event === 'streak') {
            raw({
                command: 'USERNOTICE', test: true,
                tags: { 'display-name': user, login: String(user).toLowerCase(), color: sample.color, emotes: '25:12-16', badges: 'broadcaster/1,subscriber/12', 'msg-param-category': 'watch-streak', 'msg-param-value': '15' },
                params: ['#' + (overlay.channel || user), sample.message],
                flags: sample.flags
            });
        }
        else add('chat', sample);
    });
})();
