/**
 * Ominous theme (2026-11-30, rewritten creepy): the loop of the dark pact
 * finale, while the ghosts drag the boss into the ground. An original
 * creepy loop, unsettling rather than mournful: a music box arpeggio over
 * diminished and augmented chords (no clear home key) that creep up a half
 * step and back, a thin wavering lead whispering by half steps and tritone
 * leaps between silences, a soft heartbeat (lub-dub, then nothing), a low
 * trembling drone, and a counter line inching by half steps. Same format as
 * BATTLE_SONG (battle_theme.js), played by DrawMusic.
 *
 * @author Henrique Cezar
 * @license MIT
 */

/** The dark pact's loop. */
export const OMINOUS_SONG = {
    bpm: 108,
    /** Played louder than the battle music: it carries the finale. */
    level: 2.2,
    instruments: {
        // a thin sine with a slight warble and an echo, short notes
        lead: { root: 440, zzfx: [.2, 0, 440, .01, .06, .22, 0, 1, , , , , , , 1, , .18, .8, .05, .12] },
        bass: { root: 55, zzfx: [.3, 0, 55, .05, .3, .3, 1] },
        // the drone, trembling slowly
        bassLong: { root: 41.2, zzfx: [.3, 0, 41.2, .5, 1.6, .9, 1, 1, , , , , , , , , , , , .35] },
        // a music box: struck, ringing, a little echo
        arp: { root: 880, zzfx: [.075, 0, 880, .001, .01, .45, 0, 1, , , , , , , , , .12, .3, .12] },
        counter: { root: 110, zzfx: [.12, 0, 110, .15, .35, .4, 1, 1, , , , , , , , , , , , .2] }
    },
    drums: {
        // a muffled heartbeat
        k: [.55, 0, 55, .002, .04, .28, 0, 1, -6]
    },
    drumPatterns: {
        heart: ['k', '', 'k', '', '', '', '', '', '', '', '', '', '', '', '', ''],
        none: Array(16).fill('')
    },
    fills: [],
    sections: {
        dread: {
            // diminished and augmented, creeping a half step up and back; the last bar on the tritone
            chords: [[0, 3, 6], [0, 3, 6], [1, 4, 7], [0, 3, 6], [0, 4, 8], [-1, 3, 7], [0, 3, 6], [6, 9, 12]],
            melody: [
                [12, null, 13, null, 12, null, null, null],
                [null, null, null, null, [18, 2], null, 17, null],
                [13, null, 14, null, 13, null, null, null],
                [null, null, null, null, [19, 2], null, 18, null],
                [12, null, 13, null, 16, null, null, 15],
                [null, null, 14, null, [13, 2], null, null, null],
                [12, null, 13, null, 12, null, 11, null],
                [[6, 4], null, null, null, null, null, null, null]
            ],
            counter: [
                [0, null, null, null, 1, null, null, null],
                [0, null, null, null, -1, null, null, null],
                [1, null, null, null, 2, null, null, null],
                [1, null, null, null, 0, null, null, null],
                [0, null, null, null, 1, null, null, null],
                [-1, null, null, null, 0, null, null, null],
                [0, null, null, null, 1, null, null, null],
                [[6, 8], null, null, null, null, null, null, null]
            ],
            bass: 'long',
            arp: 'up',
            drums: 'heart',
            fill: false,
            variation: 0
        }
    },
    cycle: ['dread'],
    afterEpic: 0,
    calm: 'dread',
    epicCycle: ['dread']
};
