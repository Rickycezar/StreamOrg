/**
 * The bot against a fake Twitch: subscribing per channel and telling the
 * kinds of access apart, answering through the chat API, cooldowns, and
 * nothing about viewers in the activity log.
 */
import { test } from 'node:test';
import assert from 'node:assert/strict';
import { EventEmitter } from 'node:events';
import { clipTitle } from '../src/clips.js';
import { Bot, badgesOf, withVersion } from '../src/bot.js';

class FakeSocket extends EventEmitter {
    constructor() { super(); this.stopped = true; this.connected = false; }
    start() { this.stopped = false; this.connected = true; }
    stop() { this.stopped = true; this.connected = false; }
}

/** Answers Helix calls from a table; records every call. */
function fakeHelix(overrides = {}) {
    const calls = [];
    const routes = {
        'GET eventsub/conduits': () => ({ status: 200, data: { data: [] } }),
        'POST eventsub/conduits': () => ({ status: 200, data: { data: [{ id: 'conduit-1', shard_count: 1 }] } }),
        'PATCH eventsub/conduits/shards': () => ({ status: 202, data: { data: [{ id: '0' }], errors: [] } }),
        'GET eventsub/subscriptions': () => ({ status: 200, data: { data: [], pagination: {} } }),
        'POST eventsub/subscriptions': ({ body }) => body.condition.broadcaster_user_id === '300'
            ? { status: 403, data: { message: 'subscription missing proper authorization' } }
            : { status: 202, data: { data: [{ id: 'sub-' + body.condition.broadcaster_user_id }] } },
        'DELETE eventsub/subscriptions': () => ({ status: 204, data: null }),
        'POST chat/messages': () => ({ status: 200, data: { data: [{ message_id: 'x', is_sent: true }] } }),
        'GET streams': () => ({ status: 200, data: { data: [] } }),
        ...overrides,
    };

    return {
        calls,
        app: async (method, path, options = {}) => {
            calls.push({ method, path, ...options });
            return (routes[`${method} ${path}`] || (() => ({ status: 404, data: null })))(options);
        },
        user: async () => ({ status: 403, data: null }),
    };
}

function fakeStore(replies = { enabled: true, typesOff: [], rows: [] }) {
    const logs = [];
    const access = {};
    const sentTimers = [];
    const events = [];
    const outbox = [];
    let conduit = null;
    return {
        logs,
        access,
        events,
        outbox,
        recordEvent: async (userId, event) => { events.push({ userId, ...event }); },
        rememberFollower: async () => {},
        takeOutbox: async () => outbox.splice(0),
        prizePageUrls: async () => ({ en: 'https://streamorg.com/giveaway', 'pt-BR': 'https://streamorg.com.br/giveaway' }),
        ready: async () => true,
        account: async () => ({ enabled: true, prefix: '!', login: 'streamorg', userId: '999', accessToken: 't', refreshToken: 'r', expiresAt: Date.now() + 3_600_000, conduitId: conduit }),
        saveConduit: async (id) => { conduit = id; },
        twitchApp: async () => ({ clientId: 'id', clientSecret: 'secret' }),
        commands: async () => [
            { userId: null, code: 'heartbeat', trigger: 'heartbeat', response: '💓 @{user} in {channel}', enabled: true, permission: 'everyone', cooldown: 30 },
            { userId: null, locale: 'pt-BR', code: 'heartbeat', trigger: 'batida', response: '💓 Oi @{user}', enabled: true, permission: 'everyone', cooldown: 30 },
            { userId: 9, code: 'heartbeat', trigger: 'ping', response: 'pong {user}', enabled: true, permission: 'moderator', cooldown: 0 },
            { userId: null, code: 'giveaway', trigger: 'giveaway', response: '@{user} open: {list}', enabled: true, permission: 'everyone', cooldown: 0, messages: { none: '@{user} no giveaway now' } },
        ],
        channels: async () => [
            { userId: 5, login: 'museu_do_cass', twitchId: '100', scopes: ['channel:bot'], access: 'unknown', checkedAt: 0 },
            { userId: 9, login: 'hoku_xx', twitchId: '200', scopes: [], access: 'unknown', checkedAt: 0 },
            { userId: 7, login: 'nobody', twitchId: '300', scopes: [], access: 'unknown', checkedAt: 0 },
            { userId: 11, login: 'canal_br', twitchId: '400', scopes: ['channel:bot', 'moderator:read:followers'], access: 'unknown', checkedAt: 0, locale: 'pt-BR', timezone: 'Nowhere/Invalid' },
        ],
        customCommands: async () => [
            { userId: 5, code: 'custom', trigger: 'so', response: 'Go follow @{target}!', enabled: true, permission: 'moderator', cooldown: 0 },
            { userId: 5, code: 'custom', trigger: 'discord', response: 'Discord: example.gg', enabled: true, permission: 'everyone', cooldown: 30 },
        ],
        overlayReplies: async () => replies,
        timers: async () => [{ id: 1, userId: 5, message: 'Welcome to {channel}!', intervalMs: 10 * 60_000, minMessages: 2, lastSentAt: 0 }],
        timerSent: async (id) => { sentTimers.push(id); },
        sentTimers,
        setAccess: async (userId, value) => { access[userId] = value; },
        report: async () => {},
        log: async (userId, level, message) => { logs.push({ userId, level, message }); },
        prune: async () => {},
    };
}

const offline = async () => ({ ok: true, status: 200, json: async () => ({ login: 'streamorg', user_id: '999', expires_in: 3600 }) });

async function started(overrides, replies) {
    const store = fakeStore(replies);
    const helix = fakeHelix(overrides);
    const bot = new Bot({ store, config: { pollSeconds: 60, version: 'test' }, SocketImpl: FakeSocket, helix, fetchImpl: offline, sendGapMs: 0 });
    await bot.load();
    await bot.attach('session-1');
    return { bot, store, helix };
}

const chat = (broadcaster, text, badges = [], name = 'Viewer', id = 'u1') => ({
    broadcaster_user_id: broadcaster,
    chatter_user_id: id,
    chatter_user_login: name.toLowerCase(),
    chatter_user_name: name,
    message_id: 'm-' + Math.random(),
    message: { text },
    badges,
});

test('subscribes per channel and tells permission, moderator and none apart', async () => {
    const { bot, store, helix } = await started();

    const shard = helix.calls.find((c) => c.path === 'eventsub/conduits/shards');
    assert.equal(shard.body.shards[0].transport.session_id, 'session-1');
    assert.deepEqual(store.access, { 5: 'permission', 9: 'moderator', 7: 'none', 11: 'permission' });
    assert.equal(bot.state, 'connected');
    assert.match(bot.detail, /reading 3 of 4/);
    assert.ok(store.logs.some((l) => l.userId === 7 && l.level === 'warn'));
});

test('answers the default command through the chat API, then waits out its cooldown', async () => {
    const { bot, store, helix } = await started();

    await bot.onChat(chat('100', '!heartbeat'));
    await bot.onChat(chat('100', '!heartbeat', [], 'Other', 'u2'));
    await bot.onChat(chat('100', '!heartbeat', [{ set_id: 'moderator', id: '1' }], 'Mod', 'u3'));
    await bot.onChat(chat('100', '!heartbeat', [], 'streamorg', '999'));

    const sent = helix.calls.filter((c) => c.path === 'chat/messages').map((c) => c.body);
    assert.deepEqual(sent.map((b) => b.message), ['💓 @Viewer in museu_do_cass', '💓 @Mod in museu_do_cass · vtest']);
    assert.equal(sent[0].sender_id, '999');
    assert.equal(sent[0].broadcaster_id, '100');
    assert.ok(sent[0].reply_parent_message_id);
    assert.ok(store.logs.every((l) => !/Viewer|Mod|Other/.test(l.message)));
});

test('a streamer\'s own version applies in their channel only', async () => {
    const { bot, helix } = await started();

    await bot.onChat(chat('200', '!heartbeat'));
    await bot.onChat(chat('200', '!ping'));
    await bot.onChat(chat('200', '!ping', [{ set_id: 'broadcaster', id: '1' }], 'Hoku'));

    assert.deepEqual(helix.calls.filter((c) => c.path === 'chat/messages').map((c) => c.body.message), ['pong Hoku · vtest'], 'Even a streamer\'s own wording keeps the version.');
});

test('a refused reply is logged, not retried', async () => {
    const { bot, store } = await started({
        'POST chat/messages': () => ({ status: 200, data: { data: [{ is_sent: false, drop_reason: { message: 'slow mode' } }] } }),
    });

    await bot.onChat(chat('100', '!heartbeat'));

    assert.ok(store.logs.some((l) => /slow mode/.test(l.message)));
});

test('a revoked subscription marks the channel as without access', async () => {
    const { bot, store } = await started();

    bot.socket.emit('revocation', { status: 'authorization_revoked', condition: { broadcaster_user_id: '100' } });
    await new Promise((r) => setImmediate(r));

    assert.equal(store.access[5], 'none');
    assert.ok(!bot.subscriptions.has('100'));
});

test('stays out of chat while switched off', async () => {
    const store = { ...fakeStore(), account: async () => ({ enabled: false, prefix: '!', login: 'streamorg', userId: '999', accessToken: 't' }) };
    const bot = new Bot({ store, config: { pollSeconds: 60, version: 'test' }, SocketImpl: FakeSocket, helix: fakeHelix(), fetchImpl: offline });
    await bot.load();

    assert.equal(bot.state, 'idle');
    assert.equal(bot.detail, 'Switched off');
    assert.ok(bot.socket.stopped);
});

test('badges from EventSub become a lookup', () => {
    assert.deepEqual(badgesOf({ badges: [{ set_id: 'subscriber', id: '12' }, { set_id: 'vip', id: '1' }] }), { subscriber: '12', vip: '1' });
});

test('custom commands answer with {target}, within their own permission and cooldown', async () => {
    const { bot, helix } = await started();
    const mod = [{ set_id: 'moderator', id: '1' }];

    await bot.onChat(chat('100', '!so @Hoku_xx great stream', mod, 'Mod', 'u3'));
    await bot.onChat(chat('100', '!so', mod, 'Mod', 'u3'));
    await bot.onChat(chat('100', '!so @someone'));
    await bot.onChat(chat('100', '!discord'));
    await bot.onChat(chat('100', '!discord', [], 'Other', 'u2'));
    await bot.onChat(chat('200', '!discord'));

    assert.deepEqual(helix.calls.filter((c) => c.path === 'chat/messages').map((c) => c.body.message),
        ['Go follow @Hoku_xx!', 'Go follow @Mod!', 'Discord: example.gg']);
});

test('a space after the prefix does not turn the command into its own parameter', async () => {
    const { bot, helix } = await started();
    const mod = [{ set_id: 'moderator', id: '1' }];
    const titles = [];
    bot.clip = async (channel, command, user, text) => { titles.push(clipTitle(text)); };

    await bot.onChat(chat('100', '! so', mod, 'Mod', 'u3'));
    await bot.onChat(chat('100', '!  so @Hoku_xx great stream', mod, 'Mod', 'u3'));

    assert.deepEqual(helix.calls.filter((c) => c.path === 'chat/messages').map((c) => c.body.message),
        ['Go follow @Mod!', 'Go follow @Hoku_xx!']);

    bot.commands.match = () => ({ code: 'clip', trigger: 'clip', permission: 'everyone', cooldown: 0 });
    await bot.onChat(chat('100', '! clip', mod, 'Mod', 'u3'));
    await bot.onChat(chat('100', '! clip Que jogada', mod, 'Mod', 'u3'));
    assert.deepEqual(titles, ['', 'Que jogada']);
});

test('statistics only follow channels whose chat the bot can read', async () => {
    const { bot } = await started();

    assert.deepEqual([...bot.tracker.channels.keys()].sort(), ['100', '200', '400']);
});

test('timed messages wait for their interval and enough chat, and only while live', async () => {
    const { bot, store, helix } = await started();
    const start = Date.now();
    const posted = () => helix.calls.filter((c) => c.path === 'chat/messages').map((c) => c.body.message);

    await bot.postTimers(start);
    assert.deepEqual(posted(), []);

    bot.tracker.live.set('100', { at: {}, sampledAt: start });
    await bot.postTimers(start);
    await bot.onChat(chat('100', 'hello'));
    await bot.postTimers(start + 11 * 60_000);
    assert.deepEqual(posted(), [], 'one message is not enough');

    await bot.onChat(chat('100', 'hi again', [], 'Other', 'u2'));
    await bot.postTimers(start + 11 * 60_000);
    assert.deepEqual(posted(), ['Welcome to museu_do_cass!']);
    assert.deepEqual(store.sentTimers, [1]);

    await bot.onChat(chat('100', 'a'));
    await bot.onChat(chat('100', 'b'));
    await bot.postTimers(start + 15 * 60_000);
    assert.equal(posted().length, 1, 'the interval restarts after posting');
});

test('waits for the migration it needs, then starts', async () => {
    const store = fakeStore();
    let applied = false;
    const asked = [];
    store.ready = async (migration) => { asked.push(migration); return applied; };

    const bot = new Bot({ store, config: { pollSeconds: 60, version: 'test', requiresMigration: '099_future' }, SocketImpl: FakeSocket, helix: fakeHelix(), fetchImpl: offline });
    await bot.load();

    assert.equal(bot.state, 'idle');
    assert.match(bot.detail, /099_future/);
    assert.deepEqual(asked, ['099_future']);

    applied = true;
    await bot.load();
    assert.doesNotMatch(String(bot.detail), /099_future/, 'it goes on once the site applied the migration');
    await bot.stop();
});

const overlays = {
    enabled: true,
    typesOff: [],
    rows: [
        { userId: 9, type: 'shoutout', settings: { commands: ['so', 'sh'], roles: ['broadcaster', 'mod'], bot_reply: 'Follow {name} ({category}): twitch.tv/{login}' } },
        { userId: 5, type: 'shoutout', settings: { commands: ['so'], roles: ['mod'], bot_reply: 'Overlay reply for {name}' } },
        { userId: 5, type: 'watch_streak', settings: { bot_reply: '', bot_reply_big: '{user} reached {streak} streams!', big_streaks: [10, 20] } },
        { userId: 9, type: 'alert', settings: { command: 'alerta', roles: ['vip'], bot_reply: '🚨 {user} fired the alert!' } },
        { userId: 9, type: 'alert', settings: { command: 'quiet', roles: ['everyone'], bot_reply: '' } },
    ],
};

const twitchUsers = {
    'GET users': ({ query }) => ({ status: 200, data: { data: ({ gaules: [{ id: '42', login: 'gaules', display_name: 'Gaules' }], alanzoka: [{ id: '43', login: 'alanzoka', display_name: 'Alanzoka' }] })[query.login] || [] } }),
    'GET channels': () => ({ status: 200, data: { data: [{ game_name: 'Counter-Strike', title: 'Major' }] } }),
};

test('a shoutout gets the overlay\'s reply, from the overlay\'s roles, once a minute per channel', async () => {
    const { bot, helix } = await started(twitchUsers, overlays);
    const mod = [{ set_id: 'moderator', id: '1' }];

    await bot.onChat(chat('200', '!sh @Gaules', [], 'Viewer'));
    await bot.onChat(chat('200', '!sh @Gaules hype', mod, 'Mod'));
    await bot.onChat(chat('200', '!so gaules', mod, 'Mod'));
    await bot.onChat(chat('200', '!so nobody_here', mod, 'Mod'));

    assert.deepEqual(helix.calls.filter((c) => c.path === 'chat/messages').map((c) => c.body.message), ['Follow Gaules (Counter-Strike): twitch.tv/gaules']);
});

test('a bot command with the same name answers instead of the overlay', async () => {
    const { bot, helix } = await started(twitchUsers, overlays);

    await bot.onChat(chat('100', '!so @gaules', [{ set_id: 'moderator', id: '1' }], 'Mod'));

    assert.deepEqual(helix.calls.filter((c) => c.path === 'chat/messages').map((c) => c.body.message), ['Go follow @gaules!']);
});

test('watch streaks: notices only where a reply is set, and only the big ones here', async () => {
    const { bot, helix } = await started(twitchUsers, overlays);
    const notices = helix.calls.filter((c) => c.method === 'POST' && c.body?.type === 'channel.chat.notification');

    assert.deepEqual(notices.map((c) => c.body.condition.broadcaster_user_id).sort(), ['100', '200', '400'], 'Notices in every readable channel, for its events.');

    const streak = (count) => ({ broadcaster_user_id: '100', chatter_user_name: 'Fan', notice_type: 'watch_streak', watch_streak: { streak_count: count } });
    await bot.onNotice(streak(3));
    await bot.onNotice(streak(20));
    await bot.onNotice({ broadcaster_user_id: '100', notice_type: 'resub' });

    assert.deepEqual(helix.calls.filter((c) => c.path === 'chat/messages').map((c) => c.body.message), ['Fan reached 20 streams!']);
});

test('overlays switched off by the administrators send nothing, while the events still come', async () => {
    const replies = { ...overlays };
    const { bot, helix } = await started(twitchUsers, replies);

    replies.enabled = false;
    await bot.load();

    await bot.onChat(chat('200', '!sh @gaules', [{ set_id: 'broadcaster', id: '1' }], 'Hoku'));
    await bot.onNotice({ broadcaster_user_id: '100', chatter_user_name: 'Fan', notice_type: 'watch_streak', watch_streak: { streak_count: 20 } });
    assert.equal(helix.calls.filter((c) => c.path === 'chat/messages').length, 0);
    assert.equal(bot.notices.size, 3);
});

test('a custom alert fired from chat gets its reply, by its roles, not twice in a row', async () => {
    const { bot, helix } = await started(twitchUsers, overlays);
    const vip = [{ set_id: 'vip', id: '1' }];

    await bot.onChat(chat('200', '!alerta', [], 'Viewer'));
    await bot.onChat(chat('200', '!alerta', vip, 'Vip'));
    await bot.onChat(chat('200', '!alerta now', vip, 'Vip'));
    await bot.onChat(chat('200', '!quiet', vip, 'Vip'));

    assert.deepEqual(helix.calls.filter((c) => c.path === 'chat/messages').map((c) => c.body.message), ['🚨 Vip fired the alert!']);
});

test('a lead moderator counts as a moderator, and an ignored shoutout says why', async () => {
    const { bot, helix, store } = await started(twitchUsers, overlays);

    await bot.onChat(chat('200', '!sh @gaules', [{ set_id: 'lead_moderator', id: '1' }], 'Lead'));
    await bot.onChat(chat('200', '!ping', [{ set_id: 'lead_moderator', id: '1' }], 'Lead'));
    await bot.onChat(chat('200', '!so somebody', [{ set_id: 'vip', id: '1' }], 'Vipper'));
    await bot.onChat(chat('200', '!so nobody_here', [{ set_id: 'broadcaster', id: '1' }], 'Hoku'));

    assert.deepEqual(helix.calls.filter((c) => c.path === 'chat/messages').map((c) => c.body.message), ['Follow Gaules (Counter-Strike): twitch.tv/gaules', 'pong Lead · vtest']);
    assert.ok(store.logs.some((l) => l.userId === 9 && /Ignored !so somebody/.test(l.message)));
    assert.ok(store.logs.some((l) => l.userId === 9 && /nobody_here: no Twitch channel/.test(l.message)));
    assert.ok(store.logs.every((l) => !/Vipper|Lead\b/.test(l.message)), 'No viewer names in the log.');
});

/** The shoutouts given per live, as the database keeps them (bot_auto_shoutout_log). */
function shoutoutLog(store) {
    const given = new Map();
    store.noteShoutout = async (userId, live, login, source) => {
        const key = `${userId}:${live}:${String(login).toLowerCase()}`;
        if (given.has(key)) return false;
        given.set(key, source);
        return true;
    };
    store.shoutedOut = async (userId, live, login) => given.has(`${userId}:${live}:${String(login).toLowerCase()}`);
    store.raidAlertSeconds = async () => 0;
    return given;
}

const rule = (over = {}) => ({ userId: 9, logins: ['Gaules'], onRaid: false, twitchShoutout: false, waitTwitch: false, message: '📣 {name} ({category})', minMinutes: 0, minViewers: 0, maxMinutes: 0, ...over });
const liveFor = (minutes, viewers, broadcastId = 77) => ({ at: { broadcastId }, sampledAt: Date.now(), startedAt: Date.now() - minutes * 60_000, viewers });
const modAccount = async () => ({ enabled: true, prefix: '!', login: 'streamorg', userId: '999', accessToken: 't', refreshToken: 'r', expiresAt: Date.now() + 3_600_000, scopes: ['moderator:manage:shoutouts'] });

test('automatic shoutouts: once per live for those on the list, on the overlay too, and Twitch\'s /shoutout when asked', async () => {
    const { bot, helix, store } = await started(twitchUsers, overlays);
    const given = shoutoutLog(store);
    const shown = [];
    const twitch = [];

    store.autoShoutouts = async () => [rule({ twitchShoutout: true })];
    store.overlayShoutout = async (userId, login) => { shown.push(`${userId}:${login}`); };
    store.account = modAccount;
    helix.user = async (token, method, path, options) => { twitch.push({ method, path, ...options }); return { status: 204, data: null }; };
    await bot.load();

    const said = () => helix.calls.filter((c) => c.path === 'chat/messages').map((c) => c.body.message);

    await bot.onChat(chat('200', 'oi', [], 'Gaules', '42'));
    assert.deepEqual(said(), [], 'Not while the channel is not live.');

    bot.tracker.live.set('200', liveFor(5, 3));
    await bot.onChat(chat('200', 'oi', [], 'Gaules', '42'));
    await bot.onChat(chat('200', 'de novo', [], 'Gaules', '42'));
    await bot.onChat(chat('200', 'oi', [], 'Viewer'));

    assert.deepEqual(said(), ['📣 Gaules (Counter-Strike)'], 'Once per live, only for those on the list.');
    assert.deepEqual(shown, ['9:gaules']);
    assert.equal(twitch.length, 1);
    assert.deepEqual(twitch[0].query, { from_broadcaster_id: '200', to_broadcaster_id: '42', moderator_id: '999' });
    assert.equal(given.get('9:77:gaules'), 'auto');

    bot.tracker.live.set('200', liveFor(5, 3, 78));
    await bot.onChat(chat('200', 'voltei', [], 'Gaules', '42'));
    assert.equal(said().length, 2, 'A new live, a new shoutout.');
    await bot.stop();
});

test('automatic shoutouts wait for the stream: the minimum time with the minimum viewers, or the maximum wait whatever the count', async () => {
    const { bot, helix, store } = await started(twitchUsers, overlays);
    shoutoutLog(store);
    store.overlayShoutout = async () => {};
    store.autoShoutouts = async () => [rule({ logins: ['gaules', 'alanzoka', 'casimiro'], minMinutes: 30, minViewers: 10, maxMinutes: 60 })];
    await bot.load();

    const said = () => helix.calls.filter((c) => c.path === 'chat/messages').length;

    bot.tracker.live.set('200', liveFor(20, 50));
    await bot.onChat(chat('200', 'oi', [], 'Gaules', '42'));
    await bot.onChat(chat('200', 'oi de novo', [], 'Gaules', '42'));
    assert.equal(said(), 0, 'Too early, however many watch; nothing is queued.');
    assert.equal(store.logs.filter((l) => /gaules chatted: the automatic shoutout waits/.test(l.message)).length, 1, 'The wait is said once per live.');

    bot.tracker.live.set('200', liveFor(40, 4));
    await bot.onChat(chat('200', 'oi', [], 'Gaules', '42'));
    assert.equal(said(), 0, 'Old enough, but too few watching.');

    bot.tracker.live.set('200', liveFor(40, 10));
    await bot.onChat(chat('200', 'oi', [], 'Gaules', '42'));
    assert.equal(said(), 1, 'Both limits met: on their next message.');

    bot.tracker.live.set('200', liveFor(61, 2));
    await bot.onChat(chat('200', 'oi', [], 'Alanzoka', '43'));
    assert.equal(said(), 2, 'Past the maximum wait, the count no longer matters.');
    await bot.stop();
});

test('waiting for Twitch\'s /shoutout: nothing shows until Twitch takes it, and only when the bot can send it at all', async () => {
    const { bot, helix, store } = await started(twitchUsers, overlays);
    const given = shoutoutLog(store);
    const shown = [];
    let answer = 429;

    store.autoShoutouts = async () => [rule({ twitchShoutout: true, waitTwitch: true })];
    store.overlayShoutout = async (userId, login) => { shown.push(login); };
    store.account = modAccount;
    helix.user = async () => ({ status: answer, data: null });
    await bot.load();
    bot.channels.get('200').access = 'moderator';
    bot.tracker.live.set('200', liveFor(5, 3));

    const said = () => helix.calls.filter((c) => c.path === 'chat/messages').length;

    await bot.onChat(chat('200', 'oi', [], 'Gaules', '42'));
    assert.equal(said(), 0, 'Twitch refused: no message.');
    assert.deepEqual(shown, [], 'No card either.');
    assert.equal(given.size, 0, 'Not given: the next message tries again.');
    assert.ok(store.logs.some((l) => /waits for Twitch's \/shoutout/.test(l.message)));

    answer = 204;
    await bot.onChat(chat('200', 'oi', [], 'Gaules', '42'));
    assert.equal(said(), 1, 'Twitch took it: the message and the card follow.');
    assert.deepEqual(shown, ['gaules']);
    assert.equal(given.get('9:77:gaules'), 'auto');

    answer = 403;
    store.autoShoutouts = async () => [rule({ logins: ['alanzoka'], twitchShoutout: true, waitTwitch: true })];
    await bot.load();
    bot.channels.get('200').access = 'permission';
    await bot.onChat(chat('200', 'oi', [], 'Alanzoka', '43'));
    assert.equal(said(), 2, 'Not a moderator: the bot does not wait for a /shoutout that can never go.');
    await bot.stop();
});

test('a !sh, a raid or a /shoutout given on Twitch counts as the channel\'s shoutout for the automatic one', async () => {
    const { bot, helix, store } = await started(twitchUsers, overlays);
    const given = shoutoutLog(store);
    store.overlayShoutout = async () => {};
    store.autoShoutouts = async () => [rule({ logins: ['gaules', 'alanzoka', 'casimiro'] })];
    await bot.load();
    bot.tracker.live.set('200', liveFor(5, 3));

    await bot.onChat(chat('200', '!sh gaules', [{ set_id: 'moderator', id: '1' }], 'Mod'));
    assert.equal(given.get('9:77:gaules'), 'manual');

    await bot.onTwitchShoutout({ broadcaster_user_id: '200', to_broadcaster_user_login: 'alanzoka' });
    assert.equal(given.get('9:77:alanzoka'), 'twitch');

    const before = helix.calls.filter((c) => c.path === 'chat/messages').length;
    await bot.onChat(chat('200', 'oi', [], 'Gaules', '42'));
    await bot.onChat(chat('200', 'oi', [], 'Alanzoka', '43'));
    assert.equal(helix.calls.filter((c) => c.path === 'chat/messages').length, before, 'Already shouted out in this live.');

    await bot.onChat(chat('200', '!sh gaules', [{ set_id: 'moderator', id: '1' }], 'Mod'));
    bot.shoutedAt.clear();
    await bot.onChat(chat('200', '!sh gaules', [{ set_id: 'moderator', id: '1' }], 'Mod'));
    assert.equal(helix.calls.filter((c) => c.path === 'chat/messages').length, before + 1, 'A !sh is never limited to once per live.');
    await bot.stop();
});

test('a raid is always shouted out, after the raid alert leaves the screen, and Twitch refusing /shoutout is only logged', async () => {
    const { bot, helix, store } = await started(twitchUsers, overlays);
    const given = shoutoutLog(store);
    const waited = [];

    store.autoShoutouts = async () => [rule({ logins: [], onRaid: true, twitchShoutout: true, message: 'Raid de {name}!' })];
    store.overlayShoutout = async () => {};
    store.raidAlertSeconds = async () => 0.02;
    await bot.load();
    bot.raidShoutoutAfter = 10;
    bot.tracker.live.set('200', liveFor(5, 3));

    const raid = { broadcaster_user_id: '200', notice_type: 'raid', raid: { user_id: '42', user_login: 'gaules', user_name: 'Gaules', viewer_count: 30 } };
    const said = () => helix.calls.filter((c) => c.path === 'chat/messages').map((c) => c.body.message);

    const started_ = Date.now();
    await bot.onNotice(raid);
    assert.deepEqual(said(), [], 'Not during the alert.');
    await bot.raidShoutout(bot.channels.get('200'), 'gaules', rule({ onRaid: true, twitchShoutout: true, message: 'Raid de {name}!' }));
    waited.push(Date.now() - started_);

    assert.ok(waited[0] >= 30, 'It waits the alert plus the gap.');
    assert.deepEqual(said(), ['Raid de Gaules!', 'Raid de Gaules!'], 'Every raid, even a second one in the same live.');
    assert.equal(given.get('9:77:gaules'), 'raid');
    assert.ok(store.logs.some((l) => l.userId === 9 && /the streamer has not allowed/.test(l.message)), 'With nobody able to send it, it says so.');

    await bot.onChat(chat('200', 'oi', [], 'Gaules', '42'));
    assert.equal(said().length, 2, 'No automatic shoutout after the raid one.');
    await bot.stop();
});

test('a raid is kept with what the raider and the channel were streaming', async () => {
    const { bot, store } = await started({
        'GET channels': ({ query }) => ({ status: 200, data: { data: query.broadcaster_id.map((id) => (id === '42'
            ? { broadcaster_id: '42', game_id: '32399', game_name: 'Counter-Strike' }
            : { broadcaster_id: id, game_id: '509658', game_name: 'Just Chatting' })) } }),
    }, overlays);

    await bot.onNotice({ broadcaster_user_id: '200', notice_type: 'raid', raid: { user_id: '42', user_login: 'gaules', user_name: 'Gaules', viewer_count: 30 } });

    const raid = store.events.find((e) => e.type === 'raid');
    assert.equal(raid.amount, 30);
    assert.deepEqual(raid.data, { raider_category_id: '32399', raider_category: 'Counter-Strike', category_id: '509658', category: 'Just Chatting' });
    await bot.stop();
});

test('the shoutout overlay can ask for Twitch\'s /shoutout with !so too', async () => {
    const rows = overlays.rows.map((r) => (r.userId === 9 && r.type === 'shoutout' ? { ...r, settings: { ...r.settings, twitch_shoutout: true } } : r));
    const { bot, store } = await started(twitchUsers, { ...overlays, rows });
    const twitch = [];

    store.account = async () => ({ enabled: true, prefix: '!', login: 'streamorg', userId: '999', accessToken: 't', refreshToken: 'r', expiresAt: Date.now() + 3_600_000, scopes: ['moderator:manage:shoutouts'] });
    bot.helix.user = async (token, method, path, options) => { twitch.push(path); return { status: 403, data: null }; };
    await bot.load();

    await bot.onChat(chat('200', '!so gaules', [{ set_id: 'moderator', id: '1' }], 'Mod'));

    assert.deepEqual(twitch, ['chat/shoutouts']);
    assert.ok(store.logs.some((l) => /not a moderator/.test(l.message)));
    await bot.stop();
});

test('!clip: asks for the permission with the clips page, makes the clip as the caller and posts its link, keeps the blocked out', async () => {
    const { bot, helix, store } = await started();
    const recorded = [];
    const clip = { userId: null, code: 'clip', trigger: 'clip', response: '🎬 @{user}: {link}', enabled: true, permission: 'everyone', cooldown: 0,
        messages: { making: '', permission: '@{user} allow: {link}', denied: '', blocked: '@{user} blocked', offline: '@{user} offline' } };
    const commands = await store.commands();

    store.commands = async () => [...commands, clip];
    store.clipPageUrls = async () => ({ en: 'https://streamorg.com/me/clips' });
    store.clipBlocked = async () => new Map([[9, new Set(['chato'])]]);
    store.clipToken = async (twitchId) => (twitchId === 'fan' ? 'fan-token' : null);
    store.recordClip = async (userId, twitchId, login, outcome, clipId = null) => { recorded.push([login, outcome, clipId]); };
    bot.helix.user = async (token, method, path, options) => (options.query.broadcaster_id === '200'
        ? { status: 202, data: { data: [{ id: 'Clip1' }] } }
        : { status: 403, data: { message: 'no' } });
    helix.app = ((app) => async (method, path, options = {}) => (path === 'clips'
        ? { status: 200, data: { data: [{ id: options.query.id, url: 'https://clips.twitch.tv/' + options.query.id }] } }
        : app(method, path, options)))(helix.app);
    await bot.load();
    bot.clipChecks = [0];

    await bot.onChat(chat('200', '!clip', [], 'Viewer', 'v1'));
    await bot.onChat(chat('200', '!clip Que jogada', [], 'Fan', 'fan'));
    await bot.onChat(chat('200', '!clip', [], 'Chato', 'chato'));
    await bot.onChat(chat('100', '!clip', [], 'Fan', 'fan'));

    assert.deepEqual(helix.calls.filter((c) => c.path === 'chat/messages').map((c) => c.body.message), [
        '@Viewer allow: https://streamorg.com/me/clips',
        '🎬 @Fan: https://clips.twitch.tv/Clip1',
        '@Fan blocked',
    ]);
    assert.deepEqual(recorded, [['viewer', 'permission', null], ['fan', 'made', 'Clip1'], ['chato', 'denied', null], ['fan', 'blocked', null]]);
    await bot.stop();
});

test('!clip: the bot\'s account clips for who has not allowed it, when the streamer lets it, with the streamer\'s seconds', async () => {
    const { bot, helix, store } = await started();
    const recorded = [];
    const tokens = [];
    const clip = { userId: null, code: 'clip', trigger: 'clip', response: '🎬 @{user}: {link}', enabled: true, permission: 'everyone', cooldown: 0,
        messages: { making: '', permission: '@{user} allow: {link}', denied: '', blocked: '@{user} blocked', offline: '@{user} offline' } };
    const commands = await store.commands();

    store.commands = async () => [...commands, clip];
    store.account = async () => ({ ...(await modAccount()), scopes: ['moderator:manage:shoutouts', 'clips:edit'] });
    store.clipPageUrls = async () => ({ en: 'https://streamorg.com/me/clips' });
    store.clipSettings = async () => new Map([[9, { seconds: 45, botFallback: true, sendLink: true }]]);
    store.clipToken = async (twitchId, refused) => (twitchId === 'fan' && !refused ? 'stale' : null);
    store.recordClip = async (userId, twitchId, login, outcome, clipId = null) => { recorded.push([login, outcome, clipId]); };
    bot.helix.user = async (token, method, path, options) => {
        if (path !== 'clips') return { status: 204, data: null };
        tokens.push([token, options.query.duration]);
        return token === 'stale' ? { status: 401, data: null } : { status: 202, data: { data: [{ id: 'BotClip' }] } };
    };
    helix.app = ((app) => async (method, path, options = {}) => (path === 'clips'
        ? { status: 200, data: { data: [{ id: options.query.id, url: 'https://clips.twitch.tv/' + options.query.id }] } }
        : app(method, path, options)))(helix.app);
    await bot.load();
    bot.clipChecks = [0];
    const botToken = await bot.botToken();

    await bot.onChat(chat('200', '!clip', [], 'Viewer', 'v1'));
    await bot.onChat(chat('200', '!clip', [], 'Fan', 'fan'));

    assert.deepEqual(tokens, [[botToken, 45], ['stale', 45], [botToken, 45]], 'No permission, or one Twitch no longer takes: the bot clips.');
    assert.deepEqual(recorded, [['viewer', 'made', 'BotClip'], ['fan', 'made', 'BotClip']]);
    assert.ok(store.logs.some((l) => /with the bot's account/.test(l.message)));
    assert.deepEqual(helix.calls.filter((c) => c.path === 'chat/messages').map((c) => c.body.message), [
        '🎬 @Viewer: https://clips.twitch.tv/BotClip', '@Viewer allow: https://streamorg.com/me/clips',
        '🎬 @Fan: https://clips.twitch.tv/BotClip', '@Fan allow: https://streamorg.com/me/clips',
    ], 'The clip, then the link to allow clips under their own name.');

    bot.clipSettings = new Map([[9, { seconds: 45, botFallback: true, sendLink: false }]]);
    await bot.onChat(chat('200', '!clip', [], 'Quiet', 'v3'));
    assert.equal(helix.calls.filter((c) => c.path === 'chat/messages').at(-1).body.message, '🎬 @Quiet: https://clips.twitch.tv/BotClip', 'With the link turned off, only the clip.');

    bot.clipSettings = new Map([[9, { seconds: 45, botFallback: false, sendLink: true }]]);
    await bot.onChat(chat('200', '!clip', [], 'Other', 'v2'));
    assert.deepEqual(recorded.at(-1), ['other', 'permission', null], 'Switched off: the viewer is asked for the permission.');
    await bot.stop();
});

test('badges: lead_moderator also reads as moderator', () => {
    assert.deepEqual(badgesOf({ badges: [{ set_id: 'lead_moderator', id: '1' }] }), { lead_moderator: '1', moderator: '1' });
});

test('a channel speaks its streamer\'s language: the defaults in that language, English for the rest', async () => {
    const { bot, helix } = await started();

    await bot.onChat(chat('400', '!batida', [], 'Fã'));
    await bot.onChat(chat('400', '!heartbeat', [], 'Fã', 'u9'));
    await bot.onChat(chat('100', '!batida'));

    assert.deepEqual(helix.calls.filter((c) => c.path === 'chat/messages').map((c) => c.body.message), ['💓 Oi @Fã']);
    assert.equal(bot.channels.get('400').timezone, 'UTC', 'An unknown timezone falls back to UTC.');
});

test('follows: subscribed where the streamer allowed it, recorded with cheers and notices', async () => {
    const { bot, store, helix } = await started();
    const follows = helix.calls.filter((c) => c.method === 'POST' && c.body?.type === 'channel.follow');

    assert.deepEqual(follows.map((c) => c.body.condition), [{ broadcaster_user_id: '400', moderator_user_id: '400' }]);

    await bot.onFollow({ broadcaster_user_id: '400', user_id: '77', user_login: 'novo', user_name: 'Novo', followed_at: '2026-10-14T12:00:00Z' });
    await bot.onChat({ ...chat('400', 'Cheer50 boa'), cheer: { bits: 50 } });
    await bot.onNotice({ broadcaster_user_id: '400', chatter_user_name: 'Sub', notice_type: 'sub', sub: { sub_tier: '1000' } });

    assert.deepEqual(store.events.map((e) => [e.userId, e.type, e.amount ?? null]), [[11, 'follow', null], [11, 'cheer', 50], [11, 'sub', null]]);
});

test('posts what the site asked, only in channels it reads', async () => {
    const { bot, store, helix } = await started();

    store.outbox.push({ id: 1, userId: 5, message: '🎁 Natal no ar!' }, { id: 2, userId: 7, message: 'nope' });
    await bot.drainOutbox();
    await new Promise((resolve) => setImmediate(resolve));

    assert.deepEqual(helix.calls.filter((c) => c.path === 'chat/messages').map((c) => c.body.message), ['🎁 Natal no ar!']);
    assert.ok(store.logs.some((l) => l.userId === 7 && /not reading/.test(l.message)));
});

test('the heartbeat shows the bot\'s version to the streamer and moderators only', async () => {
    const { bot, helix } = await started();

    await bot.onChat(chat('100', '!heartbeat', [], 'Viewer', 'u1'));
    await bot.onChat(chat('100', '!heartbeat', [{ set_id: 'moderator', id: '1' }], 'Mod', 'u2'));
    await bot.onChat(chat('100', '!heartbeat', [{ set_id: 'broadcaster', id: '1' }], 'Boss', 'u3'));

    assert.deepEqual(helix.calls.filter((c) => c.path === 'chat/messages').map((c) => c.body.message),
        ['💓 @Viewer in museu_do_cass', '💓 @Mod in museu_do_cass · vtest', '💓 @Boss in museu_do_cass · vtest']);
    assert.equal(withVersion('x'.repeat(600), '1.2.3').length, 500);
    assert.match(withVersion('x'.repeat(600), '1.2.3'), / · v1\.2\.3$/);
});

test('in a shared chat, other channels only reach the giveaways, which answer everywhere', async () => {
    const { bot, store, helix } = await started();
    store.giveaways = async () => [];
    const partner = (text, id = 'p1') => ({ ...chat('100', text, [], 'Partner', id), source_broadcaster_user_id: '777' });

    await bot.onChat(partner('!heartbeat'));
    await bot.onChat(partner('!giveaway'));
    await bot.onChat(chat('100', '!heartbeat'));
    await bot.onNotice({ broadcaster_user_id: '100', source_broadcaster_user_id: '777', notice_type: 'shared_chat_sub', chatter_user_id: 'p2', shared_chat_sub: { sub_tier: '1000' } });
    store.outbox.push({ id: 1, userId: 5, message: 'Winners: @a' });
    await bot.drainOutbox();
    await new Promise((r) => setTimeout(r, 20));

    const sent = helix.calls.filter((c) => c.path === 'chat/messages').map((c) => c.body);
    assert.deepEqual(sent.map((b) => [b.message, b.for_source_only]), [
        ['@Partner no giveaway now', false],
        ['💓 @Viewer in museu_do_cass', true],
        ['Winners: @a', false],
    ]);
    assert.equal(store.events.length, 0, 'Another channel\'s sub is not ours.');
});

test('the waiting limits: unknown counts wait for the time cap, 0 viewers means any count, a cap under the minimum is the minimum', async () => {
    const { ready } = await import('../src/shoutouts.js');
    const now = Date.now();
    const at = (minutes, viewers) => ({ startedAt: now - minutes * 60_000, viewers });
    const limits = { minMinutes: 30, minViewers: 10, maxMinutes: 60 };

    assert.equal(ready(limits, null, now).ok, false, 'Not seen live yet.');
    assert.equal(ready(limits, at(29, 500), now).ok, false);
    assert.equal(ready(limits, at(30, 10), now).ok, true);
    assert.equal(ready(limits, at(45, null), now).ok, false, 'No count yet: wait for the cap.');
    assert.equal(ready(limits, at(60, null), now).ok, true);
    assert.equal(ready({ ...limits, minViewers: 0 }, at(30, null), now).ok, true);
    assert.equal(ready({ minMinutes: 30, minViewers: 10, maxMinutes: 10 }, at(20, 0), now).ok, false, 'The cap never comes before the minimum.');
    assert.equal(ready({ minMinutes: 0, minViewers: 0, maxMinutes: 0 }, at(0, 0), now).ok, true, 'All zero: right away, as before.');
});

test('the /shoutouts given on Twitch are followed where automatic shoutouts are on and the bot is a moderator', async () => {
    const { bot, helix, store } = await started(twitchUsers, overlays);
    store.account = modAccount;
    store.autoShoutouts = async () => [rule()];
    await bot.load();
    await bot.attach('session-2');

    const subs = helix.calls.filter((c) => c.path === 'eventsub/subscriptions' && c.method === 'POST' && c.body.type === 'channel.shoutout.create');
    assert.deepEqual(subs.map((c) => c.body.condition), [{ broadcaster_user_id: '200', moderator_user_id: '999' }]);
    await bot.stop();
});

test('Twitch\'s /shoutout goes with the streamer\'s permission when the bot is not a moderator', async () => {
    const { bot, helix, store } = await started(twitchUsers, overlays);
    const sent = [];
    shoutoutLog(store);
    store.overlayShoutout = async () => {};
    store.account = modAccount;
    store.streamerToken = async (userId, refused) => (refused === 'old' ? 'fresh' : 'old');
    store.autoShoutouts = async () => [rule({ twitchShoutout: true, waitTwitch: true })];
    helix.user = async (token, method, path, options) => {
        sent.push({ token, moderator: options.query.moderator_id });
        return { status: token === 'fresh' ? 204 : 401, data: null };
    };
    await bot.load();
    const channel = bot.channels.get('200');
    channel.access = 'permission';
    channel.scopes = ['channel:bot', 'moderator:manage:shoutouts'];
    bot.tracker.live.set('200', liveFor(5, 3));

    assert.deepEqual(bot.shoutoutSenders(channel), ['bot', 'streamer'], 'The bot first: Twitch says whether it is a moderator.');
    await bot.onChat(chat('200', 'oi', [], 'Gaules', '42'));

    assert.deepEqual(sent.slice(1), [{ token: 'old', moderator: '200' }, { token: 'fresh', moderator: '200' }], 'Then as the broadcaster, with a refreshed token after a 401.');
    assert.equal(sent[0].moderator, '999');
    assert.equal(helix.calls.filter((c) => c.path === 'chat/messages').length, 1, 'The wait option works without the bot as a moderator.');
    assert.ok(store.logs.some((l) => /with the streamer's permission/.test(l.message)));

    channel.scopes = ['channel:bot'];
    assert.equal(bot.canTwitchShoutout(channel), false, 'Neither surely can: the wait option is not used.');
    await bot.stop();
});
