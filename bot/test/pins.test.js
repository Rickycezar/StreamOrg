/**
 * Fixed messages: pinned while their content is live (by the bot as a
 * moderator, else with the streamer's permission), unpinned the same way
 * when it is over or edited, pinned at once when the site wakes the bot,
 * nothing posted where nobody may pin, and retries spaced out.
 */
import { test } from 'node:test';
import assert from 'node:assert/strict';
import { Pins, PIN_SCOPE, RETRY_MS } from '../src/pins.js';

function setup({ rows = [], botProbe = 200, streamerProbe = 200, pin = 204, unpin = 204, botScopes = [PIN_SCOPE], sent = true } = {}) {
    let clock = 10_000_000;
    const store = {
        rows,
        logs: [],
        tried: [],
        pinTargets: async () => store.rows.map((r) => ({ ...r })),
        setPin: async ({ id }, messageId, text, by) => Object.assign(store.rows.find((x) => x.id === id), { pinnedMessageId: messageId, pinnedText: text, pinnedBy: by, pinTriedAt: null }),
        clearPin: async ({ id }) => Object.assign(store.rows.find((x) => x.id === id), { pinnedMessageId: null, pinnedText: null, pinnedBy: null }),
        pinTried: async ({ id }) => { store.tried.push(id); store.rows.find((x) => x.id === id).pinTriedAt = clock; },
        log: async (userId, level, message) => { store.logs.push([level, message]); },
    };
    const helix = {
        calls: [],
        app: async (method, path, { body }) => {
            helix.calls.push([method, path, body.message]);
            return { status: 200, data: { data: [sent ? { message_id: 'm' + helix.calls.length, is_sent: true, drop_reason: null } : { message_id: '', is_sent: false, drop_reason: { message: 'slow mode' } }] } };
        },
        user: async (token, method, path, { query }) => {
            helix.calls.push([method, path, query.message_id ?? token]);
            if (method === 'GET') return { status: token === 'bot-token' ? botProbe : streamerProbe, data: { data: [] } };
            return { status: method === 'PUT' ? pin : unpin, data: null };
        },
    };
    const pins = new Pins({
        store, helix, now: () => clock,
        botToken: async () => 'bot-token', botId: () => '999', botScopes: () => botScopes,
        streamerToken: async () => 'streamer-token',
    });
    return { pins, store, helix, advance: (ms) => { clock += ms; } };
}

const channel = { userId: 5, twitchId: '100', login: 'museu_do_cass', scopes: ['channel:bot', PIN_SCOPE] };
const live = (over = {}) => ({ id: 1, title: 'Hades', status: 'live', pinMessage: 'Keys: !sorteio', pinnedMessageId: null, pinnedText: null, pinnedBy: null, pinTriedAt: null, ...over });
const kinds = (helix) => helix.calls.map((c) => `${c[0]} ${c[1]}`);

test('the bot pins the live content\'s message once, and unpins it when the content is done', async () => {
    const { pins, store, helix } = setup({ rows: [live()] });

    await pins.sync(channel, true);
    await pins.sync(channel, true);
    assert.deepEqual(kinds(helix), ['GET chat/pins', 'POST chat/messages', 'PUT chat/pins']);
    assert.equal(store.rows[0].pinnedBy, 'bot');

    store.rows[0].status = 'done';
    await pins.sync(channel, true);
    assert.deepEqual(helix.calls.at(-1), ['DELETE', 'chat/pins', 'm2']);
    assert.equal(store.rows[0].pinnedMessageId, null);
});

test('not a moderator: the bot posts, the streamer\'s permission pins and unpins', async () => {
    const { pins, store, helix } = setup({ rows: [live()], botProbe: 403 });

    await pins.sync(channel, true);
    assert.deepEqual(helix.calls.map((c) => c.join(' ')), ['GET chat/pins bot-token', 'GET chat/pins streamer-token', 'POST chat/messages Keys: !sorteio', 'PUT chat/pins m3']);
    assert.equal(store.rows[0].pinnedBy, 'streamer');
    assert.match(store.logs[0][1], /streamer's permission/);

    store.rows[0].status = 'done';
    await pins.sync(channel, true);
    assert.deepEqual(helix.calls.at(-1), ['DELETE', 'chat/pins', 'm3']);
});

test('the bot account without the permission: the streamer pins', async () => {
    const { pins, store, helix } = setup({ rows: [live()], botScopes: ['user:bot'] });

    await pins.sync(channel, true);
    assert.deepEqual(kinds(helix), ['GET chat/pins', 'POST chat/messages', 'PUT chat/pins']);
    assert.equal(store.rows[0].pinnedBy, 'streamer');
});

test('nobody may pin: nothing is posted, both reasons are logged, and it waits before trying again', async () => {
    const { pins, store, helix, advance } = setup({ rows: [live()], botProbe: 403, streamerProbe: 401 });

    await pins.sync(channel, true);
    await pins.sync(channel, true);
    assert.deepEqual(kinds(helix), ['GET chat/pins', 'GET chat/pins']);
    assert.match(store.logs[0][1], /not a moderator.*streamer's connection/);

    advance(RETRY_MS + 1);
    await pins.sync(channel, true);
    assert.equal(helix.calls.length, 4);
});

test('the streamer never allowed pinning: the log asks them to sign in again', async () => {
    const { pins, store } = setup({ rows: [live()], botProbe: 403 });

    await pins.sync({ ...channel, scopes: ['channel:bot'] }, true);
    assert.match(store.logs[0][1], /sign in to StreamOrg again/);
});

test('woken by the site: pinned before Twitch shows the channel live, and kept while it is offline', async () => {
    const { pins, store, helix } = setup({ rows: [live({ pinTriedAt: 10_000_000 })] });

    await pins.sync(channel, false);
    assert.equal(helix.calls.length, 0);

    await pins.sync(channel, false, true);
    assert.deepEqual(kinds(helix), ['GET chat/pins', 'POST chat/messages', 'PUT chat/pins']);

    await pins.sync(channel, false);
    assert.equal(helix.calls.length, 3);
    assert.equal(store.rows[0].pinnedMessageId, 'm2');
});

test('an edited message is unpinned and pinned anew', async () => {
    const { pins, store, helix } = setup({ rows: [live({ pinnedMessageId: 'old', pinnedText: 'Keys: !sorteio', pinnedBy: 'bot', pinMessage: 'New text' })] });

    await pins.sync(channel, true);
    assert.deepEqual(helix.calls.map((c) => c.join(' ')), ['DELETE chat/pins old', 'GET chat/pins bot-token', 'POST chat/messages New text', 'PUT chat/pins m3']);
    assert.equal(store.rows[0].pinnedText, 'New text');
});

test('offline after the content is done: only the record is cleared', async () => {
    const { pins, store, helix } = setup({ rows: [live({ status: 'done', pinnedMessageId: 'm9', pinnedText: 'Keys: !sorteio', pinnedBy: 'bot' })] });

    await pins.sync(channel, false);
    assert.equal(helix.calls.length, 0);
    assert.equal(store.rows[0].pinnedMessageId, null);
});

test('a dropped message is not pinned and is retried later', async () => {
    const { pins, store, helix } = setup({ rows: [live()], sent: false });

    await pins.sync(channel, true);
    assert.deepEqual(kinds(helix), ['GET chat/pins', 'POST chat/messages']);
    assert.match(store.logs[0][1], /slow mode/);
    assert.deepEqual(store.tried, [1]);
});

test('a pin a moderator replaced is not touched: unpinning ours answers 404 quietly', async () => {
    const { pins, store } = setup({ rows: [live({ status: 'done', pinnedMessageId: 'm9', pinnedText: 'Keys: !sorteio', pinnedBy: 'streamer' })], unpin: 404 });

    await pins.sync(channel, true);
    assert.equal(store.logs.length, 0);
    assert.equal(store.rows[0].pinnedMessageId, null);
});

const planned = (over = {}) => live({ id: 7, kind: 'stream', title: 'Friday stream', pinMessage: 'Welcome!', ...over });

test('a stream\'s message is pinned while no content is live, gives way to the content\'s and comes back', async () => {
    const { pins, store, helix } = setup({ rows: [planned()] });

    await pins.sync(channel, true);
    assert.equal(store.rows[0].pinnedText, 'Welcome!');
    assert.match(store.logs[0][1], /the stream "Friday stream"/);

    store.rows[0].status = 'waiting';
    store.rows.unshift(live());
    await pins.sync(channel, true, true);
    assert.equal(store.rows[1].pinnedMessageId, null);
    assert.equal(store.rows[0].pinnedText, 'Keys: !sorteio');

    store.rows[0].status = 'done';
    store.rows[1].status = 'live';
    await pins.sync(channel, true, true);
    assert.equal(store.rows[0].pinnedMessageId, null);
    assert.equal(store.rows[1].pinnedText, 'Welcome!');
    assert.equal(helix.calls.filter((c) => c[1] === 'chat/messages').length, 3);
});

test('a stream\'s message waits for the live, even when the site wakes the bot', async () => {
    const { pins, helix } = setup({ rows: [planned()] });

    await pins.sync(channel, false, true);
    assert.equal(helix.calls.length, 0);
});

test('a stream\'s pin from an earlier live is forgotten and pinned anew', async () => {
    const { pins, store, helix } = setup({ rows: [planned({ pinnedMessageId: 'old', pinnedText: 'Welcome!', pinnedBy: 'bot', lost: true })] });

    await pins.sync(channel, true);
    assert.ok(!kinds(helix).includes('DELETE chat/pins'));
    assert.equal(store.rows[0].pinnedMessageId, 'm2');
});
