/**
 * Timed messages: the interval and the chat messages they wait for, and
 * the first message posted as soon as the stream starts when asked.
 */
import { test } from 'node:test';
import assert from 'node:assert/strict';
import { Timers } from '../src/timers.js';

const MIN = 60_000;
const timer = (over = {}) => ({ id: 1, userId: 5, message: 'Hi', intervalMs: 15 * MIN, minMessages: 3, atStart: false, lastSentAt: 0, ...over });

test('a timer waits for its interval and its chat messages after the stream starts', () => {
    const timers = new Timers();
    const start = Date.now();
    timers.load([timer()]);

    assert.deepEqual(timers.due(() => start, start), [], 'Not right at the start.');
    for (let i = 0; i < 3; i++) timers.countMessage(5);
    assert.deepEqual(timers.due(() => start, start + 10 * MIN), [], 'Not before the interval.');
    assert.equal(timers.due(() => start, start + 15 * MIN).length, 1);
});

test('a timer set to post at the start posts at once, in an empty chat, then follows its interval; a restart does not repeat it', () => {
    const timers = new Timers();
    const start = Date.now() - 2 * MIN;
    timers.load([timer({ atStart: true })]);

    const first = timers.due(() => start, start + MIN);
    assert.equal(first.length, 1, 'Posted as soon as the stream is seen live, without chat messages.');
    assert.deepEqual(timers.due(() => start, start + 2 * MIN), [], 'Once.');

    for (let i = 0; i < 3; i++) timers.countMessage(5);
    assert.equal(timers.due(() => start, start + 16 * MIN).length, 1, 'Then the interval, as usual.');

    const restarted = new Timers();
    restarted.load([timer({ atStart: true, lastSentAt: start + MIN })]);
    assert.deepEqual(restarted.due(() => start, start + 3 * MIN), [], 'Already posted in this stream: not again after a restart.');

    const next = new Timers();
    next.load([timer({ atStart: true, lastSentAt: start + MIN })]);
    assert.equal(next.due(() => start + 600 * MIN, start + 601 * MIN).length, 1, 'A new stream: at its start again.');
});
