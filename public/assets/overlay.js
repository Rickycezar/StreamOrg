/**
 * StreamOrg overlay runtime, shared by every overlay type.
 *
 * Reads the overlay's key from the "#" of its link, asks StreamOrg for its
 * settings and signals, and checks again every few seconds: new settings
 * reach the type's script ("settings"), tests from the settings page fire
 * "test", and a new link reloads the page. The owner's own CSS (advanced
 * mode) comes with the settings. Inside the settings page's preview, the
 * parent page sends unsaved settings and tests directly, and answers
 * channel lookups. Sounds go through the shared SoundLib (sprite parts and
 * fades included), chat through the bundled ComfyJS; emotes are Twitch's
 * and the channel's BTTV, FFZ and 7TV ones (and their global sets).
 *
 * A type's script uses window.StreamOrgOverlay:
 *   on(event, fn)          "settings" (also called at once if known), "test",
 *                          "stop" (clear what is shown and waiting), and chat: "command", "chat", "reward", "sub",
 *                          "resub", "cheer", "raw", "delete" ({id} a message removed, or {user} all of
 *                          a chatter's, banned or timed out), "subgift", "mysterygift", "raid", and
 *                          "follow" (sent by StreamOrg's chat bot, which sees follows) (each with one object)
 *   playSound(sound)       a sound setting {url, start, duration, volume, fade_in, fade_out}
 *   chat(fn)               fn(user, command, message, flags, extra) for chat commands
 *   allowed(flags, roles)  whether a chatter has one of the roles
 *   fill(template, data)   "{user} chegou!" → text, never HTML
 *   rich(template, data)   the same, with *words* in <strong> (a DOM fragment)
 *   message(text, emotes, options)  a chat message as DOM nodes, emotes as images; options:
 *                          mentions (@name in <strong>), cheer (Cheer100 as a gem and 100)
 *   knownBots()            a Set of known bot logins (Twitch Insights), once
 *   lookup(login)          a channel's details for a shoutout, or null
 *   badges()               Twitch's chat badge images, {"set/version": url}, once
 *   avatar(id)             a chatter's profile picture address by Twitch id (a promise,
 *                          null when unknown); asked in batches, remembered
 *   viewers()              the channel's live viewer count, {live, viewers} (a promise)
 *   speak(text, options)   reads text aloud, after what is being read (a promise when done);
 *                          options: provider ("browser"), lang, volume (0-1), rate; stop() ends it
 *
 * The settings' theme (a type's look) is set on <body data-theme>.
 */
(function () {
    'use strict';

    const body = document.body;
    const notice = document.getElementById('overlay-notice');
    const customCss = document.getElementById('overlay-custom-css');
    const key = decodeURIComponent((window.location.hash || '').slice(1));
    const listeners = {};
    const sound = new SoundLib('');
    const inPreview = window.parent !== window;
    const thirdParty = {};
    const lookups = {};
    const speakers = {};
    const avatarCache = {};
    const CHAT_EVENTS = ['command', 'chat', 'reward', 'sub', 'resub', 'cheer', 'raw', 'delete', 'subgift', 'mysterygift', 'raid'];
    const speech = { queue: Promise.resolve(), current: null };

    let avatarQueue = [];
    let avatarTimer = null;

    let version = 0;
    let since = -1;
    let timer = null;
    let chatStarted = false;
    let emotesFor = null;
    let badgeMap = null;
    let badgeWaiter = null;
    let bots = null;
    let lookupSeq = 0;

    const say = function (text) {
        notice.textContent = text || '';
        notice.hidden = !text;
    };

    const overlay = window.StreamOrgOverlay = {
        type: body.dataset.type,
        settings: null,
        channel: null,
        channelId: null,
        preview: inPreview,
        sound: sound,

        on: function (event, fn) {
            (listeners[event] = listeners[event] || []).push(fn);
            if (event === 'settings' && overlay.settings) fn(overlay.settings);
            if (CHAT_EVENTS.indexOf(event) !== -1) startChat();
        },

        emit: function (event, data) {
            (listeners[event] || []).forEach(function (fn) {
                try { fn(data); } catch (e) { console.error(e); }
            });
        },

        soundName: function (ref) {
            return ref.url + '#' + (ref.start || 0) + '+' + (ref.duration || '');
        },

        playSound: function (ref) {
            if (!ref || !ref.url) return null;
            const name = overlay.soundName(ref);
            if (!sound.has(name)) preloadOne(ref);
            return sound.play(name, { volume: ref.volume ?? 1, fadeIn: ref.fade_in || 0, fadeOut: ref.fade_out || 0 });
        },

        allowed: function (flags, roles) {
            roles = roles || [];
            flags = flags || {};
            if (roles.indexOf('everyone') !== -1) return true;
            if (flags.broadcaster && roles.indexOf('broadcaster') !== -1) return true;
            if (flags.mod && roles.indexOf('mod') !== -1) return true;
            if (flags.vip && roles.indexOf('vip') !== -1) return true;
            if ((flags.subscriber || flags.founder) && roles.indexOf('subscriber') !== -1) return true;
            return !!flags.broadcaster;
        },

        fill: function (template, data) {
            return String(template || '').replace(/\{(\w+)\}/g, function (whole, name) {
                return data && data[name] !== undefined && data[name] !== null ? String(data[name]) : whole;
            });
        },

        rich: function (template, data) {
            const fragment = document.createDocumentFragment();
            overlay.fill(template, data).split('*').forEach(function (part, i) {
                if (part === '') return;
                if (i % 2) {
                    const strong = document.createElement('strong');
                    strong.textContent = part;
                    fragment.append(strong);
                } else {
                    fragment.append(document.createTextNode(part));
                }
            });
            return fragment;
        },

        message: function (text, emotes, options) {
            return renderMessage(String(text || ''), emotes, options || {});
        },

        viewers: function () {
            if (inPreview || !key) return Promise.resolve({ live: true, viewers: 1234 });
            return fetch(body.dataset.viewersUrl, { method: 'POST', body: new URLSearchParams({ k: key }), cache: 'no-store' })
                .then(function (r) { return r.ok ? r.json() : {}; })
                .then(function (data) { return { live: !!data.live, viewers: typeof data.viewers === 'number' ? data.viewers : null }; })
                .catch(function () { return { live: false, viewers: null }; });
        },

        speak: function (text, options) {
            text = String(text || '').trim();
            options = options || {};
            const provider = SPEECH[options.provider || 'browser'];
            if (!text || !provider) return Promise.resolve();
            speech.queue = speech.queue.then(function () { return provider(text, options); }).catch(function () {});
            return speech.queue;
        },

        avatar: function (id) {
            id = String(id || '');
            if (!/^[0-9]{1,20}$/.test(id) || inPreview || !key) return Promise.resolve(null);
            if (!avatarCache[id]) {
                avatarCache[id] = new Promise(function (resolve) { avatarQueue.push({ id: id, resolve: resolve }); });
                clearTimeout(avatarTimer);
                avatarTimer = setTimeout(askAvatars, avatarQueue.length >= 100 ? 0 : 400);
            }
            return avatarCache[id];
        },

        knownBots: function () {
            if (!bots) {
                bots = fetch('https://api.twitchinsights.net/v1/bots/all')
                    .then(function (r) { return r.ok ? r.json() : { bots: [] }; })
                    .then(function (data) {
                        return new Set((data.bots || []).map(function (bot) {
                            return String(Array.isArray(bot) ? bot[0] : (bot.name || bot[0] || '')).toLowerCase();
                        }));
                    })
                    .catch(function () { return new Set(); });
            }
            return bots;
        },

        lookup: function (login) {
            login = String(login || '').replace(/^@/, '').trim().toLowerCase();
            if (!/^[a-z0-9_]{1,25}$/.test(login)) return Promise.resolve(null);

            if (inPreview) {
                return new Promise(function (resolve) {
                    const id = ++lookupSeq;
                    lookups[id] = resolve;
                    window.parent.postMessage({ type: 'streamorg-preview-lookup', id: id, login: login }, '*');
                    setTimeout(function () { if (lookups[id]) { delete lookups[id]; resolve(null); } }, 8000);
                });
            }

            return fetch(body.dataset.lookupUrl, { method: 'POST', body: new URLSearchParams({ k: key, login: login }), cache: 'no-store' })
                .then(function (r) { return r.ok ? r.json() : { channel: null }; })
                .then(function (data) { return data.channel || null; })
                .catch(function () { return null; });
        },

        chat: function (fn) {
            overlay.on('command', function (c) { fn(c.user, c.command, c.message, c.flags, c.extra); });
        },

        badges: function () {
            if (badgeMap) return badgeMap;

            if (inPreview) {
                badgeMap = new Promise(function (resolve) {
                    badgeWaiter = resolve;
                    window.parent.postMessage({ type: 'streamorg-preview-badges' }, '*');
                    setTimeout(function () { if (badgeWaiter) { badgeWaiter({}); badgeWaiter = null; } }, 8000);
                });
                return badgeMap;
            }

            badgeMap = fetch(body.dataset.badgesUrl, { method: 'POST', body: new URLSearchParams({ k: key }), cache: 'no-store' })
                .then(function (r) { return r.ok ? r.json() : {}; })
                .then(function (data) { return data.badges && typeof data.badges === 'object' ? data.badges : {}; })
                .catch(function () { return {}; });
            return badgeMap;
        }
    };

    /** Plays a reading's audio at the options' volume; resolves when it ends (or cannot play). */
    function playSpeech(blob, options) {
        return new Promise(function (resolve) {
            const src = URL.createObjectURL(blob);
            const audio = new Audio(src);
            const done = function () { if (speech.current === audio) speech.current = null; URL.revokeObjectURL(src); resolve(); };
            audio.volume = Math.max(0, Math.min(1, options.volume ?? 1));
            audio.onended = audio.onerror = done;
            speech.current = audio;
            audio.play().catch(done);
            setTimeout(function () { if (speech.current === audio) { audio.pause(); done(); } }, 60000);
        });
    }

    /**
     * Voices that read text aloud, by name; each takes the text and the
     * options and resolves when it is done (or could not speak).
     * "streamorg" is StreamOrg's voice, read on the server (in the preview,
     * the settings page plays it); without it, the browser's. "browser" is
     * the browser's own speech (in OBS it depends on the voices the
     * computer has).
     */
    const SPEECH = {
        streamorg: function (text, options) {
            const lang = options.lang || document.documentElement.lang || '';
            const ask = { text: text, voice: options.voice || '', lang: lang, rate: String(options.rate ?? 1) };

            if (inPreview) {
                return new Promise(function (resolve) {
                    const id = ++lookupSeq;
                    speakers[id] = resolve;
                    window.parent.postMessage(Object.assign({ type: 'streamorg-preview-speech', id: id, volume: options.volume ?? 1 }, ask), '*');
                    setTimeout(function () { if (speakers[id]) { delete speakers[id]; resolve(true); } }, 60000);
                }).then(function (spoken) { return spoken ? null : SPEECH.browser(text, options); });
            }
            if (!key || !body.dataset.speechUrl) return SPEECH.browser(text, options);

            return fetch(body.dataset.speechUrl, { method: 'POST', body: new URLSearchParams(Object.assign({ k: key }, ask)), cache: 'no-store' })
                .then(function (r) { return r.ok ? r.blob() : null; })
                .catch(function () { return null; })
                .then(function (blob) { return blob && blob.size ? playSpeech(blob, options) : SPEECH.browser(text, options); });
        },

        browser: function (text, options) {
            return new Promise(function (resolve) {
                const synth = window.speechSynthesis;
                if (!synth || typeof SpeechSynthesisUtterance === 'undefined') { resolve(); return; }

                const say = new SpeechSynthesisUtterance(text);
                const lang = options.lang || document.documentElement.lang || 'pt-BR';
                const voices = synth.getVoices();
                const voice = voices.find(function (v) { return v.lang === lang; }) || voices.find(function (v) { return v.lang.slice(0, 2) === lang.slice(0, 2); });
                if (voice) say.voice = voice;
                say.lang = lang;
                say.volume = Math.max(0, Math.min(1, options.volume ?? 1));
                say.rate = Math.max(0.5, Math.min(2, options.rate ?? 1));
                say.onend = say.onerror = function () { speech.current = null; resolve(); };
                speech.current = say;
                synth.speak(say);
                setTimeout(function () { if (speech.current === say) { synth.cancel(); speech.current = null; resolve(); } }, 30000);
            });
        }
    };

    /** Asks StreamOrg for the waiting chatters' pictures, at most 100 at a time. */
    function askAvatars() {
        const batch = avatarQueue.splice(0, 100);
        if (!batch.length) return;
        if (avatarQueue.length) avatarTimer = setTimeout(askAvatars, 400);

        const form = new URLSearchParams({ k: key });
        batch.forEach(function (item) { form.append('ids[]', item.id); });

        fetch(body.dataset.avatarsUrl, { method: 'POST', body: form, cache: 'no-store' })
            .then(function (r) { return r.ok ? r.json() : {}; })
            .catch(function () { return {}; })
            .then(function (data) {
                const found = data && data.avatars && typeof data.avatars === 'object' ? data.avatars : {};
                batch.forEach(function (item) {
                    const url = found[item.id];
                    item.resolve(typeof url === 'string' && /^https:\/\/[^\s"'<>]+$/.test(url) ? url : null);
                });
            });
    }

    /** The settings page's "Interrupt": sounds stop, and each type clears what it shows and what waits. */
    function stopAll() {
        sound.stop();
        if (window.speechSynthesis) window.speechSynthesis.cancel();
        if (speech.current && typeof speech.current.pause === 'function') speech.current.pause();
        speech.current = null;
        speech.queue = Promise.resolve();
        if (inPreview) window.parent.postMessage({ type: 'streamorg-preview-speech-stop' }, '*');
        overlay.emit('stop');
    }

    function preloadOne(ref) {
        sound.preload([{ name: overlay.soundName(ref), fileName: ref.url, start: ref.start || 0, duration: ref.duration || null, volume: ref.volume ?? 1, fadeIn: ref.fade_in || 0, fadeOut: ref.fade_out || 0 }]);
    }

    /** Twitch emote positions, as ComfyJS gives them ({id: ["0-4"]}) or as a raw tag ("25:0-4,12-16/1902:6-10"). */
    function emotePositions(emotes) {
        const out = [];
        if (!emotes) return out;

        if (typeof emotes === 'string') {
            emotes.split('/').forEach(function (part) {
                const pieces = part.split(':');
                (pieces[1] || '').split(',').forEach(function (range) {
                    const ends = range.split('-').map(Number);
                    if (pieces[0] && !isNaN(ends[0]) && !isNaN(ends[1])) out.push({ id: pieces[0], start: ends[0], end: ends[1] });
                });
            });
        } else {
            Object.keys(emotes).forEach(function (id) {
                (Array.isArray(emotes[id]) ? emotes[id] : []).forEach(function (range) {
                    const ends = String(range).split('-').map(Number);
                    out.push({ id: id, start: ends[0], end: ends[1] });
                });
            });
        }

        return out.sort(function (a, b) { return a.start - b.start; });
    }

    function emoteImage(src, alt) {
        const img = document.createElement('img');
        img.className = 'emote';
        img.alt = alt;
        img.src = src;
        return img;
    }

    /** A cheer's "Cheer100" (any cheermote): a gem and the amount. */
    function cheerNode(amount) {
        const span = document.createElement('span');
        span.className = 'cheer';
        span.innerHTML = '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M7 3h10l4 6-9 12L3 9z" fill="currentColor"/><path d="M3 9h18M8 3l4 18 4-18" fill="none" stroke="rgba(0,0,0,.25)" stroke-width="1.2"/></svg>';
        span.append(document.createTextNode(amount));
        return span;
    }

    function renderMessage(text, emotes, options) {
        const fragment = document.createDocumentFragment();
        const chars = Array.from(text);
        let at = 0;

        const words = function (piece) {
            piece.split(/(\s+)/).forEach(function (word) {
                if (thirdParty[word]) {
                    fragment.append(emoteImage(thirdParty[word], word));
                } else if (options.cheer && /^[A-Za-z]+\d+$/.test(word) && /\d+$/.exec(word)[0] !== word) {
                    fragment.append(cheerNode(/\d+$/.exec(word)[0]));
                } else if (options.mentions && /^@[A-Za-z0-9_]{2,25}[.,!?:;]*$/.test(word)) {
                    const strong = document.createElement('strong');
                    strong.className = 'mention';
                    strong.textContent = word;
                    fragment.append(strong);
                } else if (word) {
                    fragment.append(document.createTextNode(word));
                }
            });
        };

        emotePositions(emotes).forEach(function (emote) {
            if (emote.start < at || !/^[\w-]+$/.test(emote.id)) return;
            words(chars.slice(at, emote.start).join(''));
            fragment.append(emoteImage('https://static-cdn.jtvnw.net/emoticons/v2/' + emote.id + '/default/dark/2.0', chars.slice(emote.start, emote.end + 1).join('')));
            at = emote.end + 1;
        });

        words(chars.slice(at).join(''));
        return fragment;
    }

    function getJson(url) {
        return fetch(url).then(function (r) { return r.ok ? r.json() : null; }).catch(function () { return null; });
    }

    /**
     * The channel's (and the global) BTTV, FFZ and 7TV emotes: their codes
     * and image addresses. A channel's own emote wins over a global one of
     * the same code; among providers, 7TV, then FFZ, then BTTV.
     */
    function loadEmotes(channelId) {
        if (body.dataset.emotes !== '1' || emotesFor === (channelId || '')) return;
        emotesFor = channelId || '';

        const safe = function (url) { return /^https:\/\/[^\s"'<>]+$/.test(url) ? url : null; };
        const put = function (code, url) { if (code && safe(url)) thirdParty[code] = url; };
        const bttvList = function (list) { (list || []).forEach(function (e) { if (e && e.code && /^[\w-]+$/.test(e.id)) put(e.code, 'https://cdn.betterttv.net/emote/' + e.id + '/2x'); }); };
        const ffzSets = function (data) {
            Object.values((data && data.sets) || {}).forEach(function (set) {
                (set.emoticons || []).forEach(function (e) { const urls = e.urls || {}; put(e.name, urls['2'] || urls['1']); });
            });
        };
        const sevenList = function (list) {
            (list || []).forEach(function (e) {
                const host = e && e.data && e.data.host;
                if (e && e.name && host && /^\/\/cdn\.7tv\.app\//.test(host.url)) put(e.name, 'https:' + host.url + '/2x.webp');
            });
        };

        const global = Promise.all([
            getJson('https://api.betterttv.net/3/cached/emotes/global').then(bttvList),
            getJson('https://api.frankerfacez.com/v1/set/global').then(ffzSets),
            getJson('https://7tv.io/v3/emote-sets/global').then(function (d) { sevenList(d && d.emotes); })
        ]);

        if (!channelId) return;

        global.then(function () {
            getJson('https://api.betterttv.net/3/cached/users/twitch/' + encodeURIComponent(channelId)).then(function (d) { if (d) { bttvList(d.channelEmotes); bttvList(d.sharedEmotes); } });
            getJson('https://api.frankerfacez.com/v1/room/id/' + encodeURIComponent(channelId)).then(ffzSets);
            getJson('https://7tv.io/v3/users/twitch/' + encodeURIComponent(channelId)).then(function (d) { sevenList(d && d.emote_set && d.emote_set.emotes); });
        });
    }

    /**
     * A chatter's roles from a raw chat line's tags. Twitch sends badges as
     * "set/version,..." text, but a chatter with none comes as true (an empty
     * tag) and a parsed line as an object, so each is read as a list of sets.
     */
    function flagsFromTags(tags) {
        const raw = tags.badges;
        let sets = [];

        if (typeof raw === 'string') {
            sets = raw.split(',').map(function (id) { return id.split('/')[0]; });
        } else if (raw && typeof raw === 'object') {
            sets = Object.keys(raw);
        }

        return {
            broadcaster: sets.indexOf('broadcaster') !== -1,
            mod: tags.mod === '1' || tags.mod === true || sets.indexOf('moderator') !== -1,
            vip: sets.indexOf('vip') !== -1,
            subscriber: sets.indexOf('subscriber') !== -1 || sets.indexOf('founder') !== -1
        };
    }

    /**
     * Whether a chat event came from another channel of a shared chat
     * session (Twitch's "Shared Chat"): its source room is not this one.
     */
    function fromSharedChat(extra) {
        const tags = (extra && extra.userState) || {};
        const source = tags['source-room-id'];
        return Boolean(source) && String(source) !== String(tags['room-id'] || (extra && extra.roomId) || '');
    }

    function startChat() {
        if (chatStarted || !overlay.channel || !window.ComfyJS || inPreview) return;
        chatStarted = true;

        const C = window.ComfyJS;
        const own = function (extra, fn) { if (!fromSharedChat(extra)) fn(); };
        C.onCommand = function (user, command, message, flags, extra) { own(extra, function () { overlay.emit('command', { user: user, command: command, message: message, flags: flags, extra: extra }); }); };
        C.onChat = function (user, message, flags, self, extra) { overlay.emit('chat', { user: user, message: message, flags: flags, extra: extra, shared: fromSharedChat(extra) }); };
        C.onReward = function (user, reward, cost, message, extra) { own(extra, function () { overlay.emit('reward', { user: user, reward: reward, cost: cost, message: message, extra: extra }); }); };
        C.onSub = function (user, message, subTierInfo, extra) { own(extra, function () { overlay.emit('sub', { user: user, message: message, tier: subTierInfo, extra: extra }); }); };
        C.onResub = function (user, message, streakMonths, cumulativeMonths, subTierInfo, extra) {
            own(extra, function () { overlay.emit('resub', { user: user, message: message, streak: streakMonths, months: cumulativeMonths, tier: subTierInfo, extra: extra }); });
        };
        C.onCheer = function (user, message, bits, flags, extra) { own(extra, function () { overlay.emit('cheer', { user: user, message: message, bits: bits, flags: flags, extra: extra }); }); };
        C.onSubGift = function (user, streak, recipient, senderCount, tier, extra) {
            own(extra, function () { overlay.emit('subgift', { user: user, recipient: recipient, total: senderCount, tier: tier, extra: extra, community: !!(extra && extra.userState && extra.userState['msg-param-community-gift-id']) }); });
        };
        C.onSubMysteryGift = function (user, count, senderCount, tier, extra) { own(extra, function () { overlay.emit('mysterygift', { user: user, count: count, total: senderCount, tier: tier, extra: extra }); }); };
        C.onRaid = function (user, viewers, extra) { own(extra, function () { overlay.emit('raid', { user: user, viewers: viewers, extra: extra }); }); };
        C.onMessageDeleted = function (id) { overlay.emit('delete', { id: String(id || '') }); };
        C.onBan = function (user) { overlay.emit('delete', { user: String(user || '').toLowerCase() }); };
        C.onTimeout = function (user) { overlay.emit('delete', { user: String(user || '').toLowerCase() }); };
        C.Init(overlay.channel);

        const client = C.GetClient && C.GetClient();
        if (client && client.on) {
            client.on('raw_message', function (clone, data) {
                if (!data || !data.tags) return;
                overlay.emit('raw', { command: data.command, tags: data.tags, params: data.params || [], flags: flagsFromTags(data.tags) });
            });
        }
    }

    function preloadSounds(value) {
        if (!value || typeof value !== 'object') return;
        if (value.url && 'start' in value) {
            if (!sound.has(overlay.soundName(value))) preloadOne(value);
            return;
        }
        Object.keys(value).forEach(function (name) { preloadSounds(value[name]); });
    }

    function apply(settings, css) {
        overlay.settings = settings;
        body.dataset.theme = typeof settings.theme === 'string' && /^[a-z_]{1,20}$/.test(settings.theme) ? settings.theme : '';
        if (typeof css === 'string') customCss.textContent = css;
        preloadSounds(settings);
        overlay.emit('settings', settings);
    }

    function schedule(seconds) {
        clearTimeout(timer);
        timer = setTimeout(poll, Math.max(2, seconds || 5) * 1000);
    }

    async function poll() {
        let state;

        try {
            const response = await fetch(body.dataset.stateUrl, {
                method: 'POST',
                body: new URLSearchParams({ k: key, v: String(version), since: String(since) }),
                cache: 'no-store'
            });

            if (response.status === 404) {
                say(body.dataset.unknownKey);
                return;
            }

            state = await response.json();
        } catch (e) {
            schedule(10);
            return;
        }

        if (state.state === 'off') {
            body.classList.add('is-off');
            version = 0;
            schedule(state.poll);
            return;
        }

        body.classList.remove('is-off');
        say('');
        overlay.channel = state.channel || null;
        overlay.channelId = state.channel_id || null;
        loadEmotes(overlay.channelId);

        if (state.settings) {
            version = state.version;
            apply(state.settings, state.css);
        }

        since = state.since;
        (state.signals || []).forEach(function (signal) {
            if (signal.kind === 'test') overlay.emit('test', signal.payload || {});
            if (signal.kind === 'stop') stopAll();
            if (signal.kind === 'event' && signal.payload && /^[a-z]{2,20}$/.test(signal.payload.event || '')) overlay.emit(signal.payload.event, signal.payload);
            if (signal.kind === 'reload') window.location.reload();
        });

        if (Object.keys(listeners).some(function (e) { return CHAT_EVENTS.indexOf(e) !== -1; })) startChat();
        schedule(state.poll);
    }

    window.addEventListener('message', function (event) {
        if (!inPreview || event.source !== window.parent || !event.data || typeof event.data !== 'object') return;
        const data = event.data;

        if (data.type === 'streamorg-preview-settings' && data.settings) {
            overlay.channel = data.channel || null;
            overlay.channelId = data.channel_id || null;
            loadEmotes(overlay.channelId);
            apply(data.settings, data.css || '');
        }
        if (data.type === 'streamorg-preview-test') overlay.emit('test', data.payload || {});
        if (data.type === 'streamorg-preview-stop') stopAll();
        if (data.type === 'streamorg-preview-badges-result' && badgeWaiter) {
            badgeWaiter(data.badges && typeof data.badges === 'object' ? data.badges : {});
            badgeWaiter = null;
        }
        if (data.type === 'streamorg-preview-speech-done' && speakers[data.id]) {
            speakers[data.id](data.spoken !== false);
            delete speakers[data.id];
        }
        if (data.type === 'streamorg-preview-lookup-result' && lookups[data.id]) {
            lookups[data.id](data.channel || null);
            delete lookups[data.id];
        }
    });

    if (!key) {
        if (!inPreview) say(body.dataset.missingKey);
        return;
    }

    if (document.readyState === 'loading') window.addEventListener('DOMContentLoaded', poll);
    else poll();
})();
