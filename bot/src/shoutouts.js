/**
 * Automatic shoutouts, as each streamer set them on the bot's Shoutouts
 * tab: the channels on their list are shouted out when they chat in a
 * live, once per live, and, when asked, anyone who raids.
 *
 * A listed channel's shoutout waits for the stream (see ready): at least
 * minMinutes into it with at least minViewers watching, or maxMinutes in
 * whatever the count. Nothing is queued: it only ever answers that
 * channel's own chat message, so until the limits pass a message is just
 * a message. Raids skip the limits.
 *
 * Which channels were shouted out in each live (automatically, by a !sh
 * in chat, by a raid or by a /shoutout given on Twitch) is kept in the
 * database by the bot: any of them means the automatic one is done.
 */

export class AutoShoutouts {
    constructor() {
        this.rules = new Map();
    }

    /**
     * @param {Array<{userId: number, logins: string[], onRaid: boolean, twitchShoutout: boolean, waitTwitch: boolean,
     *          message: string, minMinutes: number, minViewers: number, maxMinutes: number}>} rows the switched-on ones
     */
    load(rows) {
        this.rules = new Map(rows.map((r) => [r.userId, { ...r, logins: new Set((r.logins || []).map((l) => String(l).toLowerCase())) }]));
    }

    /** The rule when someone on the streamer's list chats, or null. */
    forChat(userId, login) {
        const rule = this.rules.get(userId);
        return rule && rule.logins.has(String(login || '').toLowerCase()) ? rule : null;
    }

    /** The rule when someone raids the streamer: anyone when the streamer asked for raids, else those on the list. */
    forRaid(userId, login) {
        const rule = this.rules.get(userId);
        if (!rule) return null;
        return rule.onRaid || rule.logins.has(String(login || '').toLowerCase()) ? rule : null;
    }
}

/**
 * Whether a listed channel's shoutout may go now: enough minutes into the
 * live and enough viewers, or past the maximum wait. Without a known
 * start (not seen live yet) it waits.
 *
 * @param {{minMinutes: number, minViewers: number, maxMinutes: number}} rule
 * @param {?{startedAt: number, viewers: ?number}} live
 * @returns {{ok: boolean, minutes: ?number, viewers: ?number}}
 */
export function ready(rule, live, now = Date.now()) {
    if (!live || !Number.isFinite(live.startedAt)) return { ok: false, minutes: null, viewers: null };

    const minutes = Math.max(0, (now - live.startedAt) / 60_000);
    const viewers = live.viewers;
    const enoughTime = minutes >= (rule.minMinutes ?? 0);
    const enoughViewers = (rule.minViewers ?? 0) <= 0 || (viewers !== null && viewers >= rule.minViewers);
    const capped = minutes >= Math.max(rule.maxMinutes ?? 0, rule.minMinutes ?? 0);

    return { ok: (enoughTime && enoughViewers) || capped, minutes: Math.floor(minutes), viewers };
}
