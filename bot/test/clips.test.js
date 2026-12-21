/**
 * !clip: the title from the message, the clip made with the caller's
 * token and checked until Twitch lists it, and each way Twitch says no.
 */
import { test } from 'node:test';
import assert from 'node:assert/strict';
import { makeClip, clipTitle } from '../src/clips.js';

const noWait = async () => {};

function helix(create, listed = true) {
    const calls = [];
    return {
        calls,
        user: async (token, method, path, options) => { calls.push({ token, method, path, ...options }); return create(calls.length, options, token); },
        app: async (method, path, options) => { calls.push({ method, path, ...options }); return { status: 200, data: { data: listed ? [{ id: options.query.id, url: 'https://clips.twitch.tv/' + options.query.id }] : [] } }; },
    };
}

test('the title is the rest of the message, tidied and cut to 100 characters', () => {
    assert.equal(clipTitle('!clip   Que jogada!  '), 'Que jogada!');
    assert.equal(clipTitle('!clip'), '');
    assert.equal([...clipTitle('!clip ' + 'é'.repeat(150))].length, 100);
});

test('a clip is made with the caller\'s token and its title, and comes back once Twitch lists it', async () => {
    const h = helix(() => ({ status: 202, data: { data: [{ id: 'Abc', edit_url: 'x' }] } }));
    const result = await makeClip({ helix: h, token: async () => 'tok', broadcasterId: '200', title: 'Que jogada', checks: [0, 0], wait: noWait });

    assert.deepEqual(result, { outcome: 'made', clipId: 'Abc', url: 'https://clips.twitch.tv/Abc' });
    assert.deepEqual(h.calls[0].query, { broadcaster_id: '200', duration: 30, title: 'Que jogada' });
    assert.equal(h.calls[0].token, 'tok');
});

test('a title Twitch refuses is dropped; an expired token is renewed once; no token asks for the permission', async () => {
    const refusedTitle = helix((n) => (n === 1 ? { status: 400, data: { message: 'bad title' } } : { status: 202, data: { data: [{ id: 'B' }] } }));
    assert.equal((await makeClip({ helix: refusedTitle, token: async () => 't', broadcasterId: '1', title: 'x', checks: [0], wait: noWait })).outcome, 'made');
    assert.deepEqual(refusedTitle.calls[1].query, { broadcaster_id: '1', duration: 30 });

    const asked = [];
    const expired = helix((n, o, token) => (token === 'old' ? { status: 401, data: null } : { status: 202, data: { data: [{ id: 'C' }] } }));
    const renewed = await makeClip({ helix: expired, token: async (refused) => { asked.push(refused); return refused ? 'new' : 'old'; }, broadcasterId: '1', title: '', checks: [0], wait: noWait });
    assert.equal(renewed.outcome, 'made');
    assert.deepEqual(asked, [null, 'old']);

    assert.equal((await makeClip({ helix: helix(() => ({})), token: async () => null, broadcasterId: '1', title: '' })).outcome, 'permission');
});

test('each refusal is told apart: offline, blocked by the channel, too many, and a clip Twitch never finished', async () => {
    const outcome = async (answer, listed = true) => (await makeClip({ helix: helix(() => answer, listed), token: async () => 't', broadcasterId: '1', title: '', checks: [0, 0], wait: noWait })).outcome;

    assert.equal(await outcome({ status: 404, data: { message: 'Clipping is not possible for an offline channel.' } }), 'offline');
    assert.equal(await outcome({ status: 403, data: { message: 'User does not have permissions to create clips in this channel' } }), 'blocked');
    assert.equal(await outcome({ status: 429, data: null }), 'busy');
    assert.equal(await outcome({ status: 503, data: null }), 'failed');
    assert.equal(await outcome({ status: 202, data: { data: [{ id: 'D' }] } }, false), 'failed');
});

test('the clip lasts the streamer\'s seconds, kept within Twitch\'s 5 to 60', async () => {
    const lengths = [];
    for (const seconds of [45, 90, 2, undefined]) {
        const h = helix(() => ({ status: 202, data: { data: [{ id: 'D' }] } }));
        await makeClip({ helix: h, token: async () => 't', broadcasterId: '1', title: '', seconds, checks: [0], wait: noWait });
        lengths.push(h.calls[0].query.duration);
    }
    assert.deepEqual(lengths, [45, 60, 5, 30]);
});
