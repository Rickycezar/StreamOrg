/**
 * BossDraw view
 *
 * Draws the boss-battle draw with the sprite engine (engine/sprite.js), the
 * sprite data of draw_sprites_data.js and the texts of draw_lang.js: a tiled arena (stone wall, sand floor,
 * decorations), a column of death toasts on the left, the two sides (ranged
 * and melee, each with its head count), the boss of the current wave with its
 * HP bar, and one hero per entrant — picked at random from the side's pool —
 * with their hearts and their Twitch name colour.
 *
 * DrawLobby is the entry phase: entrants walk in as they join, either on the
 * side they picked or, when they did not pick, on the smaller side at that
 * moment; a player who switches changes outfit and walks to the other group.
 * DrawPlayback plays the timeline of simulateDraw() (draw_sim.js). Neither
 * decides who wins: the lobby only records sides, the playback only shows the
 * events.
 *
 * @author Henrique Cezar
 * @license MIT
 */

/** Pixel scale of the whole arena (tiles, heroes, bosses, HP bar). */
const DRAW_SCALE = DRAW_DATA.scale;

/** Width of a player's slot and height of the box their hero stands in, in screen pixels. */
const DRAW_PLAYER_W = 124;

/** Height of a player's slot (hearts, hero box, name, row gap), and the zooms the armies may use, largest first. */
const DRAW_SLOT_H = 126;
const DRAW_ZOOMS = [1, 0.94, 0.88, 0.82, 0.77, 0.72, 0.67, 0.63, 0.59, 0.55, 0.51, 0.47, 0.43, 0.4, 0.36, 0.33, 0.3];
const DRAW_CLIP_H = 84;

/** How long before a boss attack its target side blinks red, in battle time (ms). */
const DRAW_WARN_MS = 1500;

/** A frame gap longer than this (a hidden tab, a stalled machine) is caught up silently instead of played. */
const DRAW_GAP_MS = 400;

/** Pixel scale of the winner on the final screen. */
const DRAW_CHAMPION_SCALE = 6;

/**
 * A SpriteAnimator for sprite data (an effect drawn in an element the game
 * sizes and places itself). Characters are engine Sprites instead (see
 * dressPlayer), which place themselves by their pivot.
 *
 * @param {HTMLElement} holder - Element that receives the sprite.
 * @param {object} def - Sprite data: { url, w, h, anims }.
 * @param {number} [scale] - Pixel scale.
 * @returns {SpriteAnimator}
 */
function drawCharacter(holder, def, scale = DRAW_SCALE) {
    return SpriteSheet.of(def).animator(holder, scale);
}

/** Starts loading every hero, boss and arena image as the page opens, so none pops in late on stream. */
(function drawPreload() {
    if (typeof Image === 'undefined') {
        return;
    }
    const urls = new Set([DRAW_DATA.background]);
    for (const group of [DRAW_DATA.heroes, DRAW_DATA.bosses, DRAW_DATA.pieces, DRAW_DATA.effects, DRAW_DATA.showdownFx]) {
        for (const item of Object.values(group)) {
            urls.add(item.url);
        }
    }
    drawPreload.images = [...urls].map((url) => {
        const img = new Image();
        img.src = url;
        return img;
    });
})();

/**
 * The hero of a player without one of their own (no profile, or none for
 * that side): the default hero, everyone the same (there are no random
 * heroes).
 *
 * @returns {string} Hero id.
 */
function drawDefaultHero() {
    return DRAW_GAME.cosmetics.defaultHero;
}

/**
 * A profile's hero for a side, when it is one the game has for that side.
 *
 * @param {object|null} look - Profile ({melee, ranged, effect, finale}).
 * @param {string} kind - melee or ranged.
 * @returns {string|null}
 */
function drawLookHero(look, kind) {
    const id = look && look[kind];
    return id && (DRAW_DATA.pools[kind] || []).includes(id) ? id : null;
}

/**
 * The finale a profile plays for a player: the hero's own finale when it
 * has one (DRAW_GAME.cosmetics.heroFinales), else the one chosen for the
 * side they fought on (finale_melee / finale_ranged, else "finale" from an
 * older StreamOrg), when the game has it and it may be used with that side
 * and hero (DRAW_GAME.cosmetics.finaleRules); otherwise null (the default).
 *
 * @param {object|null} look - Profile.
 * @param {string} kind - melee or ranged.
 * @param {string} hero - The hero they fought with.
 * @returns {string|null}
 */
function drawFinaleFor(look, kind, hero) {
    // a hero with a finale of its own always plays it
    const own = (DRAW_GAME.cosmetics.heroFinales || {})[hero];
    if (own && DRAW_FINALES[own]) {
        return own;
    }
    const id = look && (look[`finale_${kind}`] || look.finale);
    if (!id || !DRAW_FINALES[id]) {
        return null;
    }
    const rule = (DRAW_GAME.cosmetics.finaleRules || {})[id] || {};
    return (!rule.sides || rule.sides.includes(kind)) && (!rule.heroes || rule.heroes.includes(hero)) ? id : null;
}

/**
 * Added effects a profile can put on a player: id → builder of the effect
 * element (placed over the player's sprite).
 */
const DRAW_EFFECTS = {
    sparkles: def => drawEffectLook('sparkles', def)
};

/**
 * Builds an added effect from its look (DRAW_GAME.cosmetics.effectLooks, the
 * same description the manifest gives StreamOrg): one sprite per placement,
 * centred on its point from the hero's feet, filtered and twinkling. With
 * `fit`, each copy is sized to cover the hero's body and centred on it.
 *
 * @param {string} id - Effect id.
 * @param {object} [def] - The hero's sprite data (needed by `fit`).
 * @returns {HTMLElement} The effect element (sparkAnimators: its animators).
 */
function drawEffectLook(id, def) {
    const look = DRAW_GAME.cosmetics.effectLooks[id];
    const box = drawEl('div', `draw-effect draw-effect-${id}`);
    const fx = DRAW_DATA.effects[look.fx];
    const fit = look.fit && def ? drawEffectFit(look, fx, def) : null;
    const scale = fit ? fit.scale : look.scale;
    box.sparkAnimators = [];
    for (const place of look.placements) {
        // where the frame's middle goes (from the feet): with fit, the content's middle lands on the body's
        // (the placement's x, y are the fallback for renderers without fit; only its delay counts here)
        const [cx, cy] = fit ? [fit.x, fit.y] : [place.x, place.y];
        const spark = drawEl('div', 'draw-effect-spark');
        Object.assign(spark.style, {
            left: `${Math.round(cx - fx.w * scale / 2)}px`,
            top: `${Math.round(cy - fx.h * scale / 2)}px`,
            width: `${fx.w * scale}px`,
            height: `${fx.h * scale}px`,
            filter: look.filter
        });
        if (spark.animate) {
            spark.animate(look.twinkle.keyframes, { duration: look.twinkle.ms, delay: place.delayMs, easing: look.twinkle.easing,
                iterations: Infinity, fill: 'backwards' });
        }
        box.appendChild(spark);
        box.sparkAnimators.push(drawCharacter(spark, fx, scale).playAnimation('play'));
    }
    return box;
}

/**
 * The size and place of a `fit: body` effect on one hero: the scale that
 * makes the effect's drawn content cover the hero's idle box `cover` times,
 * and where the frame's middle goes (from the feet, game pixels at
 * heroScale) so the content's middle sits on the body's.
 *
 * @param {object} look - Effect look.
 * @param {object} fx - The effect's sprite data.
 * @param {object} def - The hero's sprite data.
 * @returns {{scale: number, x: number, y: number}}
 */
function drawEffectFit(look, fx, def) {
    const sheet = SpriteSheet.of(def);
    const [bx, by, bw, bh] = sheet.idleBox();
    const feet = sheet.pivot('feet');
    const [cx, cy, cw, ch] = fx.anims.play.box || [0, 0, fx.w, fx.h];
    const scale = Math.max(1, Math.round(look.fit.cover * Math.max(bw / cw, bh / ch) * look.heroScale));
    const mirror = def.faces === 'left' ? -1 : 1;
    return {
        scale,
        x: mirror * (bx + bw / 2 - feet.x) * look.heroScale - (cx + cw / 2 - fx.w / 2) * scale,
        y: (by + bh / 2 - feet.y) * look.heroScale - (cy + ch / 2 - fx.h / 2) * scale
    };
}

/**
 * The boss of a wave: the bosses take turns, and each round of turns after
 * the first is tinted so a returning boss looks like a stronger variant.
 *
 * @param {number} cycle - Wave number, from 1.
 * @returns {{id: string, tint: number}}
 */
function drawBossFor(cycle) {
    const order = DRAW_DATA.bossCycle;
    return { id: order[(cycle - 1) % order.length], tint: Math.floor((cycle - 1) / order.length) };
}

/**
 * A boss's name: its own, or the streamer's custom name numbered by wave
 * ("Name (1)", "Name (2)"…).
 *
 * @param {string} id - Boss id.
 * @param {number} cycle - Wave number.
 * @param {string} [custom] - Custom name.
 * @returns {string}
 */
function drawBossName(id, cycle, custom) {
    return custom ? `${custom} (${cycle})` : drawT(`boss.${id}`);
}

/**
 * The boss label over the HP bar.
 *
 * @param {string} id - Boss id.
 * @param {number} cycle - Wave number.
 * @param {string} [custom] - Custom name.
 * @returns {string}
 */
function drawBossLabel(id, cycle, custom) {
    return custom ? drawBossName(id, cycle, custom) : drawT('boss.label', { n: cycle, name: drawBossName(id, cycle) });
}

/** Most hearts drawn one by one; above it a player shows one heart and "hp/max". */
const DRAW_HEART_ICONS = 5;

/** Side labels, in the order the sides are drawn (left to right). */
const DRAW_SIDES = [['ranged'], ['melee']];

/**
 * How much an element is scaled on screen (the stage is scaled to fit its
 * frame): its on-screen width over its layout width; 1 while either is
 * unknown (not laid out yet, or shown at zero size), never 0, which would
 * turn every position computed from it into NaN.
 *
 * @param {HTMLElement} el
 * @returns {number}
 */
function drawScreenScale(el) {
    const width = el.offsetWidth;
    const shown = el.getBoundingClientRect().width;
    return width && shown ? shown / width : 1;
}

/** Twitch's colours for users who never chose one. */
const DRAW_TWITCH_COLORS = ['#FF0000', '#0000FF', '#008000', '#B22222', '#FF7F50', '#9ACD32', '#FF4500',
    '#2E8B57', '#DAA520', '#D2691E', '#5F9EA0', '#1E90FF', '#FF69B4', '#8A2BE2', '#00FF7F'];

/**
 * A Twitch name colour that reads well on the dark arena: the user's colour
 * (or a default one picked from the name, as Twitch does for users without
 * one) mixed with white until it is light enough.
 *
 * @param {string} name - Display name.
 * @param {string|null} color - Twitch colour (#RRGGBB), if any.
 * @returns {string} CSS colour.
 */
function drawNameColor(name, color) {
    let hex = /^#?[0-9a-f]{6}$/i.test(color || '') ? color.replace('#', '') : null;
    if (!hex) {
        let hash = 0;
        for (const ch of name.toLowerCase()) {
            hash = (hash * 31 + ch.charCodeAt(0)) >>> 0;
        }
        hex = DRAW_TWITCH_COLORS[hash % DRAW_TWITCH_COLORS.length].slice(1);
    }
    let rgb = [0, 2, 4].map(i => parseInt(hex.slice(i, i + 2), 16));
    const luminance = (c) => {
        const [r, g, b] = c.map(v => {
            const s = v / 255;
            return s <= 0.03928 ? s / 12.92 : ((s + 0.055) / 1.055) ** 2.4;
        });
        return 0.2126 * r + 0.7152 * g + 0.0722 * b;
    };
    for (let i = 0; i < 10 && luminance(rgb) < 0.2; i++) {
        rgb = rgb.map(v => Math.round(v + (255 - v) * 0.2));
    }
    return `rgb(${rgb.join(',')})`;
}

/**
 * Turns a pixel map into an SVG data URL (one rect per filled pixel).
 *
 * @param {string[]} rows - Pixel rows; any character other than '.' is a key of `colors`.
 * @param {Object<string, string>} colors - Colour of each character.
 * @returns {string}
 */
function drawPixelIcon(rows, colors) {
    const w = rows[0].length;
    const h = rows.length;
    let rects = '';
    rows.forEach((row, y) => {
        [...row].forEach((ch, x) => {
            if (ch !== '.') {
                rects += `<rect x="${x}" y="${y}" width="1" height="1" fill="${colors[ch]}"/>`;
            }
        });
    });
    const svg = `<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 ${w} ${h}" shape-rendering="crispEdges">${rects}</svg>`;
    return `url("data:image/svg+xml,${encodeURIComponent(svg)}")`;
}

/** Pixel icons drawn in code until real sprites arrive (see SPRITES_NEEDED.md). */
const DRAW_ICONS = {
    heart: drawPixelIcon(['.##.##.', '#######', '#######', '.#####.', '..###..', '...#...'], { '#': '#e52521' }),
    heartEmpty: drawPixelIcon(['.##.##.', '#..#..#', '#.....#', '.#...#.', '..#.#..', '...#...'], { '#': '#6b2a2e' }),
    shield: drawPixelIcon(['.#####.', '#=====#', '#=====#', '#=====#', '.#===#.', '..#=#..', '...#...'], { '#': '#24557d', '=': '#8fd0ff' }),
    shieldEmpty: drawPixelIcon(['.#####.', '#.....#', '#.....#', '#.....#', '.#...#.', '..#.#..', '...#...'], { '#': '#3b5068' }),
    skull: drawPixelIcon(['.#####.', '#######', '#..#..#', '#######', '.##.##.', '.#####.', '.#.#.#.'], { '#': '#f1ede4' })
};

/**
 * Builds a DOM element.
 *
 * @param {string} tag - Tag name.
 * @param {string} [className] - Classes.
 * @param {string} [text] - Text content (never HTML).
 * @returns {HTMLElement}
 */
function drawEl(tag, className, text) {
    const el = document.createElement(tag);
    if (className) {
        el.className = className;
    }
    if (text !== undefined) {
        el.textContent = text;
    }
    return el;
}

/**
 * The arena shared by the lobby and the playback: toasts, sides, boss, banner.
 */
class DrawArena {
    /**
     * @param {HTMLElement} root - Element that receives the arena (emptied first).
     * @param {string} [scene] - Scene of DRAW_DATA.scenes (default: the royal arena).
     */
    constructor(root, scene) {
        this.root = root;
        this.scene = DRAW_DATA.scenes[scene] || DRAW_DATA.scenes.royal;
        this.animators = [];
        /** Battle speed: animators tracked later start at it (see track). */
        this.rate = 1;
        root.textContent = '';
        this.el = drawEl('div', 'draw-arena');
        this.el.style.setProperty('--icon-heart', DRAW_ICONS.heart);
        this.el.style.setProperty('--icon-heart-empty', DRAW_ICONS.heartEmpty);
        this.el.style.setProperty('--icon-skull', DRAW_ICONS.skull);
        this.el.style.setProperty('--icon-shield', DRAW_ICONS.shield);
        this.el.style.setProperty('--icon-shield-empty', DRAW_ICONS.shieldEmpty);
        this._buildScenery();
        this.toasts = drawEl('div', 'draw-toasts');
        this.army = drawEl('div', 'draw-army');
        this.sides = {};
        for (const [kind] of DRAW_SIDES) {
            const side = drawEl('div', `draw-side draw-side-${kind}`);
            const head = drawEl('div', 'draw-side-head');
            const name = drawEl('span', 'draw-side-name', drawT(`side.${kind}`));
            const count = drawEl('span', 'draw-side-count', '0');
            head.append(name, count);
            const body = drawEl('div', 'draw-side-body');
            side.append(head, body);
            this.army.appendChild(side);
            this.sides[kind] = { el: side, body, count };
        }

        this.bossZone = drawEl('div', 'draw-boss-zone');
        this.bossLabel = drawEl('div', 'draw-boss-label');
        const bar = this._buildHpBar();
        this.bossBody = drawEl('div', 'draw-boss');
        this.bossSprite = null;
        this.bossZone.append(this.bossLabel, bar, this.bossBody);
        this.boss = null;
        this.setBoss(drawBossFor(1));

        this.banner = drawEl('div', 'draw-banner');
        this.el.append(this.toasts, this.army, this.bossZone, this.banner);
        root.appendChild(this.el);
        this.zoom = 1;
    }

    /**
     * Creates a player's hero and puts it at the end of its side.
     *
     * @param {{id: string, name: string, color?: string, kind: string, hero?: string, bonus?: number}} p - Player; a hero is
     *     picked for the side when missing; bonus adds hearts (subscriber rules).
     * @param {number} hitsPerPlayer - Hearts everyone has.
     * @returns {object} Player state: el, clip, hearts, animator, hero, kind, hp, dead.
     */
    addPlayer(p, hitsPerPlayer) {
        const el = drawEl('div', `draw-player draw-${p.kind}`);
        const clip = drawEl('div', 'draw-clip');
        const hearts = drawEl('div', 'draw-hearts');
        const shields = drawEl('div', 'draw-shields');
        const name = drawEl('div', 'draw-name', p.name);
        const color = drawNameColor(p.name, p.color);
        name.style.color = color;
        el.append(shields, hearts, clip, name);
        this.sides[p.kind].body.appendChild(el);

        const max = Math.max(1, hitsPerPlayer + Math.floor(Number(p.bonus) || 0));
        const state = { id: p.id, name: p.name, color, el, clip, sprite: null, hearts, shields, animator: null, kind: p.kind,
            hp: max, max, bonus: max - hitsPerPlayer, dead: false };
        this.dressPlayer(state, DRAW_DATA.heroes[p.hero] ? p.hero : drawDefaultHero());
        this.renderHearts(state);
        return state;
    }

    /**
     * Puts a profile's added effect on a player (or removes it).
     *
     * @param {object} state - Player state.
     * @param {string|null} id - Effect id from DRAW_EFFECTS.
     */
    setEffect(state, id) {
        if (state.effectEl) {
            for (const anim of state.effectEl.sparkAnimators || []) {
                anim.destroy();
                this.animators = this.animators.filter(a => a !== anim);
            }
            state.effectEl.remove();
            state.effectEl = null;
        }
        state.effect = DRAW_EFFECTS[id] ? id : null;
        if (!state.effect) {
            return;
        }
        state.effectEl = DRAW_EFFECTS[id](state.def);
        for (const anim of state.effectEl.sparkAnimators || []) {
            this.track(anim);
        }
        state.el.appendChild(state.effectEl);
    }

    /**
     * Puts a hero on a player: the sprite stands with its feet (its pivot)
     * at the bottom centre of the player's box, mirrored when the art faces
     * left (players face the boss, on the right).
     *
     * @param {object} state - Player state.
     * @param {string} heroId - Hero of DRAW_DATA.heroes.
     */
    dressPlayer(state, heroId) {
        const def = DRAW_DATA.heroes[heroId];
        if (state.sprite) {
            state.sprite.destroy();
            this.animators = this.animators.filter(a => a !== state.animator);
        }
        const bh = (def.anims.idle.box || [0, 0, def.w, def.h])[3];
        state.el.style.setProperty('--hearts-drop', `${Math.max(0, Math.round(DRAW_CLIP_H - bh * DRAW_SCALE - 3))}px`);
        state.sprite = new Sprite(state.clip, def, { scale: DRAW_SCALE, flip: def.faces === 'left', at: [DRAW_PLAYER_W / 2, DRAW_CLIP_H],
            className: 'draw-sprite' });
        state.animator = state.sprite.animator;
        state.animator.playAnimation('idle');
        this.track(state.animator);
        state.hero = heroId;
        state.def = def;
        // an effect sized to the hero follows the new one
        if (state.effect) {
            this.setEffect(state, state.effect);
        }
    }

    /**
     * Shows the boss of a wave (swapping the sprite when the boss changes).
     *
     * @param {{id: string, tint: number}} which - From drawBossFor().
     */
    setBoss(which) {
        const def = DRAW_DATA.bosses[which.id];
        if (this.bossId !== which.id) {
            if (this.bossSprite) {
                this.bossSprite.destroy();
                this.animators = this.animators.filter(a => a !== this.boss);
            }
            const [, , bw, bh] = SpriteSheet.of(def).idleBox();
            Object.assign(this.bossBody.style, { width: `${bw * DRAW_SCALE}px`, height: `${bh * DRAW_SCALE}px` });
            this.bossBody.classList.toggle('draw-flip', def.faces === 'right');
            // the idle pose's box fills the boss box (the boss's HP bar and hit area are sized to it)
            this.bossSprite = new Sprite(this.bossBody, def, { scale: DRAW_SCALE, pivot: 'box', className: 'draw-sprite' });
            this.boss = this.bossSprite.animator;
            this.boss.playAnimation('idle');
            this.track(this.boss);
            this.bossId = which.id;
            this.bossDef = def;
        }
        this.bossBody.style.filter = which.tint > 0 ? `hue-rotate(${which.tint * 70}deg) saturate(${1 + which.tint * 0.15})` : '';
    }

    /**
     * Keeps an animator with the arena: freed with it, and playing at the
     * battle speed, or always at 1× when it belongs to a real-time scene (the
     * showdown, the finisher, the winner screen ignore the battle speed).
     *
     * @param {SpriteAnimator} animator
     * @param {boolean} [realTime]
     * @returns {SpriteAnimator}
     */
    track(animator, realTime = false) {
        animator.realTime = realTime;
        animator.setPlaybackRate(realTime ? 1 : this.rate);
        this.animators.push(animator);
        return animator;
    }

    /**
     * An element showing an arena piece (a cut image of imagens/arena/) at the arena's scale.
     *
     * @param {string} name - Piece name.
     * @param {string} className - Classes.
     * @param {object} [style] - Extra inline styles.
     * @returns {HTMLElement}
     */
    piece(name, className, style = {}) {
        const p = DRAW_DATA.pieces[name];
        const el = drawEl('div', className);
        Object.assign(el.style, {
            backgroundImage: `url("${p.url}")`,
            backgroundSize: `${p.w * DRAW_SCALE}px ${p.h * DRAW_SCALE}px`,
            width: `${p.w * DRAW_SCALE}px`,
            height: `${p.h * DRAW_SCALE}px`
        }, style);
        return el;
    }

    /**
     * Swaps the scene (when the streamer picks another in the lobby).
     *
     * @param {string} scene - Scene of DRAW_DATA.scenes.
     */
    setScene(scene) {
        this.scene = DRAW_DATA.scenes[scene] || DRAW_DATA.scenes.royal;
        const old = this.el.querySelector('.draw-scenery');
        const before = old ? old.nextSibling : this.el.firstChild;
        if (old) {
            old.remove();
        }
        this._buildScenery(before);
    }

    /**
     * The tiled scene behind everything (DRAW_DATA.scenes): the sky (a CSS
     * background, or a tile repeated), decorations behind the wall, the wall
     * strip along the back (and what hangs off it onto the floor, in step
     * with it), the floor, and the decorations in front. A
     * decoration stands on the line where the wall meets the floor ("line",
     * dy pixels above it) or on the floor ("floor", y from the bottom);
     * animated ones play their frames in a loop.
     */
    _buildScenery(before = null) {
        const scene = this.scene;
        if (scene.skyTile) {
            const tile = DRAW_DATA.pieces[scene.skyTile];
            this.el.style.background = `#111 url("${tile.url}") 0 0 / ${tile.w * DRAW_SCALE}px ${tile.h * DRAW_SCALE}px repeat`;
        }
        else {
            this.el.style.background = scene.sky;
        }
        const scenery = drawEl('div', 'draw-scenery');
        const decor = (d) => {
            const p = DRAW_DATA.pieces[d.piece];
            const style = { bottom: d.anchor === 'floor' ? d.y : `calc(54% + ${d.dy || 0}px)` };
            if (d.right) {
                style.right = d.right;
            }
            else {
                style.left = d.left;
            }
            if (p.frames) {
                Object.assign(style, {
                    backgroundSize: `${p.w * p.frames * DRAW_SCALE}px ${p.h * DRAW_SCALE}px`,
                    animation: `draw-strip ${p.frames * p.ms}ms steps(${p.frames}) infinite`
                });
            }
            const el = this.piece(d.piece, `draw-deco${d.flip ? ' draw-flip' : ''}`, style);
            if (p.frames) {
                el.style.setProperty('--strip-end', `${-p.w * p.frames * DRAW_SCALE}px`);
            }
            return el;
        };
        for (const d of scene.decor.filter(x => x.back)) {
            scenery.appendChild(decor(d));
        }
        scenery.append(this.piece(scene.wall, 'draw-wall', { width: '' }), this.piece(scene.floor, 'draw-floor', { width: '', height: '' }));
        if (scene.wallFoot) {
            scenery.appendChild(this.piece(scene.wallFoot, 'draw-wall-foot', { width: '' }));
        }
        for (const d of scene.decor.filter(x => !x.back)) {
            scenery.appendChild(decor(d));
        }
        if (scene.shade) {
            const shade = drawEl('div', 'draw-shade');
            shade.style.background = scene.shade;
            scenery.appendChild(shade);
        }
        this.el.insertBefore(scenery, before);
    }

    /** The boss HP bar from the UI art: gold frame, red fill inside it, horned-skull emblem, HP text. */
    _buildHpBar() {
        const frame = DRAW_DATA.pieces.hp_frame;
        const fill = DRAW_DATA.pieces.hp_fill;
        const bar = this.piece('hp_frame', 'draw-hp');
        const track = drawEl('div', 'draw-hp-track');
        Object.assign(track.style, {
            left: `${((frame.w - fill.w) / 2) * DRAW_SCALE}px`,
            top: `${((frame.h - fill.h) / 2) * DRAW_SCALE}px`,
            width: `${fill.w * DRAW_SCALE}px`,
            height: `${fill.h * DRAW_SCALE}px`
        });
        this.bossFill = this.piece('hp_fill', 'draw-hp-fill', { width: '100%' });
        track.appendChild(this.bossFill);
        const emblem = this.piece('hp_emblem', 'draw-hp-emblem');
        this.bossHpText = drawEl('div', 'draw-hp-text');
        bar.append(track, emblem, this.bossHpText);
        return bar;
    }

    /**
     * Draws a player's hearts as pixel icons.
     *
     * @param {object} state - Player state.
     */
    renderHearts(state) {
        const shieldsMax = Math.max(0, state.bonus || 0);
        const heartsMax = state.max - shieldsMax;
        const shieldsLeft = Math.max(0, state.hp - heartsMax);
        const heartsLeft = Math.min(state.hp, heartsMax);
        this._renderRow(state.hearts, 'draw-heart', heartsLeft, heartsMax);
        this._renderRow(state.shields, 'draw-shield', shieldsLeft, shieldsMax);
    }

    /**
     * One row of icons, full then empty; above DRAW_HEART_ICONS one icon and "left/max".
     *
     * @param {HTMLElement} row
     * @param {string} kind - draw-heart or draw-shield.
     * @param {number} left - Still full.
     * @param {number} max - In all.
     */
    _renderRow(row, kind, left, max) {
        row.textContent = '';
        if (max > DRAW_HEART_ICONS) {
            row.append(drawEl('span', left > 0 ? kind : `${kind} ${kind}-empty`), drawEl('span', 'draw-heart-count', `${left}/${max}`));
            return;
        }
        for (let i = 0; i < max; i++) {
            row.appendChild(drawEl('span', i < left ? kind : `${kind} ${kind}-empty`));
        }
    }

    /**
     * Shows the head count of each side.
     *
     * @param {{melee: number, ranged: number}} counts - Players per side.
     */
    setCounts(counts) {
        for (const [kind] of DRAW_SIDES) {
            this.sides[kind].count.textContent = String(counts[kind] || 0);
        }
    }

    /**
     * Sizes the armies to the sand: each side gets width in proportion to its
     * head count, and the zoom is the largest of DRAW_ZOOMS at which both
     * sides' rows fit the space below the wall.
     *
     * @param {{melee: number, ranged: number}|number} counts - Players per side (or a total, split evenly).
     */
    fitArmy(counts) {
        const n = typeof counts === 'number' ? { melee: Math.ceil(counts / 2), ranged: Math.floor(counts / 2) } : counts;
        for (const [kind] of DRAW_SIDES) {
            this.sides[kind].el.style.flex = `${Math.max(1, n[kind] || 0)} 1 0`;
        }
        const scale = drawScreenScale(this.el);
        const arena = this.el.getBoundingClientRect();
        const armyBox = this.army.getBoundingClientRect();
        const width = armyBox.width / scale;
        const height = (arena.bottom - armyBox.top) / scale - 30;
        const slotH = DRAW_SLOT_H;
        const total = (n.melee || 0) + (n.ranged || 0);
        let zoom = DRAW_ZOOMS[DRAW_ZOOMS.length - 1];
        for (const z of DRAW_ZOOMS) {
            const fits = DRAW_SIDES.every(([kind]) => {
                const count = n[kind] || 0;
                if (!count || !width || !height) {
                    return true;
                }
                const sideW = (width - 24) * (Math.max(1, count) / Math.max(1, total)) / z;
                const perRow = Math.max(1, Math.floor(sideW / DRAW_PLAYER_W));
                return (Math.ceil(count / perRow) * slotH + 22) * z <= height;
            });
            if (fits) {
                zoom = z;
                break;
            }
        }
        this.zoom = zoom;
        this.army.style.zoom = String(zoom);
        this.army.style.setProperty('--army-zoom', String(zoom));
    }

    /**
     * Shows a "💀 name" toast in the left column, fading out after a while.
     *
     * @param {object} state - Player state (name and colour).
     * @param {number} [ms] - How long it stays, in real time.
     */
    deathToast(state, ms = 3500) {
        const toast = drawEl('div', 'draw-toast');
        toast.appendChild(drawEl('span', 'draw-skull'));
        const name = drawEl('span', 'draw-toast-name', state.name);
        name.style.color = state.color;
        toast.appendChild(name);
        toast.style.setProperty('--toast-ms', `${ms}ms`);
        this.toasts.prepend(toast);
        while (this.toasts.children.length > 8) {
            this.toasts.lastElementChild.remove();
        }
        setTimeout(() => toast.remove(), ms);
    }

    /**
     * Shows a short banner over the arena.
     *
     * @param {string} text - Banner text.
     * @param {number} [ms] - How long, in real time.
     */
    showBanner(text, ms = 2200) {
        this.banner.textContent = text;
        this.banner.classList.remove('draw-banner-show');
        void this.banner.offsetWidth;
        this.banner.classList.add('draw-banner-show');
        clearTimeout(this._bannerTimer);
        this._bannerTimer = setTimeout(() => this.banner.classList.remove('draw-banner-show'), ms);
    }

    /** Frees every sprite and empties the root. */
    destroy() {
        clearTimeout(this._bannerTimer);
        for (const a of this.animators) {
            a.destroy();
        }
        this.animators = [];
        this.root.textContent = '';
    }
}

/**
 * The entry phase: entrants join (with or without a side), may switch, and
 * the streamer locks it to start the draw.
 *
 * Players stand on a layer over the army and walk, frame by frame, towards a
 * slot computed like the battle's layout (rows of 80 px, centred), so any
 * number of joins and switches at once just retarget the walkers instead of
 * making them jump.
 */
class DrawLobby {
    /**
     * @param {HTMLElement} root - Element that receives the arena.
     * @param {object} [options]
     * @param {number} [options.hitsPerPlayer] - Hearts to draw.
     * @param {DrawSound} [options.sound] - Sound player; silent without it.
     * @param {Function} [options.onChange] - Called with the counts after every change.
     */
    constructor(root, options = {}) {
        this.arena = new DrawArena(root, options.scene);
        this.arena.el.classList.add('draw-lobby');
        this.layer = drawEl('div', 'draw-layer');
        this.arena.army.appendChild(this.layer);
        this.hitsPerPlayer = options.hitsPerPlayer || 2;
        this.sound = options.sound || null;
        this.onChange = options.onChange || null;
        /** A player's profile from StreamOrg, when known: id → {melee, ranged, effect, finale} or null. */
        this.lookFor = options.lookFor || (() => null);
        this.players = new Map();
        this.kicked = new Set();
        this.kickedNames = new Map();
        this.order = { melee: [], ranged: [] };
        /** Join counter: each new entrant's place in line (kept when they switch sides). */
        this.joinSeq = 0;
        this.walkPxPerSecond = 240;
        this.slotWidth = DRAW_PLAYER_W;
        this.slotHeight = null;
        this._rafId = null;
        this._onResize = () => {
            this.arena.fitArmy(this.counts());
            this._layout();
        };
        window.addEventListener('resize', this._onResize);
        this.arena.bossLabel.textContent = drawBossLabel(this.arena.bossId, 1, options.bossName);
        this.arena.bossHpText.textContent = drawT('boss.waiting');
        this._changed();
    }

    /** Players per side. */
    counts() {
        return { melee: this.order.melee.length, ranged: this.order.ranged.length };
    }

    /**
     * An entrant joins, or, when already in, picks a side.
     *
     * @param {{name: string, login?: string, color?: string, side?: string|null, tier?: number, vip?: boolean, bonus?: number}} entry -
     *     side is 'melee', 'ranged' or empty for no pick; tier (0–3) and vip come from the chat badges; bonus adds hearts.
     * @param {object} [options]
     * @param {boolean} [options.instant] - No walking or sound (bulk adds).
     * @returns {string} 'joined', 'switched', 'same' or 'kicked' (removed this round, cannot rejoin).
     */
    join(entry, options = {}) {
        const id = (entry.login || entry.name).trim().toLowerCase();
        if (this.kicked.has(id)) {
            return 'kicked';
        }
        const side = entry.side === 'melee' || entry.side === 'ranged' ? entry.side : null;
        const existing = this.players.get(id);
        if (existing) {
            if (entry.color) {
                existing.color = drawNameColor(existing.name, entry.color);
                existing.el.querySelector('.draw-name').style.color = existing.color;
                existing.rawColor = entry.color;
            }
            if (!side) {
                return 'same';
            }
            existing.picked = true;
            if (side === existing.kind) {
                return 'same';
            }
            this._switch(existing, side, options.instant);
            return 'switched';
        }

        let kind = side;
        if (!kind) {
            const c = this.counts();
            kind = c.melee === c.ranged ? (Math.random() < 0.5 ? 'melee' : 'ranged') : (c.melee < c.ranged ? 'melee' : 'ranged');
        }
        const look = this.lookFor(id);
        const lookHero = drawLookHero(look, kind);
        const state = this.arena.addPlayer({ id, name: entry.name.trim(), color: entry.color, kind,
            hero: lookHero || (entry.fromLook ? null : entry.hero), bonus: entry.bonus }, this.hitsPerPlayer);
        state.heroFromLook = !!lookHero;
        this.arena.setEffect(state, look && look.effect);
        state.picked = !!side;
        state.joined = Number.isFinite(entry.joined) ? entry.joined : ++this.joinSeq;
        this.joinSeq = Math.max(this.joinSeq, state.joined);
        state.tier = Math.max(0, Math.min(3, Math.floor(Number(entry.tier) || 0)));
        state.vip = !!entry.vip;
        state.mod = !!entry.mod;
        state.badges = Object.assign({}, entry.badges || {});
        state.extra = entry.extra || 0;
        state.fromList = !!entry.fromList;
        state.rawColor = entry.color || null;
        state.x = null;
        state.y = null;
        state.moving = false;
        this.layer.appendChild(state.el);
        state.el.addEventListener('click', () => this._clickPlayer(state));
        this.players.set(id, state);
        this.order[kind].push(state);
        this.arena.fitArmy(this.counts());
        this._layout();
        if (options.instant) {
            state.x = state.tx;
            state.y = state.ty;
        }
        else {
            state.x = -this.slotWidth - 20;
            state.y = state.ty;
            if (this.sound) {
                this.sound.play('join');
            }
        }
        this._place(state);
        this._wake();
        this._changed();
        return 'joined';
    }

    /**
     * The entrants in the order they stand on the field, ready for simulateDraw().
     *
     * @returns {Array<{id: string, name: string, color: string|null, kind: string, picked: boolean, hero: string, tier: number,
     *     vip: boolean, bonus: number, joined: number}>}
     */
    entrants() {
        const out = [];
        for (const [kind] of DRAW_SIDES) {
            for (const p of this.order[kind]) {
                out.push({ id: p.id, name: p.name, color: p.rawColor, kind: p.kind, picked: p.picked, hero: p.hero,
                    tier: p.tier, vip: p.vip, bonus: p.bonus, extra: p.extra, fromList: p.fromList, joined: p.joined, badges: p.badges, mod: p.mod,
                    fromLook: p.heroFromLook });
            }
        }
        return out;
    }

    /**
     * A click on a player opens the kick confirmation over them (Remove,
     * and Cancel under it); clicking the player again closes it.
     *
     * @param {object} state - Player state.
     */
    _clickPlayer(state) {
        if (this.kickOpen === state) {
            this._closeKick();
            return;
        }
        this._closeKick();
        const menu = drawEl('div', 'draw-kick-menu');
        const remove = drawEl('button', 'draw-kick-yes', drawT('player.kick'));
        const cancel = drawEl('button', 'draw-kick-no', drawT('player.kick_cancel'));
        remove.type = 'button';
        cancel.type = 'button';
        remove.addEventListener('click', (e) => {
            e.stopPropagation();
            this._closeKick();
            this.kick(state.id);
        });
        cancel.addEventListener('click', (e) => {
            e.stopPropagation();
            this._closeKick();
        });
        menu.append(remove, cancel);
        state.el.appendChild(menu);
        state.el.classList.add('draw-kick-armed');
        this.kickOpen = state;
        this.kickMenu = menu;
    }

    /** Closes the kick confirmation, if one is open. */
    _closeKick() {
        if (!this.kickOpen) {
            return;
        }
        this.kickMenu.remove();
        this.kickOpen.el.classList.remove('draw-kick-armed');
        this.kickOpen = null;
        this.kickMenu = null;
    }

    /**
     * A player's profile arrived (or changed): their hero for the current
     * side and their added effect.
     *
     * @param {string} id - Player id.
     */
    restyle(id) {
        const state = this.players.get(id);
        if (!state) {
            return;
        }
        const look = this.lookFor(id);
        const hero = drawLookHero(look, state.kind) || (state.heroFromLook ? drawDefaultHero() : null);
        if (hero && hero !== state.hero) {
            this.arena.dressPlayer(state, hero);
            if (state.moving) {
                state.animator.stop().playAnimation('walk');
            }
        }
        state.heroFromLook = !!drawLookHero(look, state.kind);
        this.arena.setEffect(state, look && look.effect);
    }

    /**
     * Lets kicked players join again.
     *
     * @param {string[]} [ids] - Who (everyone kicked when missing).
     */
    unkick(ids) {
        for (const id of ids || [...this.kicked]) {
            this.kicked.delete(id);
            this.kickedNames.delete(id);
        }
        this._changed();
    }

    /**
     * Kicked players, to show and undo.
     *
     * @returns {Array<{id: string, name: string}>}
     */
    kickedList() {
        return [...this.kicked].map(id => ({ id, name: this.kickedNames.get(id) || id }));
    }

    /**
     * Removes a player (in a puff) and keeps them out until the next entry phase.
     *
     * @param {string} id - Player id (lowercase name).
     */
    kick(id) {
        const state = this.players.get(id);
        if (!state) {
            return;
        }
        this.kicked.add(id);
        this.kickedNames.set(id, state.name);
        this.remove(id);
    }

    /**
     * Takes a player off the field (in a puff), without listing them as
     * kicked: someone who can no longer enter (StreamOrg now excludes them).
     *
     * @param {string} id - Player id (lowercase name).
     */
    remove(id) {
        const state = this.players.get(id);
        if (!state) {
            return;
        }
        this.arena.setEffect(state, null);
        this.players.delete(id);
        clearTimeout(state.switchTimer);
        this.order[state.kind] = this.order[state.kind].filter(p => p !== state);
        state.el.classList.remove('draw-kick-armed');
        state.el.appendChild(drawEl('div', 'draw-poof'));
        if (this.sound) {
            this.sound.play('switch');
        }
        setTimeout(() => {
            state.sprite.destroy();
            this.arena.animators = this.arena.animators.filter(a => a !== state.animator);
            state.el.remove();
        }, 250);
        this.arena.fitArmy(this.counts());
        this._layout();
        this._wake();
        this._changed();
    }

    /** Removes everyone. */
    clear() {
        for (const p of this.players.values()) {
            clearTimeout(p.switchTimer);
            p.sprite.destroy();
            p.el.remove();
        }
        // what goes with the players (their effects' sparks) must stop ticking on the shared clock too
        for (const a of this.arena.animators) {
            if (a !== this.arena.boss) {
                a.destroy();
            }
        }
        this.arena.animators = this.arena.animators.filter(a => a === this.arena.boss);
        this.players.clear();
        this.order = { melee: [], ranged: [] };
        this.arena.fitArmy(0);
        this._layout();
        this._changed();
    }

    /** Frees everything. */
    destroy() {
        cancelAnimationFrame(this._rafId);
        this._rafId = null;
        window.removeEventListener('resize', this._onResize);
        for (const p of this.players.values()) {
            clearTimeout(p.switchTimer);
        }
        this.arena.destroy();
        this.players.clear();
    }

    /** Updates the head counts and tells the page. */
    _changed() {
        const counts = this.counts();
        this.arena.setCounts(counts);
        if (this.onChange) {
            this.onChange(counts);
        }
    }

    /**
     * Changes a player's outfit, then walks them to the other group.
     *
     * @param {object} state - Player state.
     * @param {string} kind - New side.
     * @param {boolean} [instant] - Skip the animation.
     */
    _switch(state, kind, instant) {
        const move = () => {
            this.order[state.kind] = this.order[state.kind].filter(p => p !== state);
            state.kind = kind;
            this.order[kind].push(state);
            this.arena.fitArmy(this.counts());
            this._layout();
            this._wake();
            this._changed();
        };
        const dress = () => {
            state.el.classList.remove('draw-melee', 'draw-ranged');
            state.el.classList.add(`draw-${kind}`);
            const lookHero = drawLookHero(this.lookFor(state.id), kind);
            this.arena.dressPlayer(state, lookHero || drawDefaultHero());
            state.heroFromLook = !!lookHero;
            if (state.moving) {
                state.animator.stop().playAnimation('walk');
            }
        };
        clearTimeout(state.switchTimer);
        if (instant) {
            dress();
            move();
            state.x = state.tx;
            state.y = state.ty;
            this._place(state);
            return;
        }
        const poof = drawEl('div', 'draw-poof');
        state.el.appendChild(poof);
        if (this.sound) {
            this.sound.play('switch');
        }
        setTimeout(dress, 180);
        setTimeout(() => poof.remove(), 500);
        state.switchTimer = setTimeout(() => {
            if (this.players.get(state.id) === state && state.kind !== kind) {
                move();
            }
        }, 420);
    }

    /**
     * Works out every player's slot. Each side's body gets the height of its
     * rows, so the sides centre as they do in the battle, then each player's
     * target is its slot measured in the army's own (unzoomed) pixels.
     */
    _layout() {
        if (!this.slotHeight) {
            const sample = this.players.values().next().value;
            if (!sample) {
                for (const [kind] of DRAW_SIDES) {
                    this.arena.sides[kind].body.style.height = '';
                }
                return;
            }
            this.slotHeight = sample.el.offsetHeight + 2;
        }
        this.layer.style.setProperty('--slot-w', `${this.slotWidth}px`);
        this.layer.style.setProperty('--slot-h', `${this.slotHeight}px`);
        const zoom = this.arena.zoom || 1;
        const shapes = {};
        for (const [kind] of DRAW_SIDES) {
            const body = this.arena.sides[kind].body;
            const perRow = Math.max(1, Math.floor(body.clientWidth / this.slotWidth));
            const rows = Math.ceil(this.order[kind].length / perRow);
            body.style.height = `${rows * this.slotHeight}px`;
            shapes[kind] = { body, perRow };
        }
        const armyRect = this.arena.army.getBoundingClientRect();
        const scale = drawScreenScale(this.arena.el);
        for (const [kind] of DRAW_SIDES) {
            const { body, perRow } = shapes[kind];
            const rect = body.getBoundingClientRect();
            const ox = (rect.left - armyRect.left) / scale / zoom;
            const oy = (rect.top - armyRect.top) / scale / zoom;
            const width = body.clientWidth;
            const list = this.order[kind];
            list.forEach((p, i) => {
                const row = Math.floor(i / perRow);
                const inRow = Math.min(perRow, list.length - row * perRow);
                p.tx = ox + (width - inRow * this.slotWidth) / 2 + (i % perRow) * this.slotWidth;
                p.ty = oy + row * this.slotHeight;
                if (p.x === null) {
                    p.x = p.tx;
                    p.y = p.ty;
                }
            });
        }
    }

    /**
     * Draws a player at its current position.
     *
     * @param {object} state - Player state.
     */
    _place(state) {
        state.el.style.transform = `translate(${Math.round(state.x)}px, ${Math.round(state.y)}px)`;
    }

    /** Starts the movement loop if it is not running. */
    _wake() {
        if (this._rafId) {
            return;
        }
        let last = performance.now();
        const frame = (now) => {
            // back from a hidden tab (a long gap): whoever was walking is already in place
            const ms = now - last;
            const dt = ms > DRAW_GAP_MS ? ms / 1000 : Math.min(0.05, ms / 1000);
            last = now;
            const step = this.walkPxPerSecond * dt;
            let anyMoving = false;
            for (const p of this.players.values()) {
                const dx = p.tx - p.x;
                const dy = p.ty - p.y;
                const dist = Math.hypot(dx, dy);
                if (dist <= step || dist < 0.5) {
                    if (p.moving) {
                        p.moving = false;
                        p.animator.stop().playAnimation('idle');
                    }
                    p.el.classList.remove('draw-walking', 'draw-facing-left');
                    if (p.x !== p.tx || p.y !== p.ty) {
                        p.x = p.tx;
                        p.y = p.ty;
                        this._place(p);
                    }
                    continue;
                }
                anyMoving = true;
                p.x += dx / dist * step;
                p.y += dy / dist * step;
                this._place(p);
                if (!p.moving) {
                    p.moving = true;
                    p.el.classList.add('draw-walking');
                    p.animator.stop().playAnimation('walk');
                }
                if (Math.abs(dx) > 1) {
                    p.el.classList.toggle('draw-facing-left', dx < 0);
                }
            }
            this._rafId = anyMoving ? requestAnimationFrame(frame) : null;
        };
        this._rafId = requestAnimationFrame(frame);
    }
}

/**
 * Finales: how a winner's blow lands in the showdown and the finisher scene.
 * Each has a small animation (a winner who speaks while others still have
 * to) and a full one (the blow that fells the boss, with its screen wipe and
 * sound). A player's finale comes from their StreamOrg profile; "classic" is
 * everyone's default.
 */
/** Santa's line during his leap in the Entrega Explosiva finale (a clip of the package). */
const SANTA_LINE = 'audio/santa_merry_christmas.mp3';

const DRAW_FINALES = {
    classic: {
        small: (playback, hero) => playback._flareSmall(hero),
        full: (playback, hero) => playback._charge(hero)
    },
    sword: {
        small: (playback, hero) => playback._swordSmall(hero),
        full: (playback, hero) => playback._swordFull(hero)
    },
    holy: {
        small: (playback, hero) => playback._holySmall(hero),
        full: (playback, hero) => playback._holyFull(hero)
    },
    pact: {
        small: (playback, hero) => playback._pactSmall(hero),
        full: (playback, hero) => playback._pactFull(hero)
    },
    gifts: {
        small: (playback, hero) => playback._giftsSmall(hero),
        full: (playback, hero) => playback._giftsFull(hero)
    }
};

/**
 * Plays one draw result inside a root element.
 */
class DrawPlayback {
    /**
     * @param {HTMLElement} root - Element that receives the arena.
     * @param {object} result - Value returned by simulateDraw().
     * @param {object} [options]
     * @param {number} [options.speed] - Playback speed multiplier.
     * @param {Function} [options.onEnd] - Called with the result when the winners are shown.
     * @param {DrawSound} [options.sound] - Sound player (draw_sound.js); silent without it.
     * @param {{seconds: number}|null} [options.showdown] - Give the winners this long to speak in chat before they get the prize.
     * @param {Function} [options.onShowdown] - Called with the winners' ids when the showdown starts.
     * @param {Object<string, {finale?: string, effect?: string}>} [options.cosmetics] - Each player's cosmetics, by id.
     * @param {boolean} [options.hideDead] - Fade the dead off the field.
     * @param {boolean} [options.finisher] - Play the finisher scene without a showdown (default true).
     */
    constructor(root, result, options = {}) {
        this.result = result;
        this.speed = options.speed || 1;
        this.onEnd = options.onEnd || null;
        this.sound = options.sound || null;
        this.showdown = options.showdown || null;
        this.bossName = options.bossName || '';
        this.onShowdown = options.onShowdown || null;
        /** A winners' scene is on screen: the timed showdown, or the finisher scene. */
        this.inScene = false;
        this.sceneTimed = false;
        this.cosmetics = options.cosmetics || {};
        /** Play the finisher scene when there is no showdown (off when the channel turned cosmetics off). */
        this.finisher = options.finisher !== false;
        this.clock = 0;
        this.index = 0;
        this.cued = new Set();
        this.warned = new Set();
        /** Pending delayed callbacks: timeout id → { fn, cleanup } (cleanup ones still run when cancelled). */
        this.timers = new Map();
        this.players = new Map();
        this.finished = false;
        this._rafId = null;
        /** The end's "show the winners" step while it waits its 1.5 s (called with instant). */
        this._pendingEnd = null;
        this._endHeld = false;
        this._onVisibility = () => (document.hidden ? this._onHide() : null);
        document.addEventListener('visibilitychange', this._onVisibility);

        this.arena = new DrawArena(root, options.scene);
        this.arena.el.classList.toggle('draw-hide-dead', !!options.hideDead);
        this.arena.fitArmy({
            melee: result.players.filter(p => p.kind === 'melee').length,
            ranged: result.players.filter(p => p.kind === 'ranged').length
        });
        const counts = { melee: 0, ranged: 0 };
        for (const p of result.players) {
            this.players.set(p.id, this.arena.addPlayer(p, result.params.hitsPerPlayer));
            counts[p.kind]++;
        }
        this.arena.setCounts(counts);
        for (const [id, look] of Object.entries(this.cosmetics)) {
            const state = this.players.get(id);
            if (state) {
                state.finale = drawFinaleFor(look, state.kind, state.hero);
                this.arena.setEffect(state, look.effect);
            }
        }
        this.bossBody = this.arena.bossBody;
    }

    /** Whether the timed showdown is on (winners must speak in chat). */
    get inShowdown() {
        return this.inScene && this.sceneTimed;
    }

    /** The current boss's animator (it changes when the next wave brings another boss). */
    get boss() {
        return this.arena.boss;
    }

    /**
     * Starts (or resumes) the playback, with the battle music. Time keeps
     * running while the tab is hidden (browsers stop drawing it): the first
     * frame back catches up silently (_catchUp), so the field shows the state
     * it would have reached, as if it had been watched all along.
     */
    play() {
        if (this.sound) {
            this.sound.playMusic();
        }
        let last = performance.now();
        const frame = (now) => {
            if (document.hidden) {
                this._rafId = requestAnimationFrame(frame);
                return;
            }
            const ms = now - last;
            last = now;
            if (ms > DRAW_GAP_MS) {
                this._catchUp(this.clock + ms * this.speed);
            }
            else {
                this.clock += ms * this.speed;
                this._advance();
            }
            if (this._endHeld && this._pendingEnd) {
                // the end waited for the tab: its pause before the winners plays now, in view
                this._endHeld = false;
                this._schedulePendingEnd();
            }
            if (!this.finished) {
                this._rafId = requestAnimationFrame(frame);
            }
        };
        this._rafId = requestAnimationFrame(frame);
    }

    /**
     * Changes the playback speed, animations included.
     *
     * @param {number} speed - Multiplier (1 = real time).
     */
    setSpeed(speed) {
        this.speed = speed;
        this.arena.rate = speed;
        for (const a of this.arena.animators) {
            if (!a.realTime) {
                a.setPlaybackRate(speed);
            }
        }
    }

    /** Jumps straight to the final state and shows the winners. */
    skip() {
        if (this.finished || this.inScene) {
            return;
        }
        this._settle();
        if (this.sound) {
            this.sound.stopMusic(300);
        }
        const events = this.result.events;
        while (this.index < events.length) {
            this._apply(events[this.index++], true);
        }
        // the end was already applied and waiting its pause: show the winners now
        if (this._pendingEnd) {
            const next = this._pendingEnd;
            this._pendingEnd = null;
            this._endHeld = false;
            next(true);
        }
    }

    /** Stops everything and frees the sprites. */
    destroy() {
        document.removeEventListener('visibilitychange', this._onVisibility);
        clearInterval(this._celebrate);
        clearInterval(this._showdownTick);
        clearInterval(this._rumbleTimer);
        this.arena.root.style.transform = '';
        this.arena.el.style.transform = '';
        this.inScene = false;
        this.finished = true;
        cancelAnimationFrame(this._rafId);
        this._clearTimers();
        if (this.sound) {
            this.sound.stop();
            this.sound.stopMusic(0);
        }
        this.arena.destroy();
    }

    /**
     * Fires what comes ahead of each boss attack — the target side starts
     * blinking DRAW_WARN_MS before it, the boss winds up just before the blow
     * — then every event that is due.
     */
    _advance() {
        const events = this.result.events;
        for (let i = this.index; i < events.length; i++) {
            const e = events[i];
            if (e.type !== 'attack') {
                continue;
            }
            if (e.t - DRAW_WARN_MS > this.clock) {
                break;
            }
            if (!this.warned.has(i)) {
                this.warned.add(i);
                this._warn(e.kind);
            }
            if (!this.cued.has(i) && e.t - this.arena.bossDef.windupMs[e.kind] <= this.clock) {
                this.cued.add(i);
                this._windup(e.kind);
            }
        }
        while (this.index < events.length && events[this.index].t <= this.clock) {
            this._apply(events[this.index++], false);
        }
    }

    /**
     * Schedules a callback on the playback clock (scaled by the speed).
     *
     * @param {Function} fn - Callback.
     * @param {number} ms - Delay at speed 1.
     * @param {boolean} [cleanup] - Still run it when the timers are settled (see _settle).
     */
    _later(fn, ms, cleanup = false) {
        this._timer(fn, ms / this.speed, cleanup);
    }

    /**
     * Schedules a callback; a cleanup one (removing a flash, a floating
     * text…) still runs when the timers are settled instead of fired.
     *
     * @param {Function} fn
     * @param {number} ms - Real delay.
     * @param {boolean} cleanup
     */
    _timer(fn, ms, cleanup) {
        const id = setTimeout(() => {
            this.timers.delete(id);
            fn();
        }, ms);
        this.timers.set(id, { fn, cleanup });
    }

    /**
     * Plays a sound effect, when there is a sound player.
     *
     * @param {string} name - Sound name (see DRAW_SOUND_DEFAULTS).
     * @param {object} [options] - Passed to DrawSound.play().
     * @param {number} [delay] - Wait before playing, in ms at speed 1.
     */
    _sfx(name, options, delay = 0) {
        if (!this.sound) {
            return;
        }
        if (delay > 0) {
            this._later(() => this.sound.play(name, options), delay);
        }
        else {
            this.sound.play(name, options);
        }
    }

    /** Cancels every pending delayed callback. */
    _clearTimers() {
        for (const id of this.timers.keys()) {
            clearTimeout(id);
        }
        this.timers.clear();
    }

    /**
     * Settles what is under way, for a skip or a hidden tab: pending effects
     * and sounds are dropped, their cleanups run now (nothing stays flashing
     * or floating), and the end's pause is kept to be resumed.
     */
    _settle() {
        if (this._slowRestore) {
            this._slowRestore();
        }
        const timers = [...this.timers.values()];
        this._clearTimers();
        for (const timer of timers) {
            if (timer.cleanup) {
                timer.fn();
            }
        }
        for (const cls of ['draw-hit', 'draw-healed', 'draw-shake', 'draw-lane-hit', 'draw-lane-white']) {
            this.arena.root.classList.remove(cls);
            for (const el of this.arena.root.querySelectorAll(`.${cls}`)) {
                el.classList.remove(cls);
            }
        }
        if (this.sound) {
            this.sound.stop();
        }
    }

    /** Runs the end's pause again, then shows the winners (after a skip settled it, or back from a hidden tab). */
    _schedulePendingEnd() {
        this._later(() => {
            const next = this._pendingEnd;
            this._pendingEnd = null;
            if (next) {
                next(false);
            }
        }, 1500);
    }

    /**
     * The tab is hidden. The battle keeps its time (caught up on return), so
     * here everything under way is settled and the end, if it was waiting,
     * waits for the tab. A finisher in progress is resolved to the winner
     * screen; the showdown keeps running in real time (chat still counts).
     */
    _onHide() {
        if (this.finished) {
            return;
        }
        if (!this.inScene) {
            this._settle();
            if (this._pendingEnd) {
                this._endHeld = true;
            }
            return;
        }
        if (!this.sceneTimed || this._finishing) {
            this._resolveScene();
            return;
        }
        this._settle();
    }

    /** Ends a winners' scene at once: the screen back to normal, then the winner screen. */
    _resolveScene() {
        this._settle();
        clearInterval(this._showdownTick);
        clearInterval(this._rumbleTimer);
        this.arena.root.style.transform = '';
        this.arena.el.getAnimations().forEach(a => a.cancel());
        Object.assign(this.arena.el.style, { transform: '', transition: '', transformOrigin: '' });
        for (const el of this.arena.root.querySelectorAll('.draw-whiteout, .draw-slash, .draw-blackout')) {
            el.remove();
        }
        this._closeShowdown(true);
    }

    /**
     * Back from a hidden tab (or a long stall): applies every event the
     * clock passed, silently (no sounds, toasts or floating numbers, the
     * same state-only way as skip), up to just before the end, so the field
     * shows the state it would have reached; the end still plays in view.
     *
     * @param {number} target - Where the battle clock would be now.
     */
    _catchUp(target) {
        this._settle();
        const events = this.result.events;
        const end = events.find(e => e.type === 'end');
        const until = end ? Math.min(target, end.t - 1) : target;
        while (this.index < events.length && events[this.index].t <= until) {
            this._apply(events[this.index++], true);
        }
        this.clock = Math.max(this.clock, until);
        // the next blows already under way: their warning shows, their windup is not replayed late
        for (let i = this.index; i < events.length; i++) {
            const e = events[i];
            if (e.type !== 'attack') {
                continue;
            }
            if (e.t - DRAW_WARN_MS > this.clock) {
                break;
            }
            if (!this.warned.has(i)) {
                this.warned.add(i);
                this._warn(e.kind);
            }
            if (e.t - this.arena.bossDef.windupMs[e.kind] <= this.clock) {
                this.cued.add(i);
            }
        }
        this._countAlive();
        this._updateMood(false);
        // nothing slides into its new place: transitions are off for the frame that shows the new state
        this.arena.el.classList.add('draw-snap');
        requestAnimationFrame(() => requestAnimationFrame(() => this.arena.el.classList.remove('draw-snap')));
    }

    /**
     * Starts the boss's attack animation so the blow lands on the event time.
     *
     * @param {string} kind - 'melee' or 'ranged'.
     */
    _windup(kind) {
        this.boss.stop().playAnimation(kind).playAnimation('idle');
        this._sfx(`windup_${kind}`);
    }

    /**
     * Makes the side about to be hit blink red until the blow lands.
     *
     * @param {string} kind - 'melee' or 'ranged'.
     */
    _warn(kind) {
        for (const [k] of DRAW_SIDES) {
            this.arena.sides[k].el.classList.toggle('draw-warn', k === kind);
        }
    }

    /**
     * Shows one event.
     *
     * @param {object} e - Timeline event.
     * @param {boolean} instant - True when skipping: state only, no effects.
     */
    _apply(e, instant) {
        switch (e.type) {
            case 'start':
            case 'bossSpawn':
                this._setBoss(e.cycle, e.bossHp, e.bossMaxHp);
                if (e.type === 'bossSpawn' && instant) {
                    this.bossBody.classList.remove('draw-boss-dead');
                    this.boss.stop().playAnimation('idle');
                }
                if (e.type === 'bossSpawn' && !instant) {
                    this.bossBody.classList.remove('draw-boss-dead');
                    this.boss.stop().playAnimation('spawn').playAnimation('idle');
                    this.arena.showBanner(this.bossName
                        ? drawT('boss.custom_appears', { name: drawBossName(this.arena.bossId, e.cycle, this.bossName) })
                        : drawT('boss.appears', { n: e.cycle, name: drawBossName(this.arena.bossId, e.cycle) }), 2200 / this.speed);
                    this._sfx('spawn');
                }
                break;
            case 'chip':
                this._setBossHp(e.bossHp);
                this._updateMood(instant);
                if (!instant) {
                    this._float(this.arena.bossZone, `-${drawNumber(e.damage)}`, 'draw-float-damage');
                    this._chipAnimations();
                    this._chipSounds();
                }
                break;
            case 'attack':
                this._applyAttack(e, instant);
                break;
            case 'bossDown':
                for (const id of e.healed) {
                    const state = this.players.get(id);
                    state.hp = this.result.params.extraRegen ? state.max
                        : Math.max(state.hp, Math.min(state.max, this.result.params.hitsPerPlayer));
                    this.arena.renderHearts(state);
                    if (!instant) {
                        this._flash(state.el, 'draw-healed');
                    }
                }
                if (!instant) {
                    this.boss.stop().playAnimation('hurt').playAnimation('die');
                    this.bossBody.classList.add('draw-boss-dead');
                    this.arena.showBanner(drawT('boss.defeated', { n: e.cycle }), 2200 / this.speed);
                    this._sfx('boss_down');
                    this._sfx('victory', {}, 400);
                    this._sfx('heal', {}, 1100);
                    if (this.sound) {
                        this.sound.cueMusic();
                    }
                }
                else {
                    this.bossBody.classList.add('draw-boss-dead');
                    this.boss.stop();
                    if (this.boss.lastFrame && this.boss.lastFrame.die !== undefined) {
                        this.boss.setFrame(this.boss.lastFrame.die);
                    }
                }
                this._updateMood(instant);
                break;
            case 'end':
                this._end(e, instant);
                break;
        }
    }

    /**
     * Shows a boss attack landing.
     *
     * @param {object} e - Attack event.
     * @param {boolean} instant - True when skipping.
     */
    _applyAttack(e, instant) {
        for (const [k] of DRAW_SIDES) {
            this.arena.sides[k].el.classList.remove('draw-warn');
        }
        if (!instant && e.kind === 'melee') {
            this._flash(this.arena.el, 'draw-shake');
        }
        if (!instant && e.hits.length) {
            this._sfx(`hit_${e.kind}`);
        }
        if (!instant && e.hits.some(h => h.hp === 0)) {
            this._sfx('death', {}, 120);
        }
        if (!instant && e.spared.length) {
            this._sfx('miss', {}, 200);
        }
        for (const hit of e.hits) {
            const state = this.players.get(hit.id);
            state.hp = hit.hp;
            this.arena.renderHearts(state);
            if (hit.hp === 0) {
                state.dead = true;
                state.el.classList.add('draw-dead');
                this._countAlive();
                this._updateMood(instant);
                if (!instant) {
                    state.animator.stop().playAnimation('death');
                    this.arena.deathToast(state);
                }
                else {
                    state.sprite.hold('death');
                }
            }
            else if (!instant) {
                if (state.def.anims.hurt) {
                    state.animator.stop().playAnimation('hurt').playAnimation('idle');
                }
                this._flash(state.el, 'draw-hit');
            }
        }
        if (!instant) {
            for (const id of e.spared) {
                this._float(this.players.get(id).el, drawT('player.miss'), 'draw-float-miss');
            }
        }
    }

    /**
     * Turns the music epic when the fight gets tense: the boss is low on HP
     * or only a few players are left; calm again with a fresh boss.
     *
     * @param {boolean} instant - True when skipping (no music changes).
     */
    _updateMood(instant) {
        if (instant || !this.sound) {
            return;
        }
        let alive = 0;
        for (const state of this.players.values()) {
            alive += state.dead ? 0 : 1;
        }
        const lastStand = alive <= Math.max(3, Math.ceil(this.players.size * 0.15));
        const bossLow = this.bossMaxHp > 0 && this.arena.bossFill.style.width && parseFloat(this.arena.bossFill.style.width) <= 35;
        this.sound.setMusicMood(lastStand || bossLow ? 'epic' : 'calm');
    }

    /** Shows how many players are still alive on each side. */
    _countAlive() {
        const counts = { melee: 0, ranged: 0 };
        for (const state of this.players.values()) {
            counts[state.kind] += state.dead ? 0 : 1;
        }
        this.arena.setCounts(counts);
    }

    /** A few quick blips per tick, more with a bigger army, never one per player. */
    _chipSounds() {
        let alive = 0;
        for (const state of this.players.values()) {
            alive += state.dead ? 0 : 1;
        }
        const count = Math.min(3, Math.ceil(alive / 15));
        for (let i = 0; i < count; i++) {
            this._sfx('chip', { pitch: 0.85 + Math.random() * 0.4, volume: 0.7, force: true }, i * 170 + Math.random() * 60);
        }
    }

    /** Makes some living heroes attack (one of their attacks for their side), just for show. */
    _chipAnimations() {
        for (const state of this.players.values()) {
            if (state.dead || Math.random() > 0.4) {
                continue;
            }
            this._later(() => {
                if (!state.dead && !this.finished) {
                    const attacks = state.def.attacks[state.kind] || Object.values(state.def.attacks)[0];
                    state.animator.stop().playAnimation(attacks[Math.floor(Math.random() * attacks.length)]).playAnimation('idle');
                }
            }, Math.random() * 600);
        }
    }

    /**
     * Sets a new boss.
     *
     * @param {number} cycle - Boss number, from 1.
     * @param {number} hp - Current HP.
     * @param {number} maxHp - Max HP.
     */
    _setBoss(cycle, hp, maxHp) {
        this.bossMaxHp = maxHp;
        this.arena.setBoss(drawBossFor(cycle));
        this.arena.bossLabel.textContent = drawBossLabel(this.arena.bossId, cycle, this.bossName);
        this._setBossHp(hp);
    }

    /**
     * Updates the boss's HP bar.
     *
     * @param {number} hp - Current HP.
     */
    _setBossHp(hp) {
        this.arena.bossFill.style.width = `${(hp / this.bossMaxHp) * 100}%`;
        this.arena.bossHpText.textContent = `${drawNumber(hp)} / ${drawNumber(this.bossMaxHp)}`;
    }

    /**
     * Adds a class for a while (restarting its CSS animation).
     *
     * @param {HTMLElement} el - Element.
     * @param {string} className - Class to add.
     * @param {number} [ms] - How long, at speed 1.
     */
    _flash(el, className, ms = 450) {
        el.classList.remove(className);
        void el.offsetWidth;
        el.classList.add(className);
        this._later(() => el.classList.remove(className), ms, true);
    }

    /**
     * Floats a short text up from an element.
     *
     * @param {HTMLElement} anchor - Where it starts.
     * @param {string} text - Text.
     * @param {string} className - Style class.
     */
    _float(anchor, text, className) {
        const el = drawEl('div', `draw-float ${className}`, text);
        el.style.left = `${30 + Math.random() * 40}%`;
        el.style.animationDuration = `${900 / this.speed}ms`;
        anchor.appendChild(el);
        this._later(() => el.remove(), 900, true);
    }

    /**
     * One winner on the final screen: their hero, big, over a spinning golden
     * ray burst and a pulsing glow, with gold sparkle sprites floating around.
     *
     * @param {object} state - Winner's player state.
     * @param {number} scale - Pixel scale of the hero.
     * @param {number} [size] - Side of the square the hero stands in.
     * @returns {HTMLElement}
     */
    _champion(state, scale, size = 320) {
        const card = drawEl('div', 'draw-champion');
        const stage = drawEl('div', 'draw-champion-stage');
        Object.assign(stage.style, { width: `${size}px`, height: `${size}px` });
        stage.append(drawEl('div', 'draw-rays'), drawEl('div', 'draw-glow'));
        const def = state.def;
        const animator = new Sprite(stage, def, { scale, at: [size / 2, size * 0.82], className: 'draw-sprite' }).animator;
        const attacks = def.attacks[state.kind] || Object.values(def.attacks)[0];
        animator.playAnimation(attacks[0]).playAnimation('idle');
        this.arena.track(animator, true);
        this.championAnimators = (this.championAnimators || []).concat({ animator, attack: attacks[0] });

        // the victory sparkles: Spell (a star burst) and Hit 2 (a twinkling cluster)
        const kinds = [DRAW_DATA.showdownFx.cheer_spell, DRAW_DATA.showdownFx.cheer_hit];
        for (let i = 0; i < 12; i++) {
            const fx = kinds[i % kinds.length];
            const angle = (i / 12) * Math.PI * 2 + Math.random() * 0.4;
            const radius = (95 + Math.random() * 60) * size / 320;
            const particle = drawEl('div', 'draw-particle');
            Object.assign(particle.style, {
                left: `${Math.round(size / 2 + Math.cos(angle) * radius - fx.w * 1.5)}px`,
                top: `${Math.round(size / 2 + Math.sin(angle) * radius * 0.8 - fx.h * 1.5)}px`,
                width: `${fx.w * 3}px`,
                height: `${fx.h * 3}px`,
                animationDelay: `${(Math.random() * 2.4).toFixed(2)}s`,
                animationDuration: `${(2.2 + Math.random() * 1.2).toFixed(2)}s`
            });
            const sparkle = drawCharacter(particle, fx, 3);
            sparkle.playAnimation('play');
            this.arena.track(sparkle, true);
            stage.appendChild(particle);
        }
        card.appendChild(stage);
        const name = drawEl('div', 'draw-champion-name', state.name);
        name.style.color = state.color;
        card.appendChild(name);
        return card;
    }

    /**
     * Shows the winners.
     *
     * @param {object} e - End event.
     * @param {boolean} instant - True when skipping.
     */
    _end(e, instant) {
        const next = (now) => {
            if (this.finished || this.inScene) {
                return;
            }
            cancelAnimationFrame(this._rafId);
            for (const [k] of DRAW_SIDES) {
                this.arena.sides[k].el.classList.remove('draw-warn');
            }
            if (this.showdown && e.winners.length) {
                this._startShowdown(e.winners);
            }
            else if (e.winners.length && this.finisher) {
                this._startFinisher(e.winners);
            }
            else {
                this._finale(e.winners, [], now);
            }
        };
        if (instant) {
            next(true);
        }
        else {
            this._pendingEnd = next;
            this._schedulePendingEnd();
        }
    }

    /**
     * Runs a callback after a delay in real time (the showdown ignores the
     * battle speed); cancelled with the playback.
     *
     * @param {Function} fn
     * @param {number} ms
     * @param {boolean} [cleanup] - Still run it when the timers are settled.
     */
    _after(fn, ms, cleanup = false) {
        this._timer(fn, ms, cleanup);
    }

    /**
     * A sprite standing on the showdown lane: its feet (its pivot) at the
     * top left corner of the returned box.
     *
     * @param {object} def - Hero or boss definition.
     * @param {number} scale - Pixel scale.
     * @param {boolean} flip - Mirror it.
     * @returns {{box: HTMLElement, animator: SpriteAnimator}}
     */
    _laneSprite(def, scale, flip) {
        const box = drawEl('div', 'draw-lane-sprite');
        const animator = new Sprite(box, def, { scale, flip, className: 'draw-sprite' }).animator;
        animator.playAnimation('idle');
        this.arena.track(animator, true);
        return { box, animator };
    }

    /**
     * The winners' showdown: the battlefield darkens, the winners stand under
     * a countdown, and the boss walks towards them while the hurry music
     * plays. A winner who says anything in chat (winnerSpoke) flares up and is
     * safe; when everyone spoke the boss falls; when time runs out the boss
     * executes whoever stayed silent, and they lose the prize.
     *
     * @param {string[]} ids - Winners' ids.
     */
    _startShowdown(ids) {
        if (this.sound) {
            this.sound.playMusic(500, 'hurry');
        }
        const { slots } = this._buildScene(ids, true);
        const boss = this.showdownBoss;
        const reach = Math.max(...slots.map(s => s.x)) + 150;
        const seconds = Math.max(5, Number(this.showdown.seconds) || 60);
        this._after(() => {
            boss.animator.stop().playAnimation('walk');
            boss.box.style.transition = `left ${seconds}s linear`;
            boss.box.style.left = `${reach}px`;
        }, 60, true);

        const start = performance.now();
        this.showdownEnd = start + seconds * 1000;
        this.showdownReach = reach;
        let lastShown = null;
        this._showdownTick = setInterval(() => {
            const left = Math.max(0, seconds - (performance.now() - start) / 1000);
            const shown = Math.ceil(left);
            if (shown !== lastShown) {
                lastShown = shown;
                this.countdown.textContent = String(shown);
                this.countdown.classList.toggle('draw-countdown-hurry', shown <= 10);
                if (shown <= 10 && shown > 0 && !document.hidden) {
                    this._sfx('tick', { force: true });
                }
            }
            if (left <= 0) {
                this._execute();
            }
        }, 100);
        if (this.onShowdown) {
            this.onShowdown(ids.slice());
        }
    }

    /**
     * Goes straight to the finisher scene of these winners, skipping the
     * battle (the finale preview, preview.html).
     *
     * @param {string[]} ids - Winners' ids.
     */
    playFinisher(ids) {
        this._startFinisher(ids);
    }

    /**
     * The finisher scene with one hero playing their finale's small version
     * (the one of a winner speaking in a showdown), for the finale preview:
     * the boss is knocked back and stays; nothing ends the scene.
     *
     * @param {string} id - The hero's id.
     */
    playSmallFinale(id) {
        if (this.sound) {
            this.sound.stopMusic(600);
        }
        const { width } = this._buildScene([id], false);
        this.showdownBoss.box.style.left = `${Math.round(width * 0.68)}px`;
        const hero = this.showdownHeroes.get(id);
        this._after(() => this._finaleOf(hero).small(this, hero), 700);
    }

    /**
     * The finisher scene (when there is no showdown): the winners face the
     * boss and the first winner's finale fells it, then the winner screen.
     *
     * @param {string[]} ids - Winners' ids.
     */
    _startFinisher(ids) {
        if (this.sound) {
            this.sound.stopMusic(600);
        }
        const { width } = this._buildScene(ids, false);
        this.showdownLeft.clear();
        this.confirmed = ids.slice();
        this.showdownBoss.box.style.left = `${Math.round(width * 0.68)}px`;
        const hero = this.showdownHeroes.get(ids[0]);
        this._finishing = true;
        this._after(() => this._finaleOf(hero).full(this, hero), 900);
    }

    /**
     * A winner's finale (from their profile; "classic" by default).
     *
     * @param {object} hero - Scene hero.
     * @returns {{small: Function, full: Function}}
     */
    _finaleOf(hero) {
        return DRAW_FINALES[hero.state.finale] || DRAW_FINALES.classic;
    }

    /**
     * Builds the winners' scene over the darkened field: the winners on the
     * left (best first), the boss on the right; with a countdown and the
     * prompt when timed.
     *
     * @param {string[]} ids - Winners' ids.
     * @param {boolean} timed - The showdown (true) or the finisher scene.
     * @returns {{slots: Array, width: number}}
     */
    _buildScene(ids, timed) {
        this.inScene = true;
        this.sceneTimed = timed;
        this.showdownIds = ids.slice();
        this.showdownLeft = new Set(ids);
        this.confirmed = [];
        const scene = drawEl('div', ids.length > 3 ? 'draw-showdown draw-showdown-many' : 'draw-showdown');
        this.countdown = drawEl('div', 'draw-countdown');
        if (timed) {
            const names = ids.map(id => this.players.get(id).name).join(', ');
            scene.append(this.countdown, drawEl('div', 'draw-showdown-prompt', drawT('showdown.prompt', { names })));
        }
        const lane = drawEl('div', 'draw-showdown-lane');
        scene.appendChild(lane);
        this.showdownLane = lane;
        this.arena.el.appendChild(scene);
        this.arena.el.classList.add('draw-in-showdown');
        this.showdownScene = scene;

        const width = lane.offsetWidth || 1280;
        const slots = this._showdownSlots(ids.length, width);
        this.showdownHeroes = new Map();
        ids.forEach((id, i) => {
            const state = this.players.get(id);
            const slot = slots[i];
            const { box, animator } = this._laneSprite(state.def, slot.scale, false);
            Object.assign(box.style, { left: `${slot.x}px`, top: `${slot.y}px`, zIndex: String(slot.y ? 0 : 1) });
            const name = drawEl('div', 'draw-lane-name', state.name);
            name.style.color = state.color;
            box.appendChild(name);
            lane.appendChild(box);
            this.showdownHeroes.set(id, { box, animator, state, scale: slot.scale, y: slot.y });
        });

        const bossDef = this.arena.bossDef;
        const boss = this._laneSprite(bossDef, DRAW_SCALE, bossDef.faces === 'right');
        boss.box.classList.add('draw-lane-boss');
        boss.box.style.filter = this.bossBody.style.filter;
        boss.box.style.left = `${Math.round(width - 160)}px`;
        lane.appendChild(boss.box);
        this.showdownBoss = boss;
        return { slots, width };
    }

    /**
     * Where the showdown's winners stand, best first: one or up to three side
     * by side; four or more in two staggered rows (the best in front).
     *
     * @param {number} n - Number of winners (1–10).
     * @param {number} width - Lane width.
     * @returns {Array<{x: number, y: number, scale: number}>}
     */
    _showdownSlots(n, width) {
        if (n <= 3) {
            const scale = n === 1 ? 5 : 4;
            return Array.from({ length: n }, (_, i) => ({ x: Math.round(width * 0.16 + i * 230), y: 0, scale }));
        }
        const front = Math.ceil(n / 2);
        return Array.from({ length: n }, (_, i) => {
            const back = i >= front;
            const col = back ? i - front : i;
            return { x: Math.round(width * 0.12 + col * 120 + (back ? 60 : 0)), y: back ? -130 : 0, scale: 3 };
        });
    }

    /**
     * A winner spoke in chat (or the streamer marked them present): their
     * hero flares up and they keep the prize.
     *
     * @param {string} id - Player id (lowercase name).
     * @returns {boolean} True when it was a pending winner.
     */
    winnerSpoke(id) {
        if (!this.inShowdown || !this.showdownLeft.has(id)) {
            return false;
        }
        this.showdownLeft.delete(id);
        this.confirmed.push(id);
        const hero = this.showdownHeroes.get(id);
        const finale = this._finaleOf(hero);
        if (document.hidden) {
            // nobody is watching: counted, shown flared, and the showdown ends when it was the last one
            hero.box.classList.add('draw-flare');
            if (!this.showdownLeft.size) {
                this._resolveScene();
            }
            return true;
        }
        if (!this.showdownLeft.size) {
            clearInterval(this._showdownTick);
            this.countdown.textContent = '';
            this._finishing = true;
            finale.full(this, hero);
            return true;
        }
        finale.small(this, hero);
        return true;
    }

    /**
     * The classic small animation: the hero flares up gold and fires a light
     * bolt that knocks the boss back.
     *
     * @param {object} hero - Scene hero.
     */
    _flareSmall(hero) {
        hero.box.classList.add('draw-flare');
        const attacks = hero.state.def.attacks[hero.state.kind] || Object.values(hero.state.def.attacks)[0];
        hero.animator.stop().playAnimation(attacks[0]).playAnimation('idle');
        const kinds = Object.keys(DRAW_DATA.effects);
        for (let i = 0; i < 6; i++) {
            const fx = DRAW_DATA.effects[kinds[i % kinds.length]];
            const spark = drawEl('div', 'draw-particle draw-flare-spark');
            Object.assign(spark.style, {
                left: `${Math.round(Math.cos(i) * 70 - fx.w * 1.5)}px`,
                top: `${Math.round(-110 + Math.sin(i * 1.7) * 60 - fx.h * 1.5)}px`,
                width: `${fx.w * 3}px`,
                height: `${fx.h * 3}px`,
                animationDelay: `${(i * 0.12).toFixed(2)}s`
            });
            const anim = drawCharacter(spark, fx, 3);
            anim.playAnimation('play');
            this.arena.track(anim, true);
            hero.box.appendChild(spark);
        }
        this._sfx('flare', { force: true });
        this._after(() => this._bolt(hero, false), 280);
    }

    /**
     * The finishing blow, charged: the boss freezes, the hero swells and
     * glows while sparks rush into them, the camera slowly zooms and tilts
     * towards the hero as the ground shakes harder and harder, then the
     * camera snaps back and the bolt flies.
     *
     * @param {object} hero - Showdown hero ({box, animator, state, scale, y}).
     */
    _charge(hero) {
        const chargeMs = 1400;
        const boss = this.showdownBoss;
        boss.box.style.left = getComputedStyle(boss.box).left;
        boss.box.style.transition = 'none';
        boss.animator.stop().playAnimation('idle');
        hero.box.classList.add('draw-flare', 'draw-charging');
        hero.box.style.zIndex = '3';
        this._sfx('charge', { force: true });

        const kinds = Object.keys(DRAW_DATA.effects);
        const centreY = -this._idleBox(hero.state.def)[3] * hero.scale * 0.55;
        for (let i = 0; i < 14; i++) {
            const fx = DRAW_DATA.effects[kinds[i % kinds.length]];
            const angle = (i / 14) * Math.PI * 2;
            const spark = drawEl('div', 'draw-converge');
            Object.assign(spark.style, {
                left: `${Math.round(-fx.w * 1.5)}px`,
                top: `${Math.round(centreY - fx.h * 1.5)}px`,
                width: `${fx.w * 3}px`,
                height: `${fx.h * 3}px`,
                animationDelay: `${((i % 7) * 0.1).toFixed(2)}s`
            });
            spark.style.setProperty('--dx', `${Math.round(Math.cos(angle) * 170)}px`);
            spark.style.setProperty('--dy', `${Math.round(Math.sin(angle) * 130)}px`);
            const anim = drawCharacter(spark, fx, 3);
            anim.playAnimation('play');
            this.arena.track(anim, true);
            hero.box.appendChild(spark);
        }

        const lane = this.showdownLane;
        const el = this.arena.el;
        const x = parseFloat(hero.box.style.left);
        const y = lane.offsetTop + hero.y + centreY;
        el.style.transformOrigin = `${Math.round(x)}px ${Math.round(y)}px`;
        el.style.transition = `transform ${chargeMs}ms cubic-bezier(.35, 0, .25, 1)`;
        void el.offsetWidth;
        el.style.transform = 'scale(1.16) rotate(-2.5deg)';
        const root = this.arena.root;
        const started = performance.now();
        this._rumbleTimer = setInterval(() => {
            const amp = 0.5 + 6 * Math.min(1, (performance.now() - started) / chargeMs);
            root.style.transform = `translate(${((Math.random() * 2 - 1) * amp).toFixed(1)}px, ${((Math.random() * 2 - 1) * amp * 0.7).toFixed(1)}px)`;
        }, 40);

        this._after(() => {
            clearInterval(this._rumbleTimer);
            root.style.transform = '';
            el.style.transition = 'transform 160ms cubic-bezier(.2, .8, .3, 1)';
            el.style.transform = '';
            for (const spark of hero.box.querySelectorAll('.draw-converge')) {
                spark.remove();
            }
            hero.box.classList.remove('draw-charging');
            hero.box.classList.add('draw-release');
            const attacks = hero.state.def.attacks[hero.state.kind] || Object.values(hero.state.def.attacks)[0];
            hero.animator.stop().playAnimation(attacks[0]).playAnimation('idle');
            this._sfx('flare', { force: true });
            this._flash(this.arena.root, 'draw-shake', 350);
            this._after(() => {
                el.style.transition = '';
                el.style.transformOrigin = '';
                this._bolt(hero, true);
            }, 200);
        }, chargeMs);
    }

    /**
     * The flare's light bolt: it flies from the hero to the boss and
     * explodes on it, knocking the boss back (the last one strikes it down).
     *
     * @param {object} hero - Showdown hero ({box, state}).
     * @param {boolean} last - The last winner spoke: this bolt kills the boss.
     */
    _bolt(hero, last) {
        if (!this.inScene) {
            return;
        }
        const fx = DRAW_DATA.showdownFx;
        const boss = this.showdownBoss;
        const bossBox = this._idleBox(this.arena.bossDef);
        const heroBox = this._idleBox(hero.state.def);
        const x0 = parseFloat(hero.box.style.left) + 30;
        const y0 = hero.y - heroBox[3] * hero.scale * 0.55;
        const flight = 420;
        const target = () => parseFloat(getComputedStyle(boss.box).left) - 10;
        const y1 = -bossBox[3] * DRAW_SCALE * 0.5;

        const bolt = drawEl('div', 'draw-bolt');
        const anim = new Sprite(bolt, fx.bolt, { scale: 3, pivot: 'center', className: 'draw-sprite' }).animator;
        anim.playAnimation('play');
        this.arena.track(anim, true);
        this.showdownLane.appendChild(bolt);
        this._after(() => bolt.remove(), flight, true);
        const x1 = target() + (last ? 0 : -20);
        bolt.animate([
            { transform: `translate(${x0}px, ${y0}px) scale(.6)` },
            { transform: `translate(${x1}px, ${y1}px) scale(1.15)` }
        ], { duration: flight, easing: 'cubic-bezier(.5, 0, .9, .6)', fill: 'forwards' });

        this._after(() => {
            bolt.remove();
            const here = target();
            const blast = drawEl('div', 'draw-blast');
            Object.assign(blast.style, { left: `${here}px`, top: `${y1}px` });
            blast.appendChild(drawEl('div', 'draw-blast-flash'));
            const blastAnim = new Sprite(blast, fx.blast, { scale: last ? 6 : 4, pivot: 'center', className: 'draw-sprite' }).animator;
            blastAnim.playAnimation('play');
            this.arena.track(blastAnim, true);
            this.showdownLane.appendChild(blast);
            this._after(() => blast.remove(), fx.blast.anims.play.durations.reduce((a, b) => a + b, 0) + 200, true);
            this._sfx('blast', { force: true });
            this._flash(this.arena.el, 'draw-shake');
            this._flash(boss.box, 'draw-lane-hit', 300);
            if (last) {
                this._bossFalls(true);
                this._whiteout(blast);
                return;
            }
            this._knockBack(here);
        }, flight);
    }

    /**
     * A small finale's blow lands: the boss flinches and, in the showdown, is
     * pushed back and walks on towards the winners.
     *
     * @param {number} here - The boss's position when hit (lane pixels).
     */
    _knockBack(here) {
        const boss = this.showdownBoss;
        if (!this.sceneTimed) {
            boss.animator.stop().playAnimation('hurt').playAnimation('idle');
            return;
        }
        boss.animator.stop().playAnimation('hurt').playAnimation('walk');
        const left = Math.max(0, (this.showdownEnd - performance.now()) / 1000);
        boss.box.style.transition = 'none';
        boss.box.style.left = `${here + 70}px`;
        void boss.box.offsetWidth;
        boss.box.style.transition = `left ${left.toFixed(2)}s linear`;
        boss.box.style.left = `${this.showdownReach}px`;
    }

    /**
     * The spectral sword over a hero: a spinning blade drawn in the lane at a
     * point, made of two layers (the outer one moves, the inner one turns).
     * The sprite's blade points down and to the right, so a turn of `aim`
     * degrees minus 45 points it along `aim`.
     *
     * @param {number} x - Lane pixels.
     * @param {number} y
     * @param {number} scale - Pixel scale.
     * @param {number} [start] - Where the blade points at first (degrees; 90 = down).
     * @returns {{outer: HTMLElement, inner: HTMLElement, aim: Function}}
     */
    _spectralSword(x, y, scale, start = -90) {
        const outer = drawEl('div', 'draw-swordfx');
        Object.assign(outer.style, { left: `${x}px`, top: `${y}px` });
        const inner = drawEl('div', 'draw-swordfx-turn');
        outer.appendChild(inner);
        const anim = new Sprite(inner, DRAW_DATA.showdownFx.sword, { scale, pivot: 'center', className: 'draw-sprite' }).animator;
        anim.playAnimation('play');
        this.arena.track(anim, true);
        this.showdownLane.appendChild(outer);
        const aim = (degrees, ms) => {
            inner.style.transition = ms ? `transform ${ms}ms cubic-bezier(.45, 0, .2, 1)` : 'none';
            inner.style.transform = `rotate(${degrees - 45}deg)`;
        };
        aim(start, 0);
        return { outer, inner, aim };
    }

    /**
     * Where a sword over a hero starts (above their head) and where it strikes
     * the boss, with the angle from one to the other (lane pixels, degrees).
     *
     * @param {object} hero - Scene hero.
     * @param {number} lift - Pixels above the head.
     */
    _swordPath(hero, lift) {
        const heroBox = this._idleBox(hero.state.def);
        const bossBox = this._idleBox(this.arena.bossDef);
        const x0 = parseFloat(hero.box.style.left);
        const y0 = hero.y - heroBox[3] * hero.scale - lift;
        const x1 = parseFloat(getComputedStyle(this.showdownBoss.box).left) - 10;
        const y1 = -bossBox[3] * DRAW_SCALE * 0.5;
        return { x0, y0, x1, y1, angle: Math.atan2(y1 - y0, x1 - x0) * 180 / Math.PI };
    }

    /**
     * The holy light on a hero: a soft beam pouring from above the screen,
     * with a brighter core and faint shafts drifting in it, a glow behind
     * the hero, light pooling on the ground and motes rising, all screened
     * onto the scene. A brief one fades out after a moment.
     *
     * @param {object} hero - Scene hero.
     * @param {boolean} lasting - Stays (the full finale) or fades (the small one).
     * @returns {HTMLElement}
     */
    _holyLight(hero, lasting) {
        const height = this._idleBox(hero.state.def)[3] * hero.scale;
        const light = drawEl('div', lasting ? 'draw-holy' : 'draw-holy draw-holy-brief');
        Object.assign(light.style, { left: hero.box.style.left, top: `${hero.y}px` });
        light.style.setProperty('--hero-h', `${Math.round(height)}px`);
        for (const part of ['beam', 'core', 'shafts', 'bloom', 'halo']) {
            light.appendChild(drawEl('div', `draw-holy-${part}`));
        }
        const motes = drawEl('div', 'draw-holy-motes');
        for (let i = 0; i < 16; i++) {
            const mote = drawEl('i');
            mote.style.left = `${Math.round((Math.random() - 0.5) * 150)}px`;
            mote.style.animationDelay = `${(Math.random() * 2.4).toFixed(2)}s`;
            mote.style.animationDuration = `${(1.8 + Math.random() * 1.4).toFixed(2)}s`;
            mote.style.setProperty('--drift', `${Math.round((Math.random() - 0.5) * 40)}px`);
            motes.appendChild(mote);
        }
        light.appendChild(motes);
        this.showdownLane.insertBefore(light, hero.box);
        return light;
    }

    /**
     * The spectral sword finale, full (about 6 s): a holy light and a chorus
     * rise around the hero (who keeps idling, glowing blue) as the camera
     * slowly closes in; the big spinning sword appears blade down and rises
     * high over them, slowly turns to the boss as a swell rises (no music), draws
     * power in, pulls back and darts at the boss with a ringing "shin", and
     * its white slash across the screen widens into the winner screen.
     *
     * @param {object} hero - Scene hero.
     */
    _swordFull(hero) {
        const boss = this.showdownBoss;
        boss.box.style.left = getComputedStyle(boss.box).left;
        boss.box.style.transition = 'none';
        boss.animator.stop().playAnimation('idle');
        hero.animator.stop().playAnimation('idle');
        hero.box.classList.add('draw-holy-glow');
        hero.box.style.zIndex = '3';
        this._holyLight(hero, true);
        this._sfx('holy', { force: true });
        this._sfx('holy_air', { force: true }, 300);

        // the camera slowly closes in on the hero
        const el = this.arena.el;
        const lane = this.showdownLane;
        const heroBox = this._idleBox(hero.state.def);
        const focusX = parseFloat(hero.box.style.left) + 140;
        const focusY = lane.offsetTop + hero.y - heroBox[3] * hero.scale - 60;
        el.style.transformOrigin = `${Math.round(focusX)}px ${Math.round(focusY)}px`;
        el.style.transition = 'transform 2000ms cubic-bezier(.3, 0, .25, 1)';
        void el.offsetWidth;
        el.style.transform = 'scale(1.16)';

        // the sword appears blade down and rises high over the hero
        const path = this._swordPath(hero, 160);
        const sword = this._spectralSword(path.x0, path.y0, 8, 90);
        sword.outer.animate([
            { opacity: 0, transform: 'translateY(110px)' },
            { opacity: 1, transform: 'translateY(70px)', offset: 0.3 },
            { opacity: 1, transform: 'translateY(0)' }
        ], { duration: 1700, delay: 300, easing: 'cubic-bezier(.25, .1, .25, 1)', fill: 'both' });

        // the camera, as explicit transforms (origin 0 0): `look` centres a lane point at a zoom; `onHero` is the zoom on the hero
        const laneTop = lane.offsetTop;
        const look = (x, y, zoom) => {
            // kept inside the arena (no black beyond its edges)
            const [w, h] = [el.offsetWidth, el.offsetHeight];
            const tx = Math.min(0, Math.max(w * (1 - zoom), w / 2 - zoom * x));
            const ty = Math.min(0, Math.max(h * (1 - zoom), h / 2 - zoom * (y + laneTop)));
            return `translate(${Math.round(tx)}px, ${Math.round(ty)}px) scale(${zoom})`;
        };
        const onHero = `translate(${Math.round((1 - 1.16) * focusX)}px, ${Math.round((1 - 1.16) * focusY)}px) scale(1.16)`;
        const onSword = look(path.x0, path.y0, 1.9);

        this._after(() => {
            // it slowly turns to the boss as the swell rises, and the camera closes in on it until the dart
            sword.aim(path.angle, 1800);
            Object.assign(el.style, { transition: 'none', transformOrigin: '0 0', transform: onHero });
            el.animate([{ transform: onHero }, { transform: onSword }], { duration: 2700, easing: 'cubic-bezier(.4, 0, .3, 1)', fill: 'forwards' });
            this._sfx('swell', { force: true });
            this._sfx('swell', { force: true, volume: 0.8, pitch: 1.5 }, 900);
        }, 2000);

        this._after(() => {
            // power rushes into the blade and the ground trembles harder and harder
            this._sfx('charge', { force: true });
            sword.outer.classList.add('draw-swordfx-charged');
            const root = this.arena.root;
            const started = performance.now();
            clearInterval(this._rumbleTimer);
            this._rumbleTimer = setInterval(() => {
                const amp = 0.6 + 4.4 * Math.min(1, (performance.now() - started) / 1000);
                root.style.transform = `translate(${((Math.random() * 2 - 1) * amp).toFixed(1)}px, ${((Math.random() * 2 - 1) * amp * 0.7).toFixed(1)}px)`;
            }, 40);
            const fx = DRAW_DATA.showdownFx.orb;
            for (let i = 0; i < 14; i++) {
                const a = (i / 14) * Math.PI * 2;
                const spark = drawEl('div', 'draw-converge draw-converge-blue');
                Object.assign(spark.style, {
                    left: `${-fx.w}px`,
                    top: `${-fx.h}px`,
                    width: `${fx.w * 2}px`,
                    height: `${fx.h * 2}px`,
                    animationDelay: `${((i % 7) * 0.08).toFixed(2)}s`
                });
                spark.style.setProperty('--dx', `${Math.round(Math.cos(a) * 190)}px`);
                spark.style.setProperty('--dy', `${Math.round(Math.sin(a) * 150)}px`);
                const anim = drawCharacter(spark, fx, 2);
                anim.playAnimation('play');
                this.arena.track(anim, true);
                sword.outer.appendChild(spark);
            }
        }, 3700);

        this._after(() => {
            for (const spark of sword.outer.querySelectorAll('.draw-converge')) {
                spark.remove();
            }
            clearInterval(this._rumbleTimer);
            this.arena.root.style.transform = '';
            this._swordDart(sword, path, onSword, look);
        }, 4700);
    }

    /**
     * The dart of the full sword finale, with the camera riding along: the
     * camera leaves the hero and follows the sword to the boss; on contact the
     * sword and the camera freeze for a beat (hit-stop) while everything else
     * keeps moving (the impact streak, the boss going white and falling); then
     * the sword passes through and flies on with the camera, which comes back
     * to its place just in time for the white slash to wipe the screen.
     *
     * @param {object} sword - From _spectralSword.
     * @param {object} path - From _swordPath (lane pixels, degrees).
     * @param {string} here - The camera's transform when the dart starts (origin 0 0).
     * @param {Function} look - (x, y, zoom) → the camera transform centring that lane point.
     */
    _swordDart(sword, path, here, look) {
        const el = this.arena.el;
        const rad = path.angle * Math.PI / 180;
        const dx = path.x1 - path.x0;
        const dy = path.y1 - path.y0;
        const through = { x: dx + Math.cos(rad) * 520, y: dy + Math.sin(rad) * 520 };
        el.getAnimations().forEach(a => a.cancel());
        Object.assign(el.style, { transition: 'none', transformOrigin: '0 0', transform: here });

        // pull back, then the dart, the camera following to the boss
        const back = { x: -Math.cos(rad) * 40, y: -Math.sin(rad) * 40 };
        sword.outer.getAnimations().forEach(a => a.cancel());
        const dart = { duration: 260, easing: 'cubic-bezier(.6, 0, .9, .4)', fill: 'forwards' };
        const flight = sword.outer.animate([
            { transform: 'translate(0, 0)' },
            { transform: `translate(${back.x}px, ${back.y}px)`, offset: 0.45 },
            { transform: `translate(${dx}px, ${dy}px)` }
        ], dart);
        el.animate([{ transform: here }, { transform: look(path.x1, path.y1, 2) }], dart);
        this._sfx('shin', { force: true }, 110);
        // each step follows the animation's own end (a timer would drift from what is on screen);
        // a resolved scene cancels the animations, which ends the chain
        const after = (animation, step) => animation.finished.then(() => this.inScene && step()).catch(() => {});

        after(flight, () => {
            // contact: the sword and the camera hold; the rest goes on
            const boss = this.showdownBoss;
            this._impactStreak(path.x1, path.y1, path.angle, 6);
            this._sfx('hit_melee', { force: true, pitch: 0.8 });
            boss.box.classList.add('draw-lane-white');
            this._bossFalls(true);
            const swordSprite = this.arena.animators.find(a => sword.inner.contains(a.spriteElement));
            if (swordSprite) {
                swordSprite.setPlaybackRate(0);
            }
            this._after(() => {
                // through the boss and on, the camera going with it, then back home
                boss.box.classList.remove('draw-lane-white');
                if (swordSprite) {
                    swordSprite.setPlaybackRate(1);
                }
                const pass = { duration: 300, easing: 'cubic-bezier(.3, .6, .5, 1)', fill: 'forwards' };
                sword.outer.getAnimations().forEach(a => a.cancel());
                sword.outer.animate([
                    { transform: `translate(${dx}px, ${dy}px)`, opacity: 1 },
                    { transform: `translate(${through.x}px, ${through.y}px)`, opacity: 0 }
                ], pass);
                el.getAnimations().forEach(a => a.cancel());
                const passed = look(path.x0 + through.x * 0.6, path.y0 + through.y * 0.6, 1.5);
                after(el.animate([{ transform: look(path.x1, path.y1, 2) }, { transform: passed }], pass), () => {
                    el.getAnimations().forEach(a => a.cancel());
                    const home = el.animate([{ transform: passed }, { transform: 'translate(0px, 0px) scale(1)' }],
                        { duration: 420, easing: 'cubic-bezier(.4, 0, .2, 1)', fill: 'forwards' });
                    // the slash starts while the camera is still on its way back
                    this._after(() => {
                        sword.outer.remove();
                        this._flash(this.arena.root, 'draw-shake', 300);
                        this._slashWipe(path.x1, path.y1, path.angle);
                    }, 120);
                    after(home, () => {
                        el.getAnimations().forEach(a => a.cancel());
                        Object.assign(el.style, { transform: '', transition: '', transformOrigin: '' });
                    });
                });
            }, 150);
        });
    }

    /**
     * The sword's impact streak (Effect 4) at a point of the lane, along the blow.
     *
     * @param {number} x - Lane pixels.
     * @param {number} y
     * @param {number} angle - Direction of the blow (degrees).
     * @param {number} scale - Pixel scale.
     */
    _impactStreak(x, y, angle, scale) {
        const fx = DRAW_DATA.showdownFx.streak;
        const box = drawEl('div', 'draw-impact');
        Object.assign(box.style, { left: `${x}px`, top: `${y}px`, transform: `rotate(${angle - 45}deg)` });
        const anim = new Sprite(box, fx, { scale, pivot: 'center', className: 'draw-sprite' }).animator;
        anim.playAnimation('play');
        this.arena.track(anim, true);
        this.showdownLane.appendChild(box);
        this._after(() => box.remove(), fx.anims.play.durations.reduce((a, b) => a + b, 0) + 400, true);
    }

    /**
     * The sword's white slash across the screen, at the impact and along the
     * blow, widening until it covers everything; the winner screen is put in
     * place under it, then the light fades.
     *
     * @param {number} x - Impact point in the lane (lane pixels).
     * @param {number} y
     * @param {number} angle - Direction of the blow (degrees).
     */
    _slashWipe(x, y, angle) {
        const scale = drawScreenScale(this.arena.el);
        const arena = this.arena.el.getBoundingClientRect();
        const lane = this.showdownLane.getBoundingClientRect();
        const slash = drawEl('div', 'draw-slash');
        Object.assign(slash.style, {
            left: `${Math.round((lane.left - arena.left) / scale + x)}px`,
            top: `${Math.round((lane.top - arena.top) / scale + y)}px`
        });
        this.arena.el.appendChild(slash);
        slash.animate([
            { transform: `translate(-50%, -50%) rotate(${angle}deg) scale(.05, 1)`, opacity: 1 },
            { transform: `translate(-50%, -50%) rotate(${angle}deg) scale(1, 1)`, opacity: 1, offset: 0.35 },
            { transform: `translate(-50%, -50%) rotate(${angle}deg) scale(1, 260)`, opacity: 1 }
        ], { duration: 700, easing: 'cubic-bezier(.5, 0, .9, .5)', fill: 'forwards' });
        this._after(() => {
            this._closeShowdown();
            slash.animate([{ opacity: 1 }, { opacity: 0 }], { duration: 1400, easing: 'ease-out', fill: 'forwards' });
            this._after(() => slash.remove(), 1500, true);
        }, 760);
    }

    /**
     * The spectral sword finale, small (about 1.5 s): a short holy flash and
     * blue glow, the sword appears blade down and rises over the hero, turns
     * to the boss and darts at it with a "shin", knocking the boss back.
     *
     * @param {object} hero - Scene hero.
     */
    _swordSmall(hero) {
        hero.box.classList.add('draw-holy-glow');
        const flash = this._holyLight(hero, false);
        this._after(() => flash.remove(), 1600, true);
        this._sfx('holy', { force: true, volume: 0.5 });
        const path = this._swordPath(hero, 60);
        const sword = this._spectralSword(path.x0, path.y0, 5, 90);
        sword.outer.animate([{ opacity: 0, transform: 'translateY(50px)' }, { opacity: 1, transform: 'translateY(0)' }],
            { duration: 450, easing: 'ease-out', fill: 'both' });
        this._after(() => sword.aim(path.angle, 500), 450);
        this._after(() => {
            sword.outer.getAnimations().forEach(a => a.cancel());
            sword.outer.animate([{ transform: 'translate(0, 0)' }, { transform: `translate(${path.x1 - path.x0}px, ${path.y1 - path.y0}px)` }],
                { duration: 230, easing: 'cubic-bezier(.6, 0, .9, .4)', fill: 'forwards' });
            this._sfx('shin', { force: true, volume: 0.6 });
        }, 1050);
        this._after(() => sword.outer.remove(), 1320, true);
        this._after(() => {
            if (!this.inScene) {
                return;
            }
            const here = parseFloat(getComputedStyle(this.showdownBoss.box).left);
            const bossBox = this.showdownBoss.box;
            this._impactStreak(here - 10, path.y1, path.angle, 4);
            this._sfx('hit_melee', { force: true, pitch: 0.9, volume: 0.7 });
            bossBox.classList.add('draw-lane-white');
            this._after(() => bossBox.classList.remove('draw-lane-white'), 160, true);
            this._knockBack(here);
        }, 1280);
    }

    /**
     * The scene camera as explicit transforms of the arena (origin 0 0):
     * `look(x, y, zoom)` centres a lane point at a zoom, kept inside the
     * arena (no black past its edges).
     *
     * @returns {Function}
     */
    _cameraLook() {
        const el = this.arena.el;
        const laneTop = this.showdownLane.offsetTop;
        return (x, y, zoom) => {
            const [w, h] = [el.offsetWidth, el.offsetHeight];
            const tx = Math.min(0, Math.max(w * (1 - zoom), w / 2 - zoom * x));
            const ty = Math.min(0, Math.max(h * (1 - zoom), h / 2 - zoom * (y + laneTop)));
            return `translate(${Math.round(tx)}px, ${Math.round(ty)}px) scale(${zoom})`;
        };
    }

    /** Moves the scene camera from one transform to another (see _cameraLook). */
    _cameraMove(from, to, ms, easing = 'cubic-bezier(.4, 0, .25, 1)') {
        const el = this.arena.el;
        el.getAnimations().forEach(a => a.cancel());
        Object.assign(el.style, { transition: 'none', transformOrigin: '0 0', transform: to });
        el.animate([{ transform: from }, { transform: to }], { duration: ms, easing, fill: 'forwards' });
    }

    /**
     * Where the boss's body is in the lane: its middle and its size (lane pixels).
     *
     * @returns {{x: number, y: number, w: number, h: number}}
     */
    _bossBody() {
        const [, , bw, bh] = this._idleBox(this.arena.bossDef);
        return { x: parseFloat(getComputedStyle(this.showdownBoss.box).left), y: -bh * DRAW_SCALE / 2, w: bw * DRAW_SCALE, h: bh * DRAW_SCALE };
    }

    /**
     * An angel cat (the holy cat effect) in the lane at a point, arriving:
     * its disappearing played backwards, then hovering. Faces right unless
     * flipped.
     *
     * @param {number} x - Lane pixels.
     * @param {number} y
     * @param {boolean} [flip] - Face left.
     * @returns {{box: HTMLElement, sprite: Sprite}}
     */
    _angelCat(x, y, flip = false) {
        const box = drawEl('div', 'draw-angelcat');
        Object.assign(box.style, { left: `${Math.round(x)}px`, top: `${Math.round(y)}px` });
        const sprite = new Sprite(box, DRAW_DATA.showdownFx.holy_cat, { scale: 3, pivot: 'center', flip, className: 'draw-sprite' });
        sprite.animator.defineSlice('arrive', 'vanish', { reverse: true });
        sprite.animator.playAnimation('arrive').playAnimation('idle');
        this.arena.track(sprite.animator, true);
        this.showdownLane.appendChild(box);
        return { box, sprite, x, y };
    }

    /** An angel cat disappears (its last frame is a few specks, so it is taken away when it ends). */
    _catVanish(cat) {
        cat.sprite.animator.stop().playAnimation('vanish', { onSequenceEnd: () => cat.box.remove() });
    }

    /**
     * An angel cat shoots the boss: its attack, a holy bolt flying to a point
     * of the boss's body, and a spark where it hits.
     *
     * @param {object} cat - From _angelCat (its position moved to x, y).
     * @param {{x: number, y: number}} at - Where the bolt hits (lane pixels).
     * @param {number} [volume]
     */
    _catShot(cat, at, volume = 0.5) {
        cat.sprite.animator.stop().playAnimation('attack').playAnimation('idle');
        const shot = DRAW_DATA.showdownFx.cat_shot;
        const angle = Math.atan2(at.y - cat.y, at.x - cat.x) * 180 / Math.PI;
        const bolt = drawEl('div', 'draw-catshot');
        Object.assign(bolt.style, { left: `${Math.round(cat.x)}px`, top: `${Math.round(cat.y)}px` });
        const anim = new Sprite(bolt, shot, { scale: 3, pivot: 'center', className: 'draw-sprite' }).animator;
        anim.playAnimation('play');
        this.arena.track(anim, true);
        this.showdownLane.appendChild(bolt);
        const flight = 200;
        bolt.animate([
            { transform: `translate(0, 0) rotate(${angle}deg)` },
            { transform: `translate(${Math.round(at.x - cat.x)}px, ${Math.round(at.y - cat.y)}px) rotate(${angle}deg)` }
        ], { duration: flight, easing: 'linear', fill: 'forwards' });
        this._sfx('cat_zap', { force: true, volume, pitch: 0.9 + Math.random() * 0.25 });
        this._after(() => {
            bolt.remove();
            const hit = drawEl('div', 'draw-catshot');
            Object.assign(hit.style, { left: `${Math.round(at.x)}px`, top: `${Math.round(at.y)}px` });
            const spark = new Sprite(hit, DRAW_DATA.showdownFx.cat_hit, { scale: 3, pivot: 'center', className: 'draw-sprite' }).animator;
            spark.playAnimation('play');
            this.arena.track(spark, true);
            this.showdownLane.appendChild(hit);
            this._after(() => hit.remove(), 400, true);
        }, flight, true);
    }

    /**
     * The holy finale (the Healer's, about 7 s): a holy light pours on her as
     * she rises into her spell, the camera closes in while golden power
     * gathers and she channels with her wings beating; four angel cats
     * appear one by one in front of her, the camera shifts to the boss as
     * they fly to their places around it, they shoot it again and again
     * while it lights up whiter and whiter, a huge explosion bursts from it
     * and its light floods the screen into the winner screen.
     *
     * @param {object} hero - Scene hero.
     */
    _holyFull(hero) {
        const boss = this.showdownBoss;
        boss.box.style.left = getComputedStyle(boss.box).left;
        boss.box.style.transition = 'none';
        boss.animator.stop().playAnimation('idle');
        hero.box.style.zIndex = '3';
        const spell = hero.animator;
        spell.defineSlice('holy_rise', 'holy_spell', { start: 0, end: 5 });
        spell.defineSlice('holy_channel', 'holy_spell', { start: 6, end: 10, loop: true });
        spell.defineSlice('holy_land', 'holy_spell', { start: 11 });
        spell.stop().playAnimation('holy_rise').playAnimation('holy_channel');
        this._holyLight(hero, true);
        this._sfx('holy', { force: true });
        this._sfx('holy_air', { force: true }, 300);

        let channel = null;
        // the camera closes in on her as she rises
        const el = this.arena.el;
        const look = this._cameraLook();
        const heroX = parseFloat(hero.box.style.left);
        const heroH = this._idleBox(hero.state.def)[3] * hero.scale;
        const onHer = look(heroX + 120, hero.y - heroH * 0.7, 1.35);
        this._cameraMove('translate(0px, 0px) scale(1)', onHer, 1800);

        this._after(() => {
            // she channels: a white spell swirl over her and the ground trembles
            this._sfx('charge', { force: true });
            this._sfx('swell', { force: true, volume: 0.7 }, 300);
            const root = this.arena.root;
            const started = performance.now();
            clearInterval(this._rumbleTimer);
            this._rumbleTimer = setInterval(() => {
                const amp = 0.5 + 2.5 * Math.min(1, (performance.now() - started) / 1500);
                root.style.transform = `translate(${((Math.random() * 2 - 1) * amp).toFixed(1)}px, ${((Math.random() * 2 - 1) * amp * 0.7).toFixed(1)}px)`;
            }, 40);
            // a white spell swirl over her while she channels
            const loop = DRAW_DATA.effects.sparkle;
            const [, , cw, ch] = loop.anims.play.box;
            channel = drawEl('div', 'draw-angel-channel');
            // centred on her body as she floats in the spell (about 6 of her pixels above where she stands)
            Object.assign(channel.style, { left: `${heroX}px`, top: `${Math.round(hero.y - heroH * 0.55 - 6 * hero.scale)}px` });
            const swirl = new Sprite(channel, loop, { scale: Math.max(2, Math.round(heroH * 1.5 / Math.max(cw, ch))), pivot: 'center', className: 'draw-sprite' });
            swirl.animator.playAnimation('play');
            this.arena.track(swirl.animator, true);
            channel.animate([{ opacity: 0 }, { opacity: 1 }], { duration: 400, fill: 'both' });
            this.showdownLane.appendChild(channel);
        }, 900);

        // four angel cats appear one by one in front of her
        const front = [[95, -0.95], [150, -0.45], [150, -1.45], [205, -0.95]];
        const cats = [];
        front.forEach(([dx, dy], i) => this._after(() => {
            cats.push(this._angelCat(heroX + dx, hero.y + dy * heroH, false));
            this._sfx('angel', { force: true, pitch: 1 + i * 0.12 });
        }, 1900 + i * 280));

        // the camera shifts to the boss and the cats fly to their places around it
        const body = this._bossBody();
        const onBoss = look(body.x, body.y, 1.25);
        const around = [
            [body.x - body.w * 0.95, body.y - body.h * 0.55, false],
            [body.x - body.w * 1.05, body.y + body.h * 0.2, false],
            [body.x + body.w * 0.95, body.y - body.h * 0.55, true],
            [body.x, body.y - body.h * 1.05, false]
        ];
        this._after(() => {
            clearInterval(this._rumbleTimer);
            this.arena.root.style.transform = '';
            this._cameraMove(onHer, onBoss, 1000);
            this._sfx('swell', { force: true, volume: 0.8, pitch: 1.4 });
            cats.forEach((cat, i) => this._after(() => {
                const [tx, ty, flip] = around[i];
                cat.sprite.animator.stop().playAnimation('move');
                if (flip !== cat.sprite.flip) {
                    cat.box.style.transform = 'scaleX(-1)';
                }
                cat.box.animate([{ left: `${cat.x}px`, top: `${cat.y}px` }, { left: `${Math.round(tx)}px`, top: `${Math.round(ty)}px` }],
                    { duration: 850, easing: 'cubic-bezier(.45, 0, .25, 1)', fill: 'forwards' });
                this._after(() => {
                    Object.assign(cat.box.style, { left: `${Math.round(tx)}px`, top: `${Math.round(ty)}px` });
                    cat.box.getAnimations().forEach(a => a.cancel());
                    cat.x = tx;
                    cat.y = ty;
                    cat.sprite.animator.stop().playAnimation('idle');
                }, 860);
            }, i * 110));
        }, 3200);

        // they shoot it again and again while it lights up
        let glow = null;
        this._after(() => {
            // (animated on the sprite itself: the boss's own styles would win over a class)
            const sprite = boss.box.querySelector('.draw-sprite');
            glow = sprite && sprite.animate([
                { filter: 'brightness(1) drop-shadow(0 0 0 rgba(255, 245, 200, 0))' },
                { filter: 'brightness(2.8) saturate(.35) drop-shadow(0 0 10px #fff) drop-shadow(0 0 30px #ffe58a)' }
            ], { duration: 1500, easing: 'ease-in', fill: 'forwards' });
            this._sfx('radiance', { force: true });
            for (let n = 0; n < 6; n++) {
                cats.forEach((cat, i) => this._after(() => {
                    const at = { x: body.x + (Math.random() - 0.5) * body.w * 0.5, y: body.y + (Math.random() - 0.5) * body.h * 0.5 };
                    this._catShot(cat, at, 0.35);
                    if ((n + i) % 3 === 0) {
                        this._flash(boss.box, 'draw-lane-hit', 160);
                    }
                }, n * 260 + i * 65));
            }
            this._after(() => boss.animator.stop().playAnimation('hurt').playAnimation('idle'), 300);
        }, 4300);

        // a huge explosion bursts from it and its light floods the screen
        this._after(() => {
            // a ground blast: the ring at the bottom of its drawing goes under the boss's feet
            const fx = DRAW_DATA.showdownFx.big_boom;
            const boom = drawEl('div', 'draw-holyboom');
            Object.assign(boom.style, { left: `${Math.round(body.x)}px`, top: '0px' });
            const anim = new Sprite(boom, fx, { scale: 3, pivot: { x: fx.w / 2, y: 122 }, className: 'draw-sprite' }).animator;
            anim.playAnimation('play');
            this.arena.track(anim, true);
            this.showdownLane.appendChild(boom);
            this._sfx('holy_boom', { force: true });
            this._sfx('holy', { force: true, volume: 0.7, pitch: 1.5 }, 120);
            this._flash(this.arena.root, 'draw-shake', 500);
            if (glow) {
                glow.cancel();
            }
            this._bossFalls(true);
            for (const cat of cats) {
                this._catVanish(cat);
            }
            spell.stop().playAnimation('holy_land').playAnimation('idle');
            if (channel) {
                channel.animate([{ opacity: 1 }, { opacity: 0 }], { duration: 300, fill: 'forwards' });
                this._after(() => channel.remove(), 320, true);
            }
            this._after(() => {
                this._whiteout(boom);
                // the camera goes home under the light
                this._after(() => {
                    el.getAnimations().forEach(a => a.cancel());
                    Object.assign(el.style, { transform: '', transition: '', transformOrigin: '' });
                }, 700, true);
            }, 750);
        }, 5900);
    }

    /**
     * The holy finale, small (about 1.6 s): a brief holy light, one angel cat
     * appears in front of the hero, flies at the boss and shoots it three
     * times, knocking it back.
     *
     * @param {object} hero - Scene hero.
     */
    _holySmall(hero) {
        const flash = this._holyLight(hero, false);
        this._after(() => flash.remove(), 1600, true);
        hero.animator.stop().playAnimation('attack_attack').playAnimation('idle');
        const heroX = parseFloat(hero.box.style.left);
        const heroH = this._idleBox(hero.state.def)[3] * hero.scale;
        const cat = this._angelCat(heroX + 90, hero.y - heroH * 0.9);
        this._sfx('angel', { force: true, volume: 0.6 });
        const body = this._bossBody();
        const tx = body.x - body.w * 0.9;
        const ty = body.y - body.h * 0.4;
        this._after(() => {
            cat.sprite.animator.stop().playAnimation('move');
            cat.box.animate([{ left: `${cat.x}px`, top: `${cat.y}px` }, { left: `${Math.round(tx)}px`, top: `${Math.round(ty)}px` }],
                { duration: 420, easing: 'cubic-bezier(.45, 0, .25, 1)', fill: 'forwards' });
        }, 500);
        this._after(() => {
            cat.box.getAnimations().forEach(a => a.cancel());
            Object.assign(cat.box.style, { left: `${Math.round(tx)}px`, top: `${Math.round(ty)}px` });
            cat.x = tx;
            cat.y = ty;
            cat.sprite.animator.stop().playAnimation('idle');
            for (let n = 0; n < 3; n++) {
                this._after(() => {
                    if (this.inScene) {
                        this._catShot(cat, { x: body.x, y: body.y + (n - 1) * 14 }, 0.3);
                    }
                }, n * 180);
            }
        }, 930);
        this._after(() => {
            if (!this.inScene) {
                return;
            }
            const here = parseFloat(getComputedStyle(this.showdownBoss.box).left);
            this.showdownBoss.box.classList.add('draw-lane-white');
            this._after(() => this.showdownBoss.box.classList.remove('draw-lane-white'), 160, true);
            this._knockBack(here);
            this._catVanish(cat);
        }, 1530);
        this._after(() => cat.box.remove(), 2100, true);
    }

    /**
     * A holder standing on the ground line of the lane at x, which hides
     * whatever goes below the ground: what is inside it rises out of the
     * ground or sinks into it (move its content down past y 0).
     *
     * @param {number} x - Lane pixels.
     * @returns {HTMLElement}
     */
    _groundHolder(x) {
        const holder = drawEl('div', 'draw-ground-clip');
        holder.style.left = `${Math.round(x)}px`;
        this.showdownLane.appendChild(holder);
        return holder;
    }

    /**
     * The screen fades to black; the winner screen is put in place while it
     * is all black, then the dark fades away from it.
     */
    _blackout() {
        const dark = drawEl('div', 'draw-blackout');
        this.arena.root.appendChild(dark);
        dark.animate([{ opacity: 0 }, { opacity: 1 }], { duration: 700, easing: 'ease-in', fill: 'forwards' });
        this._after(() => {
            const el = this.arena.el;
            el.getAnimations().forEach(a => a.cancel());
            Object.assign(el.style, { transform: '', transition: '', transformOrigin: '' });
            this._closeShowdown();
            dark.animate([{ opacity: 1 }, { opacity: 0 }], { duration: 1100, delay: 250, easing: 'ease-out', fill: 'forwards' });
            this._after(() => dark.remove(), 1400, true);
        }, 750);
    }

    /**
     * A townsfolk ghost of the dark pact (1 to 3) rising out of the ground at
     * a point of the lane: a ground holder, a lifter that moves it up and
     * down (lane pixels, 0 = standing on the ground) and its sprite.
     *
     * @param {number} n - Which ghost.
     * @param {number} x - Lane pixels.
     * @param {number} rise - How long it takes to come out (ms).
     * @returns {{n: number, holder: HTMLElement, lifter: HTMLElement, sprite: Sprite, x: number, y: number}}
     */
    _pactGhost(n, x, rise) {
        const fx = DRAW_DATA.showdownFx.ghosts;
        const holder = this._groundHolder(x);
        const lifter = drawEl('div', 'draw-pact-ghost');
        holder.appendChild(lifter);
        // mirrors the ghost (it faces right) without moving it: its feet are on the mirror's axis
        const face = drawEl('div', 'draw-pact-ghost');
        lifter.appendChild(face);
        const sprite = new Sprite(face, fx, { scale: 4, pivot: { x: 16, y: 93 }, className: 'draw-sprite' });
        sprite.animator.playAnimation(`g${n}_idle`);
        // the move row's middle frames, looped: arms raised, to drag the boss down
        sprite.animator.defineSlice(`g${n}_raise`, `g${n}_move`, { start: 2, end: 4, loop: true });
        this.arena.track(sprite.animator, true);
        const below = fx.anims.g1_idle.box[3] * 4 + 8;
        lifter.animate([{ transform: `translateY(${below}px)` }, { transform: 'translateY(0)' }],
            { duration: rise, easing: 'cubic-bezier(.2, .6, .35, 1)', fill: 'forwards' });
        return { n, holder, lifter, sprite, x, y: 0, face: (left) => { face.style.transform = left ? 'scaleX(-1)' : ''; } };
    }

    /** Moves a pact ghost to a point (lane pixels; y is how high it floats, negative up), its holder along the ground. */
    _ghostTo(ghost, x, y, ms) {
        ghost.sprite.animator.stop().playAnimation(`g${ghost.n}_move`);
        ghost.holder.animate([{ left: `${ghost.x}px` }, { left: `${Math.round(x)}px` }], { duration: ms, easing: 'cubic-bezier(.45, 0, .3, 1)', fill: 'forwards' });
        ghost.lifter.getAnimations().forEach(a => a.cancel());
        ghost.lifter.animate([{ transform: `translateY(${ghost.y}px)` }, { transform: `translateY(${Math.round(y)}px)` }],
            { duration: ms, easing: 'cubic-bezier(.45, 0, .3, 1)', fill: 'forwards' });
        ghost.x = x;
        ghost.y = y;
        this._after(() => ghost.sprite.animator.stop().playAnimation(`g${ghost.n}_idle`), ms, true);
    }

    /**
     * Fire breathing out of both sides of a hero, angled up, looping (the
     * left one mirrored).
     *
     * @param {object} hero - Scene hero.
     * @returns {HTMLElement[]}
     */
    _pactFires(hero) {
        const fx = DRAW_DATA.showdownFx.firebreath;
        const [, , bw, bh] = this._idleBox(hero.state.def);
        const heroX = parseFloat(hero.box.style.left);
        // close to the hero, from its feet on the ground, behind it (the hero stands at depth 3)
        return [-1, 1].map((side) => {
            const box = drawEl('div', 'draw-pact-fire');
            Object.assign(box.style, { left: `${Math.round(heroX + side * bw * hero.scale * 0.1)}px`, top: `${Math.round(hero.y - 4)}px`,
                transform: `scaleX(${side}) rotate(-38deg)`, zIndex: '2' });
            // the flame comes out of the left end of its drawing: that point goes on the hero's side
            const sprite = new Sprite(box, fx, { scale: 3, pivot: { x: 6, y: 18 }, className: 'draw-sprite' });
            sprite.animator.playAnimation('play');
            this.arena.track(sprite.animator, true);
            this.showdownLane.appendChild(box);
            box.animate([{ opacity: 0 }, { opacity: 1 }], { duration: 350, fill: 'both' });
            return box;
        });
    }

    /**
     * The dark pact finale (about 7.5 s), under its ominous music from the
     * start: the hero concentrates, fire breathing out of both sides as the
     * camera closes in and the scene darkens; three townsfolk ghosts rise out of the ground before them and
     * float to the boss while the camera follows; they grab it, an arcane
     * circle fades in under them and little fires light up around; then they all sink into the ground, the screen fades
     * to black and comes back on the winner screen.
     *
     * @param {object} hero - Scene hero.
     */
    _pactFull(hero) {
        const boss = this.showdownBoss;
        boss.box.style.left = getComputedStyle(boss.box).left;
        boss.box.style.transition = 'none';
        boss.animator.stop().playAnimation('idle');
        hero.animator.stop().playAnimation('idle');
        hero.box.classList.add('draw-pact-glow');
        hero.box.style.zIndex = '3';
        this._sfx('pact_hum', { force: true, volume: 0.45 });
        if (this.sound) {
            this.sound.playMusic(900, 'ominous');
        }

        const look = this._cameraLook();
        const heroX = parseFloat(hero.box.style.left);
        const heroH = this._idleBox(hero.state.def)[3] * hero.scale;
        const onHero = look(heroX + 110, hero.y - heroH * 0.6, 1.35);
        this._cameraMove('translate(0px, 0px) scale(1)', onHero, 1600);

        this._after(() => {
            this._pactFires(hero);
            this._sfx('fire_roar', { force: true, volume: 0.4 });
        }, 400);
        this._after(() => {
            const dark = drawEl('div', 'draw-pact-dark');
            this.showdownScene.insertBefore(dark, this.showdownLane);
            dark.animate([{ opacity: 0 }, { opacity: 1 }], { duration: 900, easing: 'ease-in-out', fill: 'forwards' });
        }, 900);

        // three ghosts rise out of the ground before the hero
        const ghosts = [];
        [110, 190, 270].forEach((dx, i) => this._after(() => {
            ghosts.push(this._pactGhost(i + 1, heroX + dx, 750));
            this._sfx('ghost_rise', { force: true, volume: 0.85, pitch: 1 - i * 0.08 });
        }, 1700 + i * 320));

        // they float to the boss and the camera follows
        const body = this._bossBody();
        const onBoss = look(body.x, body.y, 1.3);
        // around it, looking at it: one on each side and one behind (x, how high it floats, faces left, depth)
        const grab = [[body.x - body.w * 0.62, -body.h * 0.3, false, 3], [body.x + body.w * 0.08, -body.h * 0.62, false, 1],
            [body.x + body.w * 0.62, -body.h * 0.3, true, 3]];
        this._after(() => {
            this._cameraMove(onHero, onBoss, 1100);
            boss.box.style.zIndex = '2';
            ghosts.forEach((ghost, i) => this._after(() => {
                const [x, y, left, depth] = grab[i];
                ghost.holder.style.zIndex = String(depth);
                this._ghostTo(ghost, x, y, 1050);
                // the one passing to the far side turns to face the boss when it arrives
                this._after(() => ghost.face(left), 900, true);
            }, i * 140));
        }, 3000);

        // they grab it: the arcane circle under them, the ominous music, little fires around
        let circle = null;
        this._after(() => {
            this._sfx('grab', { force: true, volume: 0.18 });
            boss.animator.stop().playAnimation('hurt').playAnimation('idle');
            boss.box.classList.add('draw-pact-held');
            const fx = DRAW_DATA.showdownFx.arcane_circle;
            circle = drawEl('div', 'draw-pact-circle');
            Object.assign(circle.style, { left: `${Math.round(body.x)}px`, top: '0px' });
            const ring = new Sprite(circle, fx, { scale: 4, pivot: { x: fx.w / 2, y: 33 }, className: 'draw-sprite' });
            ring.animator.playAnimation('play');
            this.arena.track(ring.animator, true);
            this.showdownLane.insertBefore(circle, boss.box);
            circle.animate([{ opacity: 0 }, { opacity: 0.95 }], { duration: 900, easing: 'ease-in', fill: 'forwards' });
            const flame = DRAW_DATA.showdownFx.little_fire;
            for (let i = 0; i < 8; i++) {
                this._after(() => {
                    const a = (i / 8) * Math.PI * 2 + 0.3;
                    const fire = drawEl('div', 'draw-pact-flame');
                    Object.assign(fire.style, { left: `${Math.round(body.x + Math.cos(a) * body.w * 0.95)}px`,
                        top: `${Math.round(Math.sin(a) * 52)}px`, zIndex: String(Math.sin(a) > 0 ? 6 : 1) });
                    const sprite = new Sprite(fire, flame, { scale: 4, className: 'draw-sprite' });
                    sprite.animator.playAnimation('play');
                    this.arena.track(sprite.animator, true);
                    this.showdownLane.appendChild(fire);
                    fire.animate([{ opacity: 0, transform: 'scale(.3)' }, { opacity: 1, transform: 'scale(1)' }], { duration: 300, fill: 'both' });
                    this._sfx('flame_pop', { force: true, volume: 0.1, pitch: 0.9 + Math.random() * 0.3 });
                }, 400 + i * 130);
            }
        }, 4200);

        // they raise their arms
        this._after(() => {
            for (const ghost of ghosts) {
                ghost.sprite.animator.stop().playAnimation(`g${ghost.n}_raise`);
            }
        }, 5400);

        // they all sink into the ground, the camera closing in on the boss's end
        this._after(() => {
            this._cameraMove(onBoss, look(body.x, body.y * 0.4, 1.8), 1600, 'cubic-bezier(.35, 0, .6, 1)');
            // a ghostly moan sliding down as they drag it under (no defeat thud), quiet under the music
            this._sfx('drag_down', { force: true, volume: 0.55 });
            this._bossFalls(true, true);
            boss.box.classList.remove('draw-pact-held');
            boss.box.classList.add('draw-ground-clip');
            const depth = body.h + 40;
            for (const part of boss.box.children) {
                part.animate([{ translate: '0 0' }, { translate: `0 ${depth}px` }], { duration: 1300, easing: 'cubic-bezier(.55, 0, .9, .45)', fill: 'forwards' });
            }
            for (const ghost of ghosts) {
                ghost.lifter.getAnimations().forEach(a => a.cancel());
                ghost.lifter.animate([{ transform: `translateY(${ghost.y}px)` }, { transform: `translateY(${depth + 140}px)` }],
                    { duration: 1300, easing: 'cubic-bezier(.55, 0, .9, .45)', fill: 'forwards' });
            }
            const root = this.arena.root;
            const started = performance.now();
            clearInterval(this._rumbleTimer);
            this._rumbleTimer = setInterval(() => {
                const amp = 3 * Math.max(0, 1 - (performance.now() - started) / 1500);
                root.style.transform = `translate(${((Math.random() * 2 - 1) * amp).toFixed(1)}px, ${((Math.random() * 2 - 1) * amp * 0.6).toFixed(1)}px)`;
            }, 40);
        }, 5700);

        // the screen fades to black and comes back on the winner screen
        this._after(() => {
            clearInterval(this._rumbleTimer);
            this.arena.root.style.transform = '';
            this._blackout();
        }, 7000);
    }

    /**
     * The dark pact finale, small (about 1.6 s): the hero concentrates, one
     * ghost rises out of the ground before them, floats at the boss, grabs
     * it and passes on, knocking it back.
     *
     * @param {object} hero - Scene hero.
     */
    _pactSmall(hero) {
        hero.box.classList.add('draw-pact-glow');
        this._after(() => hero.box.classList.remove('draw-pact-glow'), 1700, true);
        const heroX = parseFloat(hero.box.style.left);
        const ghost = this._pactGhost(1 + Math.floor(Math.random() * 3), heroX + 100, 450);
        this._sfx('ghost_rise', { force: true, volume: 0.8 });
        const body = this._bossBody();
        this._after(() => this._ghostTo(ghost, body.x - body.w * 0.3, -body.h * 0.25, 500), 500);
        this._after(() => {
            if (!this.inScene) {
                return;
            }
            const here = parseFloat(getComputedStyle(this.showdownBoss.box).left);
            this._sfx('grab', { force: true, volume: 0.18 });
            this._knockBack(here);
            ghost.sprite.animator.stop().playAnimation(`g${ghost.n}_pass`, { onSequenceEnd: () => ghost.holder.remove() });
        }, 1050);
        this._after(() => ghost.holder.remove(), 2000, true);
    }

    /**
     * Slow motion: every sprite and every running animation of the stage
     * (and the music, lowered) plays at `rate` until the returned function
     * brings time back. Animations started meanwhile run at normal speed.
     *
     * @param {number} rate - 0.15 = almost still.
     * @param {number} [duck] - How low the music goes meanwhile (1 = not lowered).
     * @returns {Function} Restores the normal speed.
     */
    _slowMotion(rate, duck = 0.35) {
        const sprites = this.arena.animators.map(a => [a, a.playbackRate]);
        for (const [a, r] of sprites) {
            a.setPlaybackRate(r * rate);
        }
        const running = this.arena.root.getAnimations ? this.arena.root.getAnimations({ subtree: true }) : [];
        for (const a of running) {
            a.playbackRate = rate;
        }
        if (this.sound) {
            this.sound.duckMusic(duck, 250);
        }
        let done = false;
        const restore = () => {
            if (done) {
                return;
            }
            done = true;
            this._slowRestore = null;
            for (const [a, r] of sprites) {
                a.setPlaybackRate(r);
            }
            for (const a of running) {
                a.playbackRate = 1;
            }
            if (this.sound) {
                this.sound.duckMusic(1, 120);
            }
        };
        // a skip, a hidden tab or the winner screen undoes it too
        this._slowRestore = restore;
        return restore;
    }

    /**
     * One of Santa's elves standing on the lane at x: a holder that moves it
     * and its sprite (32×32, scale 4). As a present it shows the last frame of
     * its transform (the elf turned into a wrapped gift).
     *
     * @param {number} x - Lane pixels.
     * @param {boolean} [asGift] - Show it as a present.
     * @returns {{holder: HTMLElement, sprite: Sprite, x: number}}
     */
    _elf(x, asGift = false) {
        const holder = drawEl('div', 'draw-elf');
        holder.style.left = `${Math.round(x)}px`;
        const sprite = new Sprite(holder, DRAW_DATA.showdownFx.elf, { scale: 4, pivot: { x: 15, y: 32 }, className: 'draw-sprite' });
        sprite.animator.defineSlice('arrive', 'transform', { reverse: true });
        if (asGift) {
            sprite.hold('transform');
        }
        else {
            sprite.animator.playAnimation('jump');
        }
        this.arena.track(sprite.animator, true);
        this.showdownLane.appendChild(holder);
        return { holder, sprite, x };
    }

    /** A present falls from the sky onto the lane at x and pops into an elf, who cheers. */
    _giftDrop(x, fall, delay = 0) {
        const elf = this._elf(x, true);
        elf.holder.animate([{ transform: `translateY(${-fall}px)` }, { transform: 'translateY(0)' }],
            { duration: 520, delay, easing: 'cubic-bezier(.5, 0, .9, .5)', fill: 'backwards' });
        this._after(() => {
            elf.sprite.animator.stop().playAnimation('arrive').playAnimation('jump');
            this._sfx('gift_pop', { force: true, volume: 0.6, pitch: 0.9 + Math.random() * 0.3 });
            this._sfx('jingle', { force: true, volume: 0.5 });
        }, delay + 520);
        return elf;
    }

    /** An explosion sprite with its foot on a lane point. */
    _boomAt(fx, x, y, scale, foot) {
        const box = drawEl('div', 'draw-holyboom');
        Object.assign(box.style, { left: `${Math.round(x)}px`, top: `${Math.round(y)}px` });
        const anim = new Sprite(box, fx, { scale, pivot: { x: fx.w / 2, y: foot }, className: 'draw-sprite' }).animator;
        // gone when it ends (its last frame is a few specks)
        anim.playAnimation('play', { onSequenceEnd: () => box.remove() });
        this.arena.track(anim, true);
        this.showdownLane.appendChild(box);
        return box;
    }

    /** Snow falling over the scene: small flakes drifting down, forever. */
    _snow() {
        const snow = drawEl('div', 'draw-snow');
        for (let i = 0; i < 70; i++) {
            const flake = drawEl('i');
            const size = Math.random() < 0.3 ? 6 : 3;
            Object.assign(flake.style, { left: `${(Math.random() * 100).toFixed(1)}%`, width: `${size}px`, height: `${size}px`,
                animationDuration: `${(4 + Math.random() * 4).toFixed(2)}s`, animationDelay: `${(-Math.random() * 8).toFixed(2)}s` });
            flake.style.setProperty('--drift', `${Math.round((Math.random() - 0.5) * 120)}px`);
            snow.appendChild(flake);
        }
        this.showdownScene.insertBefore(snow, this.showdownLane);
        return snow;
    }

    /**
     * Santa's finale (Entrega Explosiva, about 9.5 s): a Christmas tune and
     * falling snow; Santa pulls a present from his coat (then idles, the
     * present a sprite of its own behind his glove); it floats up on its own
     * as the camera closes in, drifts down before him, lands and pops into an
     * elf in a puff of magic; more presents drop all at once around it and,
     * once they have all landed, pop into elves one after another;
     * (as he leaps, his line plays: audio/santa_merry_christmas.mp3);
     * the elves run to the boss with presents and turn back into presents
     * around it; Santa leaps, hangs in slow motion at the top of his jump,
     * and slams down by the boss: a snow plume, a heavy shake, one big
     * explosion on the boss and small ones out of every present, and the
     * blast's light floods the screen into the winner screen.
     *
     * @param {object} hero - Scene hero (Santa).
     */
    _giftsFull(hero) {
        const boss = this.showdownBoss;
        boss.box.style.left = getComputedStyle(boss.box).left;
        boss.box.style.transition = 'none';
        boss.animator.stop().playAnimation('idle');
        hero.box.style.zIndex = '4';
        const santa = hero.animator;
        santa.defineSlice('slam_rise', 'slam', { start: 0, end: 1 });
        santa.defineSlice('slam_air', 'slam', { start: 2, end: 2, loop: true });
        santa.defineSlice('slam_land', 'slam', { start: 3 });
        santa.stop().playAnimation('pull_gift').playAnimation('idle');
        if (this.sound) {
            this.sound.playMusic(500, 'christmas');
            this.sound.loadClip(SANTA_LINE);
        }
        this._snow();

        const look = this._cameraLook();
        const heroX = parseFloat(hero.box.style.left);
        const heroH = this._idleBox(hero.state.def)[3] * hero.scale;
        const body = this._bossBody();
        const onSanta = look(heroX + 120, hero.y - heroH * 0.6, 1.3);
        this._cameraMove('translate(0px, 0px) scale(1)', onSanta, 1200);

        // the present he pulled from his coat: its own sprite, drawn behind his glove where the pull leaves it
        const giftFx = DRAW_DATA.showdownFx.santa_gift;
        const [ax, ay] = hero.state.def.anchor;
        const gift = drawEl('div', 'draw-elf');
        Object.assign(gift.style, { left: `${Math.round(heroX + 11 * hero.scale)}px`, top: `${Math.round(hero.y - 16 * hero.scale)}px`, zIndex: '3' });
        const giftSprite = new Sprite(gift, giftFx, { scale: hero.scale, pivot: { x: ax, y: ay }, className: 'draw-sprite' });
        giftSprite.animator.playAnimation('play');
        this.arena.track(giftSprite.animator, true);
        gift.style.visibility = 'hidden';
        this.showdownLane.appendChild(gift);
        this._after(() => { gift.style.visibility = ''; }, 600);

        // it floats up on its own, the camera closing in on it, then drifts down before him and lands
        const spots = [heroX + 220, heroX + 320, heroX + 140, heroX + 420, heroX + 520].map(x => Math.min(x, body.x - body.w));
        // where the present is in the lane, from the corner of its sprite's frame (its drawing: box of the Gift row)
        const [gbx, gby, gbw, gbh] = giftFx.anims.play.box;
        const giftAt = { x: heroX + (11 + gbx + gbw / 2 - ax) * hero.scale, y: hero.y + (-16 + gby + gbh - ay) * hero.scale };
        const rise = 150;
        const land = { x: spots[0] - giftAt.x, y: -giftAt.y + hero.y };
        this._after(() => {
            this._sfx('jingle', { force: true, volume: 0.45 });
            gift.animate([
                { transform: 'translate(0, 0)' },
                { transform: `translate(4px, ${-rise * 0.6}px)`, offset: 0.5 },
                { transform: `translate(-4px, ${-rise}px)` }
            ], { duration: 900, easing: 'ease-out', fill: 'forwards' });
            this._cameraMove(onSanta, look(giftAt.x, giftAt.y - rise, 1.65), 900, 'cubic-bezier(.3, 0, .3, 1)');
        }, 900);
        this._after(() => {
            gift.getAnimations().forEach(a => a.cancel());
            gift.animate([
                { transform: `translate(-4px, ${-rise}px)` },
                { transform: `translate(${land.x * 0.6}px, ${-rise - 30}px)`, offset: 0.45 },
                { transform: `translate(${land.x}px, ${land.y}px)` }
            ], { duration: 700, easing: 'cubic-bezier(.45, 0, .7, 1)', fill: 'forwards' });
            this._cameraMove(look(giftAt.x, giftAt.y - rise, 1.65), look(spots[0], -heroH * 0.4, 1.4), 700);
        }, 2300);

        // at the top it shines for a moment, striped rays turning behind it
        this._after(() => {
            const rays = drawEl('div', 'draw-gift-rays');
            Object.assign(rays.style, { left: `${Math.round(giftAt.x - 4)}px`, top: `${Math.round(giftAt.y - rise - gbh * hero.scale / 2)}px` });
            this.showdownLane.insertBefore(rays, gift);
            rays.animate([
                { opacity: 0, transform: 'translate(-50%, -50%) scale(.3) rotate(0deg)' },
                { opacity: 1, transform: 'translate(-50%, -50%) scale(1) rotate(25deg)', offset: 0.3 },
                { opacity: 1, transform: 'translate(-50%, -50%) scale(1.05) rotate(55deg)', offset: 0.7 },
                { opacity: 0, transform: 'translate(-50%, -50%) scale(1.15) rotate(75deg)' }
            ], { duration: 650, easing: 'ease-out', fill: 'forwards' });
            this._after(() => rays.remove(), 700, true);
            gift.animate([{ filter: 'brightness(1)' }, { filter: 'brightness(2.2) drop-shadow(0 0 10px #fff6c8)', offset: 0.3 }, { filter: 'brightness(1)' }],
                { duration: 650, easing: 'ease-out' });
            this._sfx('gift_shine', { force: true });
        }, 1800);

        // it lands and, in a puff of magic, becomes an elf
        const elves = [];
        const poof = (x) => this._boomAt(DRAW_DATA.showdownFx.poof, x, -30, 4, 26);
        const pop = (elf) => {
            elf.sprite.animator.stop().playAnimation('arrive').playAnimation('jump');
            this._sfx('gift_pop', { force: true, volume: 0.6, pitch: 0.9 + Math.random() * 0.3 });
            this._sfx('jingle', { force: true, volume: 0.4 });
        };
        this._after(() => {
            gift.remove();
            poof(spots[0]);
            const elf = this._elf(spots[0], true);
            elves.push(elf);
            pop(elf);
        }, 3000);

        // the other presents drop all at once around it; they pop into elves only once they have all landed
        const mid = look((heroX + body.x) / 2, -110, 1.05);
        this._after(() => {
            this._cameraMove(look(spots[0], -heroH * 0.4, 1.4), mid, 800);
            for (const x of spots.slice(1)) {
                const elf = this._elf(x, true);
                elf.holder.animate([{ transform: 'translateY(-640px)' }, { transform: 'translateY(0)' }],
                    { duration: 560, easing: 'cubic-bezier(.5, 0, .9, .5)', fill: 'backwards' });
                elves.push(elf);
            }
            this._after(() => this._sfx('gift_pop', { force: true, volume: 0.5, pitch: 0.6 }), 560);
        }, 3400);
        this._after(() => elves.slice(1).forEach((elf, i) => this._after(() => {
            poof(elf.x);
            pop(elf);
        }, i * 110)), 4100);

        // the elves run to the boss carrying presents, and turn back into presents around it (the camera follows them)
        const pile = [-0.95, -0.45, 0.2, 0.7, 1.1].map((k, i) => [body.x + k * body.w * 0.85, i % 2 ? -10 : 6]);
        const onPile = look(body.x, -heroH * 0.35, 1.25);
        this._after(() => {
            this._cameraMove(mid, onPile, 1400);
            elves.forEach((elf, i) => this._after(() => {
                const [tx, ty] = pile[i];
                elf.sprite.animator.stop().playAnimation('carry');
                elf.holder.animate([{ left: `${elf.x}px`, top: '0px' }, { left: `${Math.round(tx)}px`, top: `${ty}px` }],
                    { duration: 950, easing: 'cubic-bezier(.3, 0, .6, 1)', fill: 'forwards' });
                elf.x = tx;
                elf.holder.style.zIndex = ty > 0 ? '5' : '1';
                this._after(() => {
                    // back into a present, in a puff of magic
                    elf.sprite.animator.stop().playAnimation('transform');
                    poof(tx);
                    this._sfx('gift_pop', { force: true, volume: 0.45, pitch: 0.8 + i * 0.06 });
                }, 950);
            }, i * 90));
        }, 4800);

        // Santa leaps; at the top of his jump time almost stops
        const dx = body.x - body.w * 0.8 - heroX;
        const apex = { x: dx * 0.55, y: -330 };
        let restore = null;
        this._after(() => {
            santa.stop().playAnimation('slam_rise').playAnimation('slam_air');
            this._cameraMove(onPile, look(heroX + apex.x + 40, apex.y - heroH * 0.5, 1.4), 600,
                'cubic-bezier(.2, .6, .3, 1)');
            hero.box.animate([{ transform: 'translate(0, 0)' }, { transform: `translate(${apex.x}px, ${apex.y}px)` }],
                { duration: 560, easing: 'cubic-bezier(.15, .7, .35, 1)', fill: 'forwards' });
            this._sfx('leap', { force: true });
        }, 6900);
        // his line once he is in the air, the music well down under it (it comes back at the slam)
        this._after(() => {
            if (this.sound) {
                this.sound.duckMusic(0.12, 200);
                // loud and clear: at full scale with the default volume
                this.sound.playClip(SANTA_LINE, { volume: 1.8 });
            }
        }, 7200);
        this._after(() => {
            restore = this._slowMotion(0.12, 0.12);
            this._sfx('slowmo', { force: true, volume: 0.55 });
            this._sfx('slowmo_air', { force: true, volume: 0.5 }, 40);
            // a slow drift at the top while time is nearly still
            hero.box.getAnimations().forEach(a => a.cancel());
            hero.box.animate([{ transform: `translate(${apex.x}px, ${apex.y}px)` }, { transform: `translate(${apex.x + 14}px, ${apex.y - 6}px)` }],
                { duration: 850, easing: 'ease-in-out', fill: 'forwards' });
        }, 7460);

        // the slam
        const landing = this._cameraLook()(body.x - body.w * 0.3, body.y, 1.3);
        this._after(() => {
            if (restore) {
                restore();
            }
            hero.box.getAnimations().forEach(a => a.cancel());
            hero.box.animate([{ transform: `translate(${apex.x + 14}px, ${apex.y - 6}px)` }, { transform: `translate(${dx}px, 0)` }],
                { duration: 210, easing: 'cubic-bezier(.6, 0, 1, .6)', fill: 'forwards' });
            this._cameraMove(look(heroX + apex.x + 40, apex.y - heroH * 0.5, 1.4), landing, 210, 'cubic-bezier(.6, 0, 1, .6)');
        }, 8310);
        this._after(() => {
            santa.stop().playAnimation('slam_land').playAnimation('idle');
            this._sfx('slam', { force: true });
            this._sfx('holy_boom', { force: true, volume: 0.8 }, 60);
            const big = this._boomAt(DRAW_DATA.showdownFx.big_boom, body.x, 0, 3, 122);
            pile.forEach(([x, y], i) => this._after(() => {
                const elf = elves[i];
                if (elf) {
                    elf.holder.remove();
                }
                this._boomAt(DRAW_DATA.showdownFx.small_boom, x, y, 2, 72);
                this._sfx('blast', { force: true, volume: 0.35, pitch: 0.9 + Math.random() * 0.4 });
            }, 80 + i * 70));
            this._bossFalls(true);
            // a heavy shake that keeps going through the wipe, small explosions still bursting around the boss
            const root = this.arena.root;
            const started = performance.now();
            clearInterval(this._rumbleTimer);
            this._rumbleTimer = setInterval(() => {
                const amp = 4 + 10 * Math.max(0, 1 - (performance.now() - started) / 900);
                root.style.transform = `translate(${((Math.random() * 2 - 1) * amp).toFixed(1)}px, ${((Math.random() * 2 - 1) * amp * 0.8).toFixed(1)}px)`;
            }, 30);
            for (let k = 0; k < 11; k++) {
                this._after(() => {
                    const x = body.x + (Math.random() - 0.5) * body.w * 2.4;
                    const y = (Math.random() - 0.3) * 40;
                    this._boomAt(DRAW_DATA.showdownFx.small_boom, x, y, 2, 72);
                    this._sfx('blast', { force: true, volume: 0.25, pitch: 0.8 + Math.random() * 0.5 });
                }, 450 + k * 110);
            }
            this._after(() => {
                this._whiteout(big);
                this._after(() => {
                    clearInterval(this._rumbleTimer);
                    root.style.transform = '';
                    const el = this.arena.el;
                    el.getAnimations().forEach(a => a.cancel());
                    Object.assign(el.style, { transform: '', transition: '', transformOrigin: '' });
                }, 760, true);
            }, 900);
        }, 8520);
    }

    /**
     * Santa's finale, small (about 1.3 s): he throws a present at the boss.
     * The present is drawn in his own throw frames until it leaves his
     * hands; only then (the throw's third frame) does the present's sprite
     * appear, exactly where his second frame drew it, fly to the boss and
     * burst there, knocking it back.
     *
     * @param {object} hero - Scene hero (Santa).
     */
    _giftsSmall(hero) {
        hero.animator.stop().playAnimation('attack_throw').playAnimation('idle');
        const heroX = parseFloat(hero.box.style.left);
        const body = this._bossBody();
        const fx = DRAW_DATA.showdownFx.santa_gift;
        const [ax, ay] = hero.state.def.anchor;
        const [gbx, gby, gbw, gbh] = fx.anims.play.box;
        // where the present is in his throw's second frame: 1 px right and 28 px up from its own sprite's frame
        const shift = { x: 1 * hero.scale, y: -28 * hero.scale };
        const from = { x: heroX + shift.x + (gbx + gbw / 2 - ax) * hero.scale, y: hero.y + shift.y + (gby + gbh / 2 - ay) * hero.scale };
        const to = { x: body.x - body.w * 0.3, y: body.y };
        const flight = 420;
        const releaseMs = hero.state.def.anims.attack_throw.durations.slice(0, 2).reduce((a, b) => a + b, 0);
        this._after(() => {
            if (!this.inScene) {
                return;
            }
            const gift = drawEl('div', 'draw-elf');
            Object.assign(gift.style, { left: `${Math.round(heroX + shift.x)}px`, top: `${Math.round(hero.y + shift.y)}px`, zIndex: '5',
                // it spins about its own middle (its holder's corner is where Santa's feet would be)
                transformOrigin: `${(gbx + gbw / 2 - ax) * hero.scale}px ${(gby + gbh / 2 - ay) * hero.scale}px` });
            const sprite = new Sprite(gift, fx, { scale: hero.scale, pivot: { x: ax, y: ay }, className: 'draw-sprite' });
            sprite.animator.playAnimation('play');
            this.arena.track(sprite.animator, true);
            this.showdownLane.appendChild(gift);
            const dx = to.x - from.x;
            const dy = to.y - from.y;
            gift.animate([
                { transform: 'translate(0, 0) rotate(0deg)' },
                { transform: `translate(${dx * 0.5}px, ${dy * 0.5 - 70}px) rotate(180deg)`, offset: 0.5 },
                { transform: `translate(${dx}px, ${dy}px) rotate(360deg)` }
            ], { duration: flight, easing: 'linear', fill: 'forwards' });
            this._sfx('jingle', { force: true, volume: 0.4 });
            this._after(() => {
                gift.remove();
                if (!this.inScene) {
                    return;
                }
                const here = parseFloat(getComputedStyle(this.showdownBoss.box).left);
                this._boomAt(DRAW_DATA.showdownFx.small_boom, to.x, to.y + body.h * 0.5, 3, 72);
                this._sfx('blast', { force: true, volume: 0.5 });
                this._knockBack(here);
            }, flight, true);
        }, releaseMs);
    }

    /**
     * The content box of a sprite's idle pose.
     *
     * @param {object} def - Hero or boss definition.
     * @returns {number[]} [x, y, w, h]
     */
    _idleBox(def) {
        const idle = Array.isArray(def.anims.idle) ? def.anims.idle[0] : def.anims.idle;
        return idle.box || [0, 0, def.w, def.h];
    }

    /**
     * The final blast's light floods the screen from the impact point; the
     * winner screen is put in place while it is all white, then the light
     * fades out over it.
     *
     * @param {HTMLElement} blast - The explosion element (the light's origin).
     */
    _whiteout(blast) {
        const scale = drawScreenScale(this.arena.el);
        const arena = this.arena.el.getBoundingClientRect();
        const at = blast.getBoundingClientRect();
        const light = drawEl('div', 'draw-whiteout');
        light.appendChild(drawEl('div', 'draw-whiteout-glow'));
        light.style.setProperty('--x', `${Math.round((at.left - arena.left) / scale)}px`);
        light.style.setProperty('--y', `${Math.round((at.top - arena.top) / scale)}px`);
        this.arena.el.appendChild(light);
        this._after(() => {
            this._closeShowdown();
            light.classList.add('draw-whiteout-fade');
            this._after(() => light.remove(), 1800, true);
        }, 800);
    }

    /**
     * Everyone spoke: the boss stops, is struck down, and the winners are celebrated.
     *
     * @param {boolean} [flash] - The screen flash takes over the transition to the winner screen.
     * @param {boolean} [quiet] - Without the defeat's thud (a finale with a sound of its own for it).
     */
    _bossFalls(flash, quiet = false) {
        clearInterval(this._showdownTick);
        const boss = this.showdownBoss;
        boss.box.style.left = getComputedStyle(boss.box).left;
        boss.box.style.transition = 'none';
        boss.animator.stop().playAnimation('hurt').playAnimation('die');
        boss.box.classList.add('draw-lane-dead');
        this.countdown.textContent = '';
        if (!quiet) {
            this._sfx('boss_down', { force: true }, 150);
        }
        if (!flash) {
            this._after(() => this._closeShowdown(), 2200);
        }
    }

    /** Time is up: the boss strikes whoever stayed silent, who loses the prize. */
    _execute() {
        clearInterval(this._showdownTick);
        if (!this.inScene || !this.showdownLeft.size) {
            return;
        }
        if (document.hidden) {
            for (const id of this.showdownLeft) {
                this.showdownHeroes.get(id).box.classList.add('draw-executed');
            }
            this._resolveScene();
            return;
        }
        this._finishing = true;
        const boss = this.showdownBoss;
        boss.animator.stop().playAnimation('melee').playAnimation('idle');
        this.countdown.textContent = '0';
        this._after(() => {
            this._sfx('execute', { force: true });
            this._flash(this.arena.el, 'draw-shake');
            for (const id of this.showdownLeft) {
                const hero = this.showdownHeroes.get(id);
                hero.animator.stop().playAnimation('death');
                hero.box.classList.add('draw-executed');
                hero.box.appendChild(drawEl('div', 'draw-stamp', drawT('showdown.executed')));
            }
            this._after(() => this._closeShowdown(), 2600);
        }, this.arena.bossDef.windupMs.melee);
    }

    /**
     * Ends the showdown and shows who kept the prize (and who lost it).
     *
     * @param {boolean} [instant] - Straight to the winner screen, without its sounds.
     */
    _closeShowdown(instant = false) {
        if (!this.inScene) {
            return;
        }
        this.inScene = false;
        const kept = this.showdownIds.filter(id => !this.showdownLeft.has(id));
        const forfeited = this.showdownIds.filter(id => this.showdownLeft.has(id));
        this.showdownScene.remove();
        if (this.sound) {
            this.sound.stopMusic(400);
        }
        this._finale(kept, forfeited, instant);
    }

    /**
     * The scene camera back home, whatever a finale left: no zoom, no shake,
     * time at its normal speed (the winner screen never inherits them).
     */
    _cameraHome() {
        clearInterval(this._rumbleTimer);
        if (this._slowRestore) {
            this._slowRestore();
        }
        const el = this.arena.el;
        el.getAnimations().forEach(a => a.cancel());
        Object.assign(el.style, { transform: '', transition: '', transformOrigin: '' });
        this.arena.root.style.transform = '';
    }

    /**
     * Fits the winner screen in its room: when its content is taller (many
     * winners, the confirm button under them), the winners shrink until the
     * title and everything under them are on screen. Call again after adding
     * to the screen (the page's confirm button).
     */
    fitResult() {
        const panel = this.arena.el.querySelector('.draw-result');
        const champions = panel && panel.querySelector('.draw-champions');
        if (!champions) {
            return;
        }
        champions.style.zoom = '';
        const style = getComputedStyle(panel);
        const room = panel.clientHeight - parseFloat(style.paddingTop) - parseFloat(style.paddingBottom) - 8;
        const kids = [...panel.children];
        const scale = drawScreenScale(this.arena.el);
        const used = (kids[kids.length - 1].getBoundingClientRect().bottom - kids[0].getBoundingClientRect().top) / scale;
        if (used > room) {
            const tall = champions.offsetHeight;
            champions.style.zoom = String(Math.max(0.45, (tall - (used - room)) / tall));
        }
    }

    /**
     * The final screen: the winners who kept the prize over the golden rays,
     * or, when nobody did, who lost it.
     *
     * @param {string[]} winners - Winners keeping the prize.
     * @param {string[]} forfeited - Winners who lost it in the showdown.
     * @param {boolean} instant - True when skipping.
     */
    _finale(winners, forfeited, instant) {
        if (this.finished) {
            return;
        }
        this.finished = true;
        this._cameraHome();
        this.result.confirmed = winners.slice();
        this.result.forfeited = forfeited.slice();
        for (const id of winners) {
            this.players.get(id).el.classList.add('draw-winner');
        }
        const panel = drawEl('div', 'draw-result');
        const lost = !winners.length && forfeited.length;
        panel.appendChild(drawEl('div', 'draw-result-title',
            drawT(lost ? 'showdown.lost_title' : winners.length > 1 ? 'result.winners' : 'result.winner')));
        const many = winners.length > 3;
        const champions = drawEl('div', many ? 'draw-champions draw-champions-many' : 'draw-champions');
        for (const id of winners) {
            const state = this.players.get(id);
            champions.appendChild(many ? this._champion(state, 3, 190)
                : this._champion(state, winners.length > 1 ? 4 : DRAW_CHAMPION_SCALE));
        }
        if (lost) {
            const names = drawEl('div', 'draw-champion-name draw-lost-name', forfeited.map(id => this.players.get(id).name).join(', '));
            champions.appendChild(names);
        }
        else if (!winners.length) {
            champions.appendChild(drawEl('div', 'draw-champion-name', drawT('result.nobody')));
        }
        panel.appendChild(champions);
        if (forfeited.length && winners.length) {
            panel.appendChild(drawEl('div', 'draw-result-meta draw-lost-line',
                drawT('showdown.lost_line', { names: forfeited.map(id => this.players.get(id).name).join(', ') })));
        }
        panel.appendChild(drawEl('div', 'draw-result-meta',
            drawT('result.meta', { bosses: this.result.cycles, seconds: Math.round(this.result.durationMs / 1000) })));
        this.arena.el.appendChild(panel);
        this.fitResult();

        if (this.sound) {
            this.sound.stopMusic(instant ? 300 : 700);
        }
        if (!instant && winners.length) {
            this._sfx('fanfare');
            this._sfx('coin', {}, 1000);
        }
        this._celebrate = setInterval(() => {
            if (document.hidden) {
                return;
            }
            for (const anim of this.championAnimators || []) {
                anim.animator.stop().playAnimation(anim.attack).playAnimation('idle');
            }
        }, 3500);
        if (this.onEnd) {
            this.onEnd(this.result);
        }
    }
}
