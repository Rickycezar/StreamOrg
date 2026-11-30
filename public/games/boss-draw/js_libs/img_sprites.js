/**
 * SpriteAnimator
 *
 * Plays spritesheet animations in a DOM element: frame control, perfect
 * square scaling without anti-aliasing, method chaining, a queue of
 * animations and per-call event hooks.
 *
 * Every animator is driven by one shared EngineClock (engine/clock.js,
 * loaded first) instead of a loop of its own, so a crowd of sprites costs
 * one requestAnimationFrame callback per frame and no allocation. Part of
 * the sprite engine (see ENGINE.md).
 *
 * @author Henrique Cezar
 * @date July 20, 2026
 * @license MIT - Free to use, modify, and distribute for any purpose.
 */
class SpriteAnimator {
    /**
     * @param {HTMLElement|string} container - DOM element or selector where the sprite will be inserted.
     * @param {string} imageUrl - URL of the spritesheet image.
     * @param {object} defaultSize - Default size of each frame { w: width, h: height }.
     * @param {Array} frames - Array containing frame positions { x, y, w? (optional), h? (optional) }.
     * @param {number} scale - Integer number for scale multiplier. 1 (100%), 2 (400%), 3 (900%). Default is 1.
     * @param {object} [options]
     * @param {EngineClock} [options.clock] - Clock driving it (default: the shared ENGINE_CLOCK).
     */
    constructor(container, imageUrl, defaultSize, frames, scale = 1, options = {}) {
        this.scaleMultiplier = parseInt(scale, 10) || 1;
        this.container = typeof container === 'string' ? document.querySelector(container) : container;
        this.defaultSize = defaultSize;
        this.frames = frames;
        this.animations = {};
        this.clock = options.clock || ENGINE_CLOCK;

        this.queue = [];
        this.playbackRate = 1.0;
        /** The animation playing: { name, anim, step, elapsed, onFrame, onSequenceEnd }, or null. */
        this.current = null;
        /** Called on every frame an animation shows, whatever the call: (frameIndex, animationName, step). */
        this.onFrameChange = null;
        this._ticking = false;

        this.spriteElement = document.createElement('div');
        this.spriteElement.style.backgroundImage = `url('${imageUrl}')`;
        this.spriteElement.style.backgroundRepeat = 'no-repeat';
        this.spriteElement.style.display = 'inline-block';

        this.spriteElement.style.imageRendering = 'pixelated';
        this.spriteElement.style.transform = `scale(${this.scaleMultiplier})`;
        this.spriteElement.style.transformOrigin = 'top left';

        this.setFrame(0);
        this.container.appendChild(this.spriteElement);
    }

    /**
     * Updates the CSS of the element to display the correct frame.
     * @param {number} index - Index of the frame to be displayed.
     */
    setFrame(index) {
        const frame = this.frames[index];
        if (!frame) {
            return;
        }

        const width = frame.w || this.defaultSize.w;
        const height = frame.h || this.defaultSize.h;

        this.spriteElement.style.width = `${width}px`;
        this.spriteElement.style.height = `${height}px`;
        this.spriteElement.style.backgroundPosition = `-${frame.x}px -${frame.y}px`;
    }

    /**
     * Pre-programs a sequence of frames.
     * @param {string} name - Animation name.
     * @param {Array} sequence - Array of objects { frameIndex, duration }.
     * @param {boolean} loop - Whether the animation should repeat infinitely.
     */
    defineAnimation(name, sequence, loop = false) {
        this.animations[name] = { sequence, loop };
    }

    /**
     * Defines an animation from part of another one: a range of its frames
     * (`start` to `end`, both included), optionally played backwards and/or
     * looping. A channelling loop inside a longer spell, or an arrival made
     * from a disappearance played in reverse. Does nothing when `from` is
     * not defined.
     * @param {string} name - New animation name.
     * @param {string} from - Animation to take the frames from.
     * @param {object} [options]
     * @param {number} [options.start] - First step taken (default 0).
     * @param {number} [options.end] - Last step taken (default: the last).
     * @param {boolean} [options.reverse] - Play the range backwards.
     * @param {boolean} [options.loop] - Repeat it.
     * @returns {SpriteAnimator} The current instance.
     */
    defineSlice(name, from, options = {}) {
        const source = this.animations[from];
        if (!source || !source.sequence.length) {
            return this;
        }
        const last = source.sequence.length - 1;
        const start = Math.min(last, Math.max(0, options.start ?? 0));
        const end = Math.min(last, Math.max(start, options.end ?? last));
        const sequence = source.sequence.slice(start, end + 1);
        if (options.reverse) {
            sequence.reverse();
        }
        this.defineAnimation(name, sequence, !!options.loop);
        return this;
    }

    /**
     * Adjusts the speed multiplier of all animations dynamically.
     * @param {number} rate - Playback rate multiplier (e.g., 0.5 for half speed, 2.0 for double speed).
     * @returns {SpriteAnimator} The current instance.
     */
    setPlaybackRate(rate) {
        this.playbackRate = Math.max(0, rate);
        return this;
    }

    /**
     * Adds an animation to the playback queue. Returns the instance to allow method chaining.
     * It starts at once when nothing plays; after a non-looping animation it
     * starts when that one ends; after a looping one, at the end of its
     * current round.
     * @param {string} name - Animation name.
     * @param {object} [options] - Optional configuration for this specific animation call.
     * @param {Function} [options.onFrame] - Triggered on every frame change. Passes (frameIndex, animationName).
     * @param {Function} [options.onSequenceEnd] - Triggered when the sequence finishes naturally. Passes (animationName).
     * @returns {SpriteAnimator} The current instance.
     */
    playAnimation(name, options = {}) {
        this.queue.push({
            name: name,
            onFrame: options.onFrame || null,
            onSequenceEnd: options.onSequenceEnd || null
        });

        if (!this.current) {
            this._next();
        }
        return this;
    }

    /**
     * Instantly stops the current animation and clears the queue; the frame on screen stays.
     * @returns {SpriteAnimator} The current instance to allow chaining.
     */
    stop() {
        this.queue = [];
        this.current = null;
        this._setTicking(false);
        return this;
    }

    /**
     * Completely removes the sprite from the DOM and stops it.
     */
    destroy() {
        this.stop();
        if (this.spriteElement && this.spriteElement.parentNode) {
            this.spriteElement.parentNode.removeChild(this.spriteElement);
        }
    }

    /**
     * Advances the animation by the clock's elapsed time (called by the clock).
     * @param {number} ms - Time since the last update.
     */
    update(ms) {
        const current = this.current;
        if (!current) {
            return;
        }
        current.elapsed += ms * this.playbackRate;
        if (current.anim.loop && this.queue.length === 0) {
            // a long jump (back from a hidden tab) skips whole rounds of a loop at once
            const round = this._roundLength(current.anim);
            const left = round - this._doneInRound(current);
            if (current.elapsed > left + round) {
                current.elapsed = left + (current.elapsed - left) % round;
            }
        }
        while (this.current === current) {
            const duration = Math.max(1, current.anim.sequence[current.step].duration);
            if (current.elapsed < duration) {
                return;
            }
            current.elapsed -= duration;
            if (current.step + 1 < current.anim.sequence.length) {
                current.step++;
                this._show(current);
            }
            else if (current.anim.loop && this.queue.length === 0) {
                current.step = 0;
                this._show(current);
            }
            else {
                // finished naturally (a loop ends its round when something is queued)
                this.current = null;
                if (current.onSequenceEnd) {
                    current.onSequenceEnd(current.name);
                }
                if (!this.current) {
                    this._next();
                }
                return;
            }
        }
    }

    /** Length of one round of an animation, in ms (cached). */
    _roundLength(anim) {
        if (anim.round === undefined) {
            anim.round = anim.sequence.reduce((sum, step) => sum + Math.max(1, step.duration), 0);
        }
        return anim.round;
    }

    /** Time already played of the current round, up to the current frame. */
    _doneInRound(current) {
        let done = 0;
        for (let i = 0; i < current.step; i++) {
            done += Math.max(1, current.anim.sequence[i].duration);
        }
        return done;
    }

    /** Starts the next queued animation (skipping unknown names), or goes idle. */
    _next() {
        while (this.queue.length > 0) {
            const item = this.queue.shift();
            const anim = this.animations[item.name];
            if (!anim || !anim.sequence.length) {
                continue;
            }
            this.current = { name: item.name, anim, step: 0, elapsed: 0, onFrame: item.onFrame, onSequenceEnd: item.onSequenceEnd };
            this._show(this.current);
            this._setTicking(true);
            return;
        }
        this.current = null;
        this._setTicking(false);
    }

    /** Shows the current step's frame and tells onFrame. */
    _show(current) {
        const frameIndex = current.anim.sequence[current.step].frameIndex;
        this.setFrame(frameIndex);
        if (this.onFrameChange) {
            this.onFrameChange(frameIndex, current.name, current.step);
        }
        if (current.onFrame) {
            current.onFrame(frameIndex, current.name);
        }
    }

    /** Subscribes to the clock while something plays, and leaves it when idle. */
    _setTicking(on) {
        if (on && !this._ticking) {
            this.clock.add(this);
        }
        else if (!on && this._ticking) {
            this.clock.remove(this);
        }
        this._ticking = on;
    }
}

if (typeof module !== 'undefined' && module.exports) {
    module.exports = { SpriteAnimator };
}
