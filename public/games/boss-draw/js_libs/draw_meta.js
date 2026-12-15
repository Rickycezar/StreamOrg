/**
 * BossDraw identity
 *
 * The game's name, version and the StreamOrg integration contract it
 * follows (STREAMORG_INTEGRATION.md). The version is raised on every build
 * handed over to StreamOrg; tools/export_streamorg.mjs copies it into the
 * package's manifest.json.
 *
 * @author Henrique Cezar
 * @license MIT
 */

/**
 * Game identity, and the options a streamer picks per draw (declared in the
 * manifest so StreamOrg can offer them; labels are the texts option.<key>).
 */
const DRAW_GAME = {
    name: 'boss-draw',
    version: '1.6.1',
    contract: 1,
    options: [
        { key: 'hearts', type: 'int', min: 1, max: 5, step: 1, default: 2, group: 'battle' },
        { key: 'showdown', type: 'bool', default: false, group: 'draw' },
        { key: 'showdown_seconds', type: 'int', min: 10, max: 300, step: 5, default: 60, group: 'draw' },
        { key: 'entry_from', type: 'select', choices: ['everyone', 'subs', 'subs_vips'], default: 'everyone', group: 'rules' },
        { key: 'sub_bonus', type: 'select', choices: ['none', 'flat', 'tier'], default: 'none', group: 'rules' },
        { key: 'sub_bonus_hearts', type: 'int', min: 1, max: 3, step: 1, default: 1, group: 'rules' },
        { key: 'extra_regen', type: 'bool', default: false, group: 'rules' },
        { key: 'list_duplicates', type: 'select', choices: ['ignore', 'hearts'], default: 'ignore', group: 'rules' },
        { key: 'list_min_hearts', type: 'int', min: 1, max: 20, step: 1, default: 1, group: 'rules' },
        { key: 'list_max_hearts', type: 'int', min: 1, max: 20, step: 1, default: 5, group: 'rules' },
        { key: 'boss_custom', type: 'bool', default: false, group: 'battle' },
        { key: 'boss_name', type: 'text', maxLength: 40, default: '', group: 'battle' },
        { key: 'scene', type: 'select', choices: ['royal', 'volcano', 'graveyard', 'dungeon', 'swamp', 'random'], default: 'random', group: 'battle' }
    ],
    /**
     * Looks a player's StreamOrg profile can choose (cosmetic only; heroes
     * per side come from the sprite data). defaultHero is what a player
     * wears on a side their profile leaves out (or when StreamOrg answered
     * without their profile); the first finale is everyone's default.
     */
    cosmetics: {
        defaultHero: 'adventurer',
        effects: ['sparkles'],
        finales: ['classic', 'sword', 'holy', 'pact', 'gifts'],
        /**
         * Battle scenes as a cosmetic of StreamOrg's profile pages (not of the
         * battle, where the streamer picks the scene): a backdrop of each scene
         * without characters (imagens/scenes/<id>.png, 1280×720, drawn by
         * tools/render_scene_backdrops.cjs) and, per side, where a hero stands
         * well in a square card: its feet (x, y) and the square [x, y, size]
         * to cut around it, in backdrop pixels, heroes drawn at 3×.
         */
        scenes: {
            royal: { melee: { x: 330, y: 400, crop: [170, 138, 320] }, ranged: { x: 930, y: 400, crop: [770, 138, 320] } },
            volcano: { melee: { x: 400, y: 410, crop: [240, 148, 320] }, ranged: { x: 860, y: 410, crop: [700, 148, 320] } },
            graveyard: { melee: { x: 370, y: 400, crop: [210, 138, 320] }, ranged: { x: 700, y: 400, crop: [540, 138, 320] } },
            dungeon: { melee: { x: 450, y: 410, crop: [290, 148, 320] }, ranged: { x: 780, y: 410, crop: [620, 148, 320] } },
            swamp: { melee: { x: 420, y: 410, crop: [260, 148, 320] }, ranged: { x: 900, y: 410, crop: [740, 148, 320] } }
        }, 
        /**
         * What every viewer has without being granted it (published as
         * `free: true` on those catalog items); everything else, and
         * anything added from now on, StreamOrg grants. Everyone starts as
         * the default hero and picks any free one in their profile.
         */
        free: {
            heroes: ['adventurer', 'dwarf', 'shadow_blade', 'elven_druid', 'archaeologist', 'battle_mage', 'elven_druid_of_the_raven',
                'adventurer_female'],
            effects: [],
            finales: ['classic'],
            scenes: ['royal', 'volcano', 'graveyard', 'dungeon', 'swamp']
        },
        /**
         * Which sides and heroes a finale may be used with (both fields
         * optional: no `sides` = both, no `heroes` = any hero). Published in
         * the manifest; StreamOrg only offers a finale where it fits, and the
         * game plays the default finale where it does not.
         */
        finaleRules: { holy: { heroes: ['healer'] }, gifts: { heroes: ['santa'] } },
        /**
         * Heroes with a finale of their own: they always play it, whatever
         * finale the profile chose, and no other finale can be used with
         * them (published as `finale` on those heroes in the manifest).
         */
        heroFinales: { healer: 'holy', santa: 'gifts' },
        /**
         * How each added effect looks, drawn by the game (DRAW_EFFECTS) and
         * published in the manifest for StreamOrg's previews: an animation
         * of the sprite data's effects (fx), drawn at `scale` while the hero
         * is at `heroScale`, one copy per placement (x, y from the hero's
         * feet in game pixels at heroScale, and a start delay), with a CSS
         * filter and a twinkle (keyframes over `ms`, looping).
         * Optional `fit` ({ to: 'body', cover }): one copy sized to each hero
         * instead: its drawn content (`content`, the frame box [x, y, w, h])
         * is scaled to cover the hero's idle box `cover` times and centred on
         * it; the placements then only give the copies and their delays, and
         * `scale` with the placements' x, y is the fixed fallback.
         */
        effectLooks: {
            sparkles: {
                fx: 'sparkle',
                scale: 3,
                heroScale: 3,
                fit: { to: 'body', cover: 1.2 },
                placements: [{ x: 0, y: -32, delayMs: 0 }],
                filter: 'sepia(1) saturate(7) hue-rotate(-14deg) brightness(1.3) drop-shadow(0 0 2px rgba(255, 210, 70, .9))',
                twinkle: {
                    ms: 1800,
                    easing: 'ease-in-out',
                    keyframes: [
                        { offset: 0, opacity: 0.75, transform: 'scale(.97)' },
                        { offset: 0.5, opacity: 1, transform: 'scale(1.03)' },
                        { offset: 1, opacity: 0.75, transform: 'scale(.97)' }
                    ]
                }
            }
        }
    }
};

/**
 * An option's value checked against its declaration: the default when
 * missing or invalid.
 *
 * @param {object} option - Declaration from DRAW_GAME.options.
 * @param {*} value - Value to check (untrusted).
 * @returns {*}
 */
function drawOptionValue(option, value) {
    switch (option.type) {
        case 'bool':
            return typeof value === 'boolean' ? value : option.default;
        case 'int':
        case 'number': {
            const ok = typeof value === 'number' && Number.isFinite(value) && (option.type === 'number' || Number.isInteger(value))
                && (option.min === undefined || value >= option.min) && (option.max === undefined || value <= option.max);
            return ok ? value : option.default;
        }
        case 'select':
            return option.choices.includes(value) ? value : option.default;
        case 'text':
            return typeof value === 'string' && value.length <= (option.maxLength || 120) ? value : option.default;
        default:
            return option.default;
    }
}

if (typeof module !== 'undefined' && module.exports) {
    module.exports = { DRAW_GAME, drawOptionValue };
}
