/**
 * Fixed messages: the text a streamer gave a content to pin in chat while
 * it is live, or a planned stream to pin while none of its contents is.
 * The bot always posts the message; it pins and unpins it as
 * a moderator of the channel when it can, and otherwise with the
 * streamer's own permission (their Twitch connection).
 *
 * The site wakes it right after "Send to Twitch" and when a content
 * starts with the channel's category (pinNow), so the pin goes up at
 * once, even before Twitch shows the channel as live. Once a minute it
 * also brings every channel in line:
 *
 * - The live content (the latest started, if several) has a fixed
 *   message that is not pinned, and the channel is live: it is posted
 *   and pinned with no duration (Twitch keeps it until the stream ends).
 *   Whoever pins is checked first by reading the channel's pin, so
 *   nothing is posted that could not be pinned.
 * - A content whose message is pinned is no longer live, or its text was
 *   changed: the message is unpinned by id, with the permission that
 *   pinned it, so a pin a moderator put up since stays. An edited text is
 *   then pinned anew.
 * - A planned stream's message is wanted only while the channel is live
 *   and no content is, whether or not that content has a message; one
 *   pinned in an earlier live is forgotten and pinned anew.
 * - While the channel is offline, a pin of content still live stays (it
 *   was pinned as the streamer got ready); one of finished content is
 *   only forgotten, the stream's end having taken it away.
 *
 * When neither can pin, the reason is logged and the content is tried
 * again after RETRY_MS (at once when the site wakes it).
 */
export const PIN_SCOPE = 'moderator:manage:chat_messages';
export const RETRY_MS = 10 * 60_000;
const MESSAGE_MAX = 500;

export class Pins {
    /**
     * @param {{store: object, helix: import('./helix.js').Helix, botToken: () => Promise<?string>, botId: () => ?string,
     *          botScopes: () => string[], streamerToken: (userId: number) => Promise<?string>, now?: () => number}} deps
     */
    constructor({ store, helix, botToken, botId, botScopes, streamerToken, now = Date.now }) {
        this.store = store;
        this.helix = helix;
        this.botToken = botToken;
        this.botId = botId;
        this.botScopes = botScopes;
        this.streamerToken = streamerToken;
        this.now = now;
    }

    /**
     * @param {{userId: number, twitchId: string, login: string, scopes: string[]}} channel
     * @param {boolean} live whether the channel is live on Twitch
     * @param {boolean} woken the site asked for it now: pin even before Twitch shows the channel live, without waiting to retry
     */
    async sync(channel, live, woken = false) {
        const rows = await this.store.pinTargets(channel.userId);
        if (rows.length === 0) return;

        const active = live || woken;
        const wanted = rows.find((r) => r.status === 'live' && r.pinMessage) || null;

        for (const row of rows) {
            if (!row.pinnedMessageId) continue;

            if (row.lost) {
                await this.store.clearPin(row);
                row.pinnedMessageId = null;
                continue;
            }

            if (row === wanted && row.pinnedText === row.pinMessage) continue;

            if (active) await this.unpin(channel, row);
            await this.store.clearPin(row);
            row.pinnedMessageId = null;
        }

        if (wanted && !wanted.pinnedMessageId && (wanted.kind === 'stream' ? live : active)) await this.pin(channel, wanted, woken);
    }

    async pin(channel, row, woken) {
        if (!woken && row.pinTriedAt && this.now() - row.pinTriedAt < RETRY_MS) return;

        const refuse = async (reason) => {
            await this.store.pinTried(row);
            await this.store.log(channel.userId, 'warn', `The fixed message of ${this.name(row)} was not pinned: ${reason}`);
        };

        const pinner = await this.pinner(channel);
        if (pinner.reason) return refuse(pinner.reason);

        const text = String(row.pinMessage).replace(/\s+/g, ' ').trim().slice(0, MESSAGE_MAX);
        const sent = await this.helix.app('POST', 'chat/messages', {
            body: { broadcaster_id: channel.twitchId, sender_id: this.botId(), for_source_only: true, message: text },
        });
        const message = sent.status === 200 ? sent.data?.data?.[0] : null;

        if (!message?.is_sent || !message.message_id) {
            return refuse(`Twitch did not post it (${message?.drop_reason?.message || sent.data?.message || `status ${sent.status}`})`);
        }

        const pinned = await this.helix.user(pinner.token, 'PUT', 'chat/pins', {
            query: { broadcaster_id: channel.twitchId, moderator_id: pinner.moderator, message_id: message.message_id },
        });

        if (pinned.status !== 204 && pinned.status !== 409) return refuse(this.why(pinned.status, pinner.by));

        await this.store.setPin(row, message.message_id, row.pinMessage, pinner.by);
        await this.store.log(channel.userId, 'info', `Pinned the fixed message of ${this.name(row)}${pinner.by === 'streamer' ? ' with the streamer\'s permission' : ''}`);
    }

    /**
     * Who pins in this channel: the bot, as a moderator with the
     * permission, else the streamer. Each is tried by reading the pin.
     *
     * @returns {Promise<{by: 'bot'|'streamer', token: string, moderator: string}|{reason: string}>}
     */
    async pinner(channel) {
        const reasons = [];

        if (!this.botId()) return { reason: 'the bot\'s account is not connected' };

        if (!this.botScopes().includes(PIN_SCOPE)) {
            reasons.push('the bot\'s account must be connected again on the admin page to allow pinning');
        } else {
            const token = await this.botToken();
            const probe = token ? await this.probe(channel, token, this.botId()) : 0;
            if (probe === 200) return { by: 'bot', token, moderator: this.botId() };
            reasons.push(this.why(probe, 'bot'));
        }

        if (!(channel.scopes || []).includes(PIN_SCOPE)) {
            reasons.push('the streamer must sign in to StreamOrg again to allow pinning');
        } else {
            const token = await this.streamerToken(channel.userId);
            const probe = token ? await this.probe(channel, token, channel.twitchId) : 0;
            if (probe === 200) return { by: 'streamer', token, moderator: channel.twitchId };
            reasons.push(this.why(probe, 'streamer'));
        }

        return { reason: reasons.join('; ') };
    }

    async probe(channel, token, moderator) {
        const result = await this.helix.user(token, 'GET', 'chat/pins', { query: { broadcaster_id: channel.twitchId, moderator_id: moderator } });
        return result.status;
    }

    async unpin(channel, row) {
        const byStreamer = row.pinnedBy === 'streamer';
        const token = byStreamer ? await this.streamerToken(channel.userId) : await this.botToken();
        const moderator = byStreamer ? channel.twitchId : this.botId();
        if (!token || !moderator) return;

        const result = await this.helix.user(token, 'DELETE', 'chat/pins', {
            query: { broadcaster_id: channel.twitchId, moderator_id: moderator, message_id: row.pinnedMessageId },
        });

        if (result.status === 204) {
            await this.store.log(channel.userId, 'info', `Unpinned the fixed message of ${this.name(row)}`);
        } else if (result.status !== 404) {
            await this.store.log(channel.userId, 'warn', `The fixed message of ${this.name(row)} was not unpinned: ${this.why(result.status, row.pinnedBy)}`);
        }
    }

    /** How the activity log names a content or a planned stream. */
    name(row) {
        if (row.kind !== 'stream') return `"${row.title}"`;
        return row.title ? `the stream "${row.title}"` : 'the stream';
    }

    why(status, by) {
        const who = by === 'streamer' ? 'the streamer\'s connection' : 'the bot';
        return {
            0: `${who} has no valid token`,
            401: `Twitch did not accept ${who}'s token`,
            403: by === 'streamer' ? 'Twitch refused the streamer\'s permission' : 'the bot is not a moderator in this channel',
            429: 'Twitch asked to slow down',
        }[status] || `Twitch answered ${status} to ${who}`;
    }
}
