/**
 * !clip, made as whoever typed it: with their own Twitch permission (a
 * viewer's, given on their StreamOrg clips page, or a streamer's channel
 * connection), so Twitch credits them as the clip's author. The words
 * after the command become the clip's title (Twitch takes the stream's
 * title when there are none, or when it refuses the one given). The
 * streamer picks the length (5 to 60 seconds; Twitch's default is 30).
 * A streamer can let the bot's own account clip for a viewer who has not
 * allowed it; Twitch then credits the bot.
 *
 * Twitch answers at once with the clip's id, then needs about 15 seconds
 * to finish it: the clip is only real once Twitch lists it. Every way
 * Twitch says no is told apart, so the chat hears why.
 */

export const TITLE_MAX = 100;

export const SECONDS_MIN = 5;
export const SECONDS_MAX = 60;
export const SECONDS_DEFAULT = 30;

/** How long to wait before each check that the clip exists (Twitch: about 15 seconds). */
export const CLIP_CHECKS = [8000, 5000, 5000, 7000];

const sleep = (ms) => new Promise((resolve) => setTimeout(resolve, ms));

/** The clip's title from "!clip what happened": the rest of the message, tidied, or '' for none. */
export function clipTitle(text) {
    const rest = String(text || '').trim().split(/\s+/).slice(1).join(' ');

    return [...rest.replace(/[\u0000-\u001f\u007f]/g, '').trim()].slice(0, TITLE_MAX).join('');
}

/**
 * Creates a clip of the channel's live with the caller's token.
 *
 * @param {{helix: object, token: (refused: ?string) => Promise<?string>, broadcasterId: string, title: string,
 *          seconds?: number, checks?: number[], wait?: (ms: number) => Promise<void>}} options
 * @returns {Promise<{outcome: 'made'|'permission'|'offline'|'blocked'|'busy'|'failed', clipId: ?string, url: ?string}>}
 */
export async function makeClip({ helix, token, broadcasterId, title, seconds = SECONDS_DEFAULT, checks = CLIP_CHECKS, wait = sleep }) {
    const duration = Math.min(SECONDS_MAX, Math.max(SECONDS_MIN, Math.round(Number(seconds) || SECONDS_DEFAULT)));
    let current = await token(null).catch(() => null);
    if (!current) return { outcome: 'permission', clipId: null, url: null };

    const create = (withTitle) => helix.user(current, 'POST', 'clips', {
        query: { broadcaster_id: broadcasterId, duration, ...(withTitle && title ? { title } : {}) },
    });

    let result = await create(true);

    if (result.status === 401) {
        current = await token(current).catch(() => null);
        if (!current) return { outcome: 'permission', clipId: null, url: null };
        result = await create(true);
        if (result.status === 401) return { outcome: 'permission', clipId: null, url: null };
    }

    if (result.status === 400 && title) result = await create(false);

    const id = result.data?.data?.[0]?.id;

    if (result.status !== 202 && result.status !== 200 || !id) {
        return { outcome: refusal(result), clipId: null, url: null };
    }

    for (const ms of checks) {
        await wait(ms);
        const found = await helix.app('GET', 'clips', { query: { id } });
        const clip = found.data?.data?.[0];
        if (found.status === 200 && clip) return { outcome: 'made', clipId: id, url: clip.url || `https://clips.twitch.tv/${id}` };
    }

    return { outcome: 'failed', clipId: id, url: null };
}

/** What a refused clip means for the chat. */
function refusal({ status, data }) {
    const message = String(data?.message || '').toLowerCase();

    if (status === 404 || /offline|not live|live stream/.test(message)) return 'offline';
    if (status === 403) return 'blocked';
    if (status === 429) return 'busy';
    if (status === 401) return 'permission';

    return 'failed';
}
