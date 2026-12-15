/**
 * Automatic shoutouts, as each streamer set them on the bot's Shoutouts
 * tab: the channels on their list are shouted out the first time they
 * chat in a live, and, when asked, anyone who raids. Which ones were
 * already given (once per live) is kept in the database by the bot.
 */

export class AutoShoutouts {
    constructor() {
        this.rules = new Map();
    }

    /** @param {Array<{userId: number, logins: string[], onRaid: boolean, twitchShoutout: boolean, message: string}>} rows the switched-on ones */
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
