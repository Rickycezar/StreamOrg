/**
 * Which watch streaks are big: the ones on the list, and with "big
 * every" set, every that many past the list's highest.
 */
import { test } from 'node:test';
import assert from 'node:assert/strict';
import { isBigStreak } from '../src/overlays.js';

test('a streak is big on the list, and every "big every" past its highest', () => {
    const rule = { big: new Set([10, 20, 50]), bigEvery: 25 };

    assert.equal(isBigStreak(rule, 20), true);
    assert.equal(isBigStreak(rule, 25), false);
    assert.equal(isBigStreak(rule, 75), true);
    assert.equal(isBigStreak(rule, 100), true);
    assert.equal(isBigStreak(rule, 90), false);
    assert.equal(isBigStreak({ big: new Set([10]), bigEvery: 0 }, 20), false);
});
