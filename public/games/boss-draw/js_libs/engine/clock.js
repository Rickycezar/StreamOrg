/**
 * EngineClock
 *
 * One requestAnimationFrame loop for everything that moves: each subscriber
 * (an object with update(ms)) gets the time elapsed since the last frame.
 * Hundreds of sprites share this one loop instead of running one each, and
 * nothing is allocated per frame.
 *
 * Time keeps running while the page is hidden (browsers stop drawing hidden
 * tabs): the first frame back advances by the whole gap, so everything shows
 * the state it would have reached, as if it had been watched all along,
 * instead of pausing or replaying what was missed. maxStep can cap a frame's
 * step for pages that prefer to pause.
 *
 * Without requestAnimationFrame (Node tests), or with { auto: false }, the
 * clock only moves when advance(ms) is called.
 *
 * Part of the sprite engine (see ENGINE.md).
 *
 * @author Henrique Cezar
 * @license MIT
 */
class EngineClock {
    /**
     * @param {object} [options]
     * @param {boolean} [options.auto] - Drive itself with requestAnimationFrame (default: when available).
     * @param {number} [options.maxStep] - Longest time one frame may advance, in ms (default: no limit).
     */
    constructor(options = {}) {
        this.subscribers = new Set();
        this.auto = options.auto !== false && typeof requestAnimationFrame !== 'undefined';
        this.maxStep = options.maxStep || Infinity;
        this.time = 0;
        this._raf = null;
        this._last = null;
        this._frame = this._frame.bind(this);
        /** Reused each frame: the subscribers of this tick (no array made per frame). */
        this._tick = [];
    }

    /**
     * Starts calling a subscriber's update(ms) every frame.
     *
     * @param {{update: function(number): void}} subscriber
     */
    add(subscriber) {
        this.subscribers.add(subscriber);
        if (this.auto && this._raf === null) {
            this._raf = requestAnimationFrame(this._frame);
        }
    }

    /**
     * Stops calling a subscriber (safe to call from inside its update).
     *
     * @param {object} subscriber
     */
    remove(subscriber) {
        this.subscribers.delete(subscriber);
    }

    /**
     * Moves time forward by hand (tests, or a page that drives its own loop).
     *
     * @param {number} ms
     */
    advance(ms) {
        this.time += ms;
        const tick = this._tick;
        tick.length = 0;
        for (const subscriber of this.subscribers) {
            tick.push(subscriber);
        }
        for (const subscriber of tick) {
            if (!this.subscribers.has(subscriber)) {
                continue;
            }
            // one broken subscriber must not stop everything else (or the clock)
            try {
                subscriber.update(ms);
            } catch (e) {
                if (typeof console !== 'undefined') {
                    console.error(e);
                }
            }
        }
        tick.length = 0;
    }

    /**
     * One animation frame: advances by the time since the last one, and
     * sleeps when nobody is subscribed.
     *
     * @param {number} now - requestAnimationFrame's timestamp.
     */
    _frame(now) {
        if (!this.subscribers.size) {
            this._raf = null;
            this._last = null;
            return;
        }
        const ms = this._last === null ? 0 : Math.min(this.maxStep, Math.max(0, now - this._last));
        this._last = now;
        // the next frame is booked first, so the loop goes on whatever this one does
        this._raf = requestAnimationFrame(this._frame);
        if (ms > 0) {
            this.advance(ms);
        }
    }
}

/** The clock every sprite uses unless given another. */
const ENGINE_CLOCK = new EngineClock();

if (typeof module !== 'undefined' && module.exports) {
    module.exports = { EngineClock, ENGINE_CLOCK };
}
