/**
 * Finale preview (preview.html): one hero performs a finale on the boss, the
 * way the game plays it at the end of a draw (the finisher scene, then the
 * winner screen), with a replay button. No chat, no config. For StreamOrg's
 * customization page, in an iframe:
 *
 *   preview.html?finale=sword&hero=dwarf&side=melee&lang=pt-BR[&name=Ana][&scene=graveyard][&loop=1][&mute=1][&replay=0][&size=small]
 *
 * mute=1 plays without any sound (the sound code is not even loaded: its
 * library opens an audio context as it loads); replay=0 never shows the replay button
 * (a looping decoration); size=small plays the finale's small version (the
 * one of a winner speaking in the showdown) instead of the full one.
 *
 * Unknown values fall back to the defaults (the default finale, the default
 * hero, melee, the royal scene). A finale that may not be used with that
 * side and hero (finaleRules) shows the default one, as the game would.
 *
 * @author Henrique Cezar
 * @license MIT
 */
const query = new URLSearchParams(location.search);
const side = query.get('side') === 'ranged' ? 'ranged' : 'melee';
const hero = (DRAW_DATA.pools[side] || []).includes(query.get('hero')) ? query.get('hero') : DRAW_GAME.cosmetics.defaultHero;
const finale = DRAW_FINALES[query.get('finale')] ? query.get('finale') : DRAW_GAME.cosmetics.finales[0];
const scene = DRAW_DATA.scenes[query.get('scene')] ? query.get('scene') : 'royal';
const loop = query.get('loop') === '1';
const mute = query.get('mute') === '1';
const showReplay = query.get('replay') !== '0';
const small = query.get('size') === 'small';
/** How long a small finale is given before it counts as over (they run 1.5–2 s after a short pause). */
const SMALL_MS = 3200;

drawSetLanguage(drawPickLanguage(query.get('lang') || navigator.language || 'pt-BR'));
document.documentElement.lang = drawTexts.lang;
const name = (query.get('name') || '').trim().slice(0, 25) || drawT('preview.you');

const stage = document.getElementById('stage');
/** The game draws in here (its shake moves this element; the stage's scale stays on the stage). */
const host = document.getElementById('arena-host');
const replay = document.getElementById('replay');
replay.textContent = drawT('preview.replay');
let sound = null;
if (!mute) {
    const { DrawSound, DRAW_SOUND_DEFAULTS } = await import('./draw_sound.js');
    sound = new DrawSound(DRAW_SOUND_DEFAULTS);
}
let playback = null;
let loopTimer = null;

/** The finale is over: the replay button, and the next round when looping. */
function ended() {
    replay.hidden = !showReplay;
    if (loop) {
        clearTimeout(loopTimer);
        loopTimer = setTimeout(run, small ? 1200 : 3500);
    }
}

/** Plays the finale once: a field of one hero and the boss, straight into the finisher scene. */
function run() {
    clearTimeout(loopTimer);
    replay.hidden = true;
    if (playback) {
        playback.destroy();
    }
    host.textContent = '';
    const result = simulateDraw([{ id: 'you', name, kind: side, hero }], { winners: 1 }, 1);
    playback = new DrawPlayback(host, result, {
        sound,
        scene,
        cosmetics: { you: { melee: hero, ranged: hero, [`finale_${side}`]: finale } },
        onEnd: ended
    });
    if (small) {
        playback.playSmallFinale('you');
        loopTimer = setTimeout(ended, SMALL_MS);
    }
    else {
        playback.playFinisher(['you']);
    }
}

/** Scales the 1280×720 stage to fit the frame. */
function fitStage() {
    stage.style.setProperty('--stage-scale', String(Math.min(window.innerWidth / 1280, window.innerHeight / 720)));
}

fitStage();
window.addEventListener('resize', fitStage);
// browsers keep the sound off until the viewer clicks the frame
if (sound) {
    document.addEventListener('pointerdown', () => sound.unlock());
}
replay.addEventListener('click', () => {
    if (sound) {
        sound.unlock();
    }
    run();
});
run();
