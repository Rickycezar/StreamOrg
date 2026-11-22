/**
 * SpriteSheet and Sprite
 *
 * SpriteSheet: one sheet of sprite data ({ url, w, h, anims, anchor?, aura? },
 * as tools/build_draw_sprites.py writes it), turned once into the frames and
 * named animations an animator plays, with the sheet's points: where the
 * character stands (its pivot) and, per animation and frame, where an aura
 * sits. Sheets are cached per sprite-data object, so a crowd wearing the
 * same hero builds its frames once.
 *
 * Sprite: a sheet drawn in a page element at a point. It is placed by its
 * pivot (give the point where the feet go, not a box), can be mirrored, and
 * carries children: other sprites or elements that follow one of its
 * points frame by frame (an aura on the feet, an effect on a hand) or stay
 * put. The game talks to the sprite; the sprite handles its holder element,
 * its animator and its children.
 *
 * Needs engine/clock.js and img_sprites.js (SpriteAnimator) loaded first.
 * Part of the sprite engine (see ENGINE.md).
 *
 * @author Henrique Cezar
 * @license MIT
 */
class SpriteSheet {
    /**
     * @param {object} def - Sprite data: { url, w, h, anims: name → segment or [segments], anchor?, aura? };
     *     a segment is { row, count, durations, box?, loop? }.
     */
    constructor(def) {
        this.def = def;
        this.url = def.url;
        this.w = def.w;
        this.h = def.h;
        this.frames = [];
        this.animations = {};
        this.lastFrame = {};
        for (const [name, anim] of Object.entries(def.anims)) {
            const segments = Array.isArray(anim) ? anim : [anim];
            const sequence = [];
            for (const seg of segments) {
                for (let c = 0; c < seg.count; c++) {
                    this.frames.push({ x: c * def.w, y: seg.row * def.h, w: def.w, h: def.h });
                    sequence.push({ frameIndex: this.frames.length - 1, duration: seg.durations[c] || 100 });
                }
            }
            this.animations[name] = { sequence, loop: segments.some(seg => seg.loop) };
            this.lastFrame[name] = sequence[sequence.length - 1].frameIndex;
        }
    }

    /**
     * The sheet of a sprite-data object, built once and reused.
     *
     * @param {object|SpriteSheet} def
     * @returns {SpriteSheet}
     */
    static of(def) {
        if (def instanceof SpriteSheet) {
            return def;
        }
        let sheet = SpriteSheet._cache.get(def);
        if (!sheet) {
            sheet = new SpriteSheet(def);
            SpriteSheet._cache.set(def, sheet);
        }
        return sheet;
    }

    /** The idle pose's content box [x, y, w, h] (the whole frame when unknown). */
    idleBox() {
        const idle = this.def.anims.idle;
        const seg = Array.isArray(idle) ? idle[0] : idle;
        return (seg && seg.box) || [0, 0, this.w, this.h];
    }

    /**
     * A point of the sheet, in frame pixels:
     * - "feet": where the character stands: its anchor when the data has one
     *   (heroes), else the bottom centre of the idle pose;
     * - "box": the top left of the idle pose's content box (a sprite drawn
     *   inside a box the size of its idle pose: the boss);
     * - "center": the middle of the frame (effects, projectiles);
     * - "top-left": the frame's corner.
     *
     * @param {string|{x: number, y: number}} [name] - Point name, or the point itself.
     * @param {boolean} [flip] - The sprite is drawn mirrored (mirrors x).
     * @returns {{x: number, y: number}}
     */
    pivot(name = 'feet', flip = false) {
        let point;
        if (typeof name === 'object') {
            point = name;
        }
        else if (name === 'feet' && this.def.anchor) {
            point = { x: this.def.anchor[0], y: this.def.anchor[1] };
        }
        else if (name === 'feet' || name === 'box') {
            const [bx, by, bw, bh] = this.idleBox();
            point = name === 'box' ? { x: bx, y: by } : { x: bx + bw / 2, y: by + bh };
        }
        else if (name === 'center') {
            point = { x: this.w / 2, y: this.h / 2 };
        }
        else {
            point = { x: 0, y: 0 };
        }
        return { x: flip ? this.w - point.x : point.x, y: point.y };
    }

    /**
     * Where an aura sits in one frame of an animation (the hero's own data:
     * see aura_lab.html), or null when that animation shows no aura or the
     * sheet has no aura data.
     *
     * @param {string} anim - Animation name.
     * @param {number} step - Frame of the animation (0 = first).
     * @returns {{x: number, y: number}|null}
     */
    auraPoint(anim, step) {
        const data = this.def.aura && this.def.aura.anims[anim];
        if (!data || !data.on) {
            return null;
        }
        const point = data.anchors[Math.min(step, data.anchors.length - 1)];
        return point ? { x: point[0], y: point[1] } : null;
    }

    /**
     * A SpriteAnimator of this sheet in an element, with every animation
     * defined (and lastFrame: the last frame of each, to freeze a pose).
     *
     * @param {HTMLElement} holder
     * @param {number} [scale]
     * @param {object} [options] - Passed to SpriteAnimator (clock).
     * @returns {SpriteAnimator}
     */
    animator(holder, scale = 1, options = {}) {
        const animator = new SpriteAnimator(holder, this.url, { w: this.w, h: this.h }, this.frames, scale, options);
        animator.lastFrame = this.lastFrame;
        for (const [name, { sequence, loop }] of Object.entries(this.animations)) {
            animator.defineAnimation(name, sequence, loop);
        }
        return animator;
    }
}

SpriteSheet._cache = new WeakMap();

class Sprite {
    /**
     * @param {HTMLElement} parent - Element the sprite is drawn in (positioned).
     * @param {object|SpriteSheet} sheet - Sprite data or sheet.
     * @param {object} [options]
     * @param {number} [options.scale] - Pixel scale (default 1).
     * @param {boolean} [options.flip] - Draw mirrored.
     * @param {string|{x: number, y: number}} [options.pivot] - Point placed at `at` (default "feet"; see SpriteSheet.pivot).
     * @param {number[]} [options.at] - [x, y] in the parent, in page pixels (default [0, 0]).
     * @param {string} [options.className] - Classes of the holder element (for the game's CSS).
     * @param {EngineClock} [options.clock]
     */
    constructor(parent, sheet, options = {}) {
        this.sheet = SpriteSheet.of(sheet);
        this.parent = parent;
        this.scale = options.scale || 1;
        this.flip = !!options.flip;
        this.pivotName = options.pivot || 'feet';
        this.children = new Map();
        this.element = document.createElement('div');
        if (options.className) {
            this.element.className = options.className;
        }
        Object.assign(this.element.style, {
            position: 'absolute',
            lineHeight: '0',
            textAlign: 'left',
            width: `${this.sheet.w * this.scale}px`,
            height: `${this.sheet.h * this.scale}px`,
            transform: this.flip ? 'scaleX(-1)' : ''
        });
        this.moveTo(...(options.at || [0, 0]));
        parent.appendChild(this.element);
        this.animator = this.sheet.animator(this.element, this.scale, { clock: options.clock });
        this.animator.onFrameChange = (frameIndex, name, step) => this._frameChanged(name, step);
    }

    /**
     * Places the sprite so its pivot sits at a point of the parent.
     *
     * @param {number} x - Page pixels in the parent.
     * @param {number} y
     * @returns {Sprite}
     */
    moveTo(x, y) {
        const p = this.sheet.pivot(this.pivotName, this.flip);
        this.x = x;
        this.y = y;
        this.element.style.left = `${Math.round(x - p.x * this.scale)}px`;
        this.element.style.top = `${Math.round(y - p.y * this.scale)}px`;
        return this;
    }

    /**
     * Plays animations one after the other, dropping whatever played or was queued.
     *
     * @param {...string} names
     * @returns {Sprite}
     */
    play(...names) {
        this.animator.stop();
        return this.then(...names);
    }

    /**
     * Queues animations after the ones playing.
     *
     * @param {...string} names
     * @returns {Sprite}
     */
    then(...names) {
        for (const name of names) {
            this.animator.playAnimation(name);
        }
        return this;
    }

    /**
     * Stops on the last frame of an animation (a death pose).
     *
     * @param {string} name
     * @returns {Sprite}
     */
    hold(name) {
        this.animator.stop();
        if (!this.sheet.animations[name]) {
            return this;
        }
        this.animator.setFrame(this.sheet.lastFrame[name]);
        this.animation = name;
        this.step = this.sheet.animations[name].sequence.length - 1;
        this._placeChildren();
        return this;
    }

    /**
     * Stops where it is.
     *
     * @returns {Sprite}
     */
    stop() {
        this.animator.stop();
        return this;
    }

    /**
     * Speed of its animations (and of its children's).
     *
     * @param {number} rate
     * @returns {Sprite}
     */
    setRate(rate) {
        this.animator.setPlaybackRate(rate);
        for (const child of this.children.values()) {
            if (child.node instanceof Sprite) {
                child.node.setRate(rate);
            }
        }
        return this;
    }

    /**
     * Attaches a child: a Sprite (or any element) drawn with this sprite.
     * With follow, it is moved every frame to that point of this sprite's
     * current frame ("aura": the aura point of the hero's data, hidden in
     * animations without aura; "feet": the pivot point) and mirrored with it.
     * Without follow it stays where it was put. A child with the same name
     * replaces the old one.
     *
     * @param {string} name
     * @param {Sprite|HTMLElement} node
     * @param {object} [options]
     * @param {string} [options.follow] - "aura" or "feet".
     * @param {boolean} [options.behind] - Drawn behind this sprite (default: in front).
     * @returns {Sprite|HTMLElement} The child.
     */
    attach(name, node, options = {}) {
        this.detach(name);
        const el = node instanceof Sprite ? node.element : node;
        if (options.behind) {
            this.parent.insertBefore(el, this.element);
        }
        else if (el.parentNode !== this.parent) {
            this.parent.insertBefore(el, this.element.nextSibling);
        }
        this.children.set(name, { node, follow: options.follow || null });
        this._placeChildren();
        return node;
    }

    /**
     * Removes a child (and destroys it when it is a Sprite).
     *
     * @param {string} name
     */
    detach(name) {
        const child = this.children.get(name);
        if (!child) {
            return;
        }
        this.children.delete(name);
        if (child.node instanceof Sprite) {
            child.node.destroy();
        }
        else if (child.node.parentNode) {
            child.node.parentNode.removeChild(child.node);
        }
    }

    /** Removes the sprite, its children, and stops it. */
    destroy() {
        for (const name of [...this.children.keys()]) {
            this.detach(name);
        }
        this.animator.destroy();
        if (this.element.parentNode) {
            this.element.parentNode.removeChild(this.element);
        }
    }

    /** Called by the animator on every frame shown. */
    _frameChanged(name, step) {
        this.animation = name;
        this.step = step;
        if (this.children.size) {
            this._placeChildren();
        }
    }

    /** Moves the following children to their point of the current frame. */
    _placeChildren() {
        for (const { node, follow } of this.children.values()) {
            if (!follow) {
                continue;
            }
            const point = follow === 'aura' ? this.sheet.auraPoint(this.animation, this.step || 0) : this.sheet.pivot('feet');
            const el = node instanceof Sprite ? node.element : node;
            el.style.visibility = point ? '' : 'hidden';
            if (!point) {
                continue;
            }
            // the point is in frame pixels; the holder's corner is where frame (0, 0) is drawn
            const frameX = this.flip ? this.sheet.w - point.x : point.x;
            const x = parseFloat(this.element.style.left) + frameX * this.scale;
            const y = parseFloat(this.element.style.top) + point.y * this.scale;
            if (node instanceof Sprite) {
                node.moveTo(x, y);
            }
            else {
                el.style.left = `${Math.round(x)}px`;
                el.style.top = `${Math.round(y)}px`;
            }
        }
    }
}

if (typeof module !== 'undefined' && module.exports) {
    module.exports = { SpriteSheet, Sprite };
}
