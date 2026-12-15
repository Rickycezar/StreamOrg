/**
 * Christmas theme (2026-12-14): the loop of Santa's finale (Entrega
 * Explosiva). An original festive tune, not a carol: C major at a bouncy
 * 150 bpm over I–vi–IV–V, a bell-like lead, a glockenspiel arpeggio
 * rippling high, a hopping octave bass, sleigh bells shaking on the
 * off-beats over a soft kick. Same format as BATTLE_SONG (battle_theme.js),
 * played by DrawMusic.
 *
 * @author Henrique Cezar
 * @license MIT
 */

/** Santa's finale loop. */
export const CHRISTMAS_SONG = {
    bpm: 150,
    /** Played louder than the battle music: it carries the finale. */
    level: 2,
    instruments: {
        // a bell: struck sine, quick decay, a little echo
        lead: { root: 440, zzfx: [.2, 0, 440, .002, .05, .28, 0, 1, , , , , , , , , .1, .5, .05] },
        bass: { root: 110, zzfx: [.3, 0, 110, .005, .1, .08, 1] },
        bassLong: { root: 55, zzfx: [.25, 0, 55, .05, .5, .3, 1] },
        // a glockenspiel, high and light
        arp: { root: 880, zzfx: [.045, 0, 880, .001, .015, .18, 0, 1, , , , , , , , , .08, .4, .05] },
        counter: { root: 220, zzfx: [.1, 0, 220, .005, .1, .12, 1] }
    },
    drums: {
        k: [.45, 0, 70, .002, .03, .12, 0, 1, -8],
        // sleigh bells: a bright noisy shake
        j: [.07, 0, 7000, .001, .02, .07, 4, 1, , , , , , , , , , .5, , .5],
        s: [.15, 0, 260, .001, .03, .08, 4, 1]
    },
    drumPatterns: {
        sleigh: ['k', '', 'j', 'j', 's', '', 'j', 'j', 'k', '', 'j', 'j', 's', '', 'j', 'j'],
        fill: ['k', 'j', 'j', 'j', 's', 'j', 'j', 'j', 'k', 'j', 's', 'j', 's', 's', 'j', 'j']
    },
    fills: ['fill'],
    sections: {
        joy: {
            chords: [[0, 4, 7], [9, 12, 16], [5, 9, 12], [7, 11, 14], [0, 4, 7], [9, 12, 16], [2, 5, 9], [7, 11, 14]],
            melody: [
                [[12, 2], null, 12, 14, [16, 2], null, 12, null],
                [[16, 2], null, 14, 12, [9, 4], null, null, null],
                [[17, 2], null, 16, 14, [12, 2], null, 9, null],
                [[11, 2], null, 12, 14, [14, 4], null, null, null],
                [[12, 2], null, 12, 14, [16, 2], null, 19, null],
                [[21, 2], null, 19, 16, [16, 4], null, null, null],
                [[14, 2], null, 17, 16, [14, 2], null, 11, null],
                [[12, 6], null, null, null, null, null, null, null]
            ],
            counter: [],
            bass: 'octaves',
            arp: 'up',
            drums: 'sleigh',
            fill: true,
            variation: 0.2
        }
    },
    cycle: ['joy'],
    afterEpic: 0,
    calm: 'joy',
    epicCycle: ['joy']
};
