/**
 * Everything the bot reads from and writes to the StreamOrg database
 * (tables from 032_chat_bot.sql and 033_bot_chat_api_and_viewer_stats.sql,
 * the overlays' chat replies from 045_overlays.sql, and the giveaways,
 * schedule, outbox, channel events and follower lists of
 * 047_bot_giveaways_events.sql).
 * Tokens are decrypted on the way in and encrypted on the way out, exactly
 * as the PHP app stores them.
 */
import { refreshToken } from './twitch.js';

/** Recorded broadcasts (and their viewer statistics) are kept this long. */
export const STATS_RETENTION = '12 months';

/** Channel events are kept this long. */
export const EVENTS_RETENTION = '90 days';

/** A message the site asked the bot to post is dropped when nobody posted it within this. */
export const OUTBOX_TTL = '5 minutes';

export class Store {
    /** @param {import('pg').Pool} pool @param {ReturnType<import('./crypto.js').makeCrypto>} crypto */
    constructor(pool, crypto) {
        this.pool = pool;
        this.crypto = crypto;
    }

    /**
     * Whether the database is ready for this version of the bot: the
     * migration it needs has been applied by the site (or, without one
     * named, the bot tables exist).
     *
     * @param {?string} migration e.g. "034_bot_custom_commands_and_timers"
     */
    async ready(migration = null) {
        if (!migration) {
            const { rows } = await this.pool.query("SELECT to_regclass('bot_account') IS NOT NULL AS ready");
            return rows[0].ready;
        }

        const { rows } = await this.pool.query(
            `SELECT to_regclass('schema_migrations') IS NOT NULL
                    AND EXISTS (SELECT 1 FROM schema_migrations WHERE version = $1) AS ready`,
            [migration]
        ).catch(() => ({ rows: [{ ready: false }] }));
        return rows[0].ready;
    }

    /** The bot account with its tokens readable, or null when none is connected. */
    async account() {
        const { rows } = await this.pool.query(
            `SELECT is_enabled, command_prefix, twitch_user_id, twitch_login, access_token, refresh_token, conduit_id, scopes,
                    extract(epoch FROM expires_at) * 1000 AS expires_ms
               FROM bot_account WHERE id = 1`
        );
        const row = rows[0];
        if (!row) return null;

        return {
            enabled: row.is_enabled,
            prefix: row.command_prefix,
            userId: row.twitch_user_id,
            login: row.twitch_login ? String(row.twitch_login).toLowerCase() : null,
            accessToken: this.crypto.decrypt(row.access_token),
            refreshToken: this.crypto.decrypt(row.refresh_token),
            expiresAt: row.expires_ms === null ? 0 : Number(row.expires_ms),
            conduitId: row.conduit_id,
            scopes: String(row.scopes || '').split(' ').filter(Boolean),
        };
    }

    async saveConduit(conduitId) {
        await this.pool.query('UPDATE bot_account SET conduit_id = $1 WHERE id = 1', [conduitId]);
    }

    /** The Twitch app's client id and secret (Admin → API settings), or null when not configured. */
    async twitchApp() {
        const { rows } = await this.pool.query(
            "SELECT client_id, client_secret, is_enabled FROM api_settings WHERE provider = 'twitch'"
        );
        const row = rows[0];
        if (!row || !row.is_enabled) return null;

        const clientId = this.crypto.decrypt(row.client_id);
        const clientSecret = this.crypto.decrypt(row.client_secret);

        return clientId && clientSecret ? { clientId, clientSecret } : null;
    }

    async saveTokens(accessToken, refreshToken, expiresIn) {
        await this.pool.query(
            `UPDATE bot_account
                SET access_token = $1, refresh_token = $2, expires_at = now() + make_interval(secs => $3)
              WHERE id = 1`,
            [this.crypto.encrypt(accessToken), this.crypto.encrypt(refreshToken), expiresIn]
        );
    }

    /** Twitch refused the token for good: the account has to be connected again from the admin page. */
    async dropTokens() {
        await this.pool.query('UPDATE bot_account SET access_token = NULL, refresh_token = NULL, expires_at = NULL WHERE id = 1');
    }

    /** The bot's own status line for the admin page. */
    async report(state, detail, version, startedAt) {
        await this.pool.query(
            `UPDATE bot_account
                SET seen_at = now(), state = $1, state_detail = $2, version = $3, started_at = $4
              WHERE id = 1`,
            [state, detail, version, startedAt]
        );
    }

    /**
     * The channels to be in, with what the streamer's Twitch connection
     * allows and what the bot last found about its access.
     *
     * @returns {Promise<Array<{userId: number, login: string, twitchId: string, scopes: string[], access: string, checkedAt: number,
     *          locale: string, timezone: string}>>}
     */
    async channels() {
        const { rows } = await this.pool.query(
            `SELECT b.user_id, lower(t.twitch_login) AS login, t.twitch_user_id, t.scopes, b.access, u.locale, u.timezone,
                    coalesce(extract(epoch FROM b.access_checked_at) * 1000, 0) AS checked_ms
               FROM bot_channels b
               JOIN users u              ON u.id = b.user_id AND u.is_active
               JOIN twitch_connections t ON t.user_id = b.user_id
              WHERE b.is_enabled AND NOT b.is_blocked`
        );

        return rows.map((row) => ({
            userId: Number(row.user_id),
            login: row.login,
            twitchId: String(row.twitch_user_id),
            scopes: String(row.scopes || '').split(' ').filter(Boolean),
            access: row.access,
            checkedAt: Number(row.checked_ms),
            locale: row.locale || 'en',
            timezone: row.timezone || 'UTC',
        }));
    }

    /** What the bot found about reading a channel's chat: 'permission', 'moderator' or 'none'. */
    async setAccess(userId, access, subscriptionId, error = null) {
        await this.pool.query(
            `UPDATE bot_channels
                SET access = $2, chat_subscription_id = $3, access_checked_at = now(),
                    last_error = $4, joined_at = CASE WHEN $2 = 'none' THEN NULL ELSE coalesce(joined_at, now()) END
              WHERE user_id = $1`,
            [userId, access, subscriptionId, error]
        );
    }

    async setChattersOk(userId, ok) {
        await this.pool.query('UPDATE bot_channels SET chatters_ok = $2 WHERE user_id = $1 AND chatters_ok IS DISTINCT FROM $2', [userId, ok]);
    }

    /**
     * A streamer's own access token (for the chatter list), refreshed under
     * the same row lock the PHP app takes, so the two never spend one
     * refresh token twice. Unlike the app, the bot never deletes a
     * connection Twitch refused: it only stops using it.
     */
    async streamerToken(userId, refused = null, fetchImpl = fetch) {
        const read = async (client, lock) => (await client.query(
            `SELECT access_token, refresh_token, expires_at < now() + interval '2 minutes' AS expiring
               FROM twitch_connections WHERE user_id = $1 ${lock ? 'FOR UPDATE' : ''}`,
            [userId]
        )).rows[0];

        const row = await read(this.pool, false);
        if (!row) return null;

        const current = this.crypto.decrypt(row.access_token);
        if (!row.expiring && current !== refused) return current;

        const app = await this.twitchApp();
        if (!app) return null;

        const client = await this.pool.connect();

        try {
            await client.query('BEGIN');
            const locked = await read(client, true);

            if (!locked) {
                await client.query('ROLLBACK');
                return null;
            }

            const stored = this.crypto.decrypt(locked.access_token);

            if (!locked.expiring && stored !== refused) {
                await client.query('COMMIT');
                return stored;
            }

            const fresh = await refreshToken(app, this.crypto.decrypt(locked.refresh_token), fetchImpl);

            if (!fresh || fresh.invalid) {
                await client.query('ROLLBACK');
                return null;
            }

            await client.query(
                `UPDATE twitch_connections
                    SET access_token = $2, refresh_token = $3, expires_at = now() + make_interval(secs => $4)
                  WHERE user_id = $1`,
                [userId, this.crypto.encrypt(fresh.accessToken), this.crypto.encrypt(fresh.refreshToken), fresh.expiresIn]
            );
            await client.query('COMMIT');

            return fresh.accessToken;
        } catch (e) {
            await client.query('ROLLBACK').catch(() => {});
            throw e;
        } finally {
            client.release();
        }
    }

    /**
     * The token to clip with as a Twitch user: the permission they gave on
     * their clips page (refreshed when about to expire; dropped when Twitch
     * no longer accepts it), else their channel connection when it allows
     * clips. Null when they gave neither.
     *
     * @param {?string} refused a token Twitch just turned down: a fresh one is asked for
     */
    async clipToken(twitchUserId, refused = null, fetchImpl = fetch) {
        const read = async (client, lock) => (await client.query(
            `SELECT t.viewer_id, t.access_token, t.refresh_token, t.expires_at < now() + interval '2 minutes' AS expiring
               FROM viewer_twitch_tokens t JOIN viewers v ON v.id = t.viewer_id
              WHERE v.twitch_user_id = $1 ${lock ? 'FOR UPDATE OF t' : ''}`,
            [String(twitchUserId)]
        )).rows[0];

        const row = await read(this.pool, false);

        if (!row) {
            const { rows } = await this.pool.query(
                "SELECT user_id FROM twitch_connections WHERE twitch_user_id = $1 AND ' ' || coalesce(scopes, '') || ' ' LIKE '% clips:edit %'",
                [String(twitchUserId)]
            );

            return rows[0] ? this.streamerToken(Number(rows[0].user_id), refused, fetchImpl) : null;
        }

        const current = this.crypto.decrypt(row.access_token);
        if (!row.expiring && current !== refused) return current;

        const app = await this.twitchApp();
        if (!app) return null;

        const client = await this.pool.connect();

        try {
            await client.query('BEGIN');
            const locked = await read(client, true);

            if (!locked) {
                await client.query('ROLLBACK');
                return null;
            }

            const stored = this.crypto.decrypt(locked.access_token);

            if (!locked.expiring && stored !== refused) {
                await client.query('COMMIT');
                return stored;
            }

            const fresh = await refreshToken(app, this.crypto.decrypt(locked.refresh_token), fetchImpl);

            if (!fresh || fresh.invalid) {
                if (fresh?.invalid) await client.query('DELETE FROM viewer_twitch_tokens WHERE viewer_id = $1', [locked.viewer_id]);
                await client.query('COMMIT');
                return null;
            }

            await client.query(
                `UPDATE viewer_twitch_tokens
                    SET access_token = $2, refresh_token = $3, expires_at = now() + make_interval(secs => $4)
                  WHERE viewer_id = $1`,
                [locked.viewer_id, this.crypto.encrypt(fresh.accessToken), this.crypto.encrypt(fresh.refreshToken), fresh.expiresIn]
            );
            await client.query('COMMIT');

            return fresh.accessToken;
        } catch (e) {
            await client.query('ROLLBACK').catch(() => {});
            throw e;
        } finally {
            client.release();
        }
    }

    /** @returns {Promise<Map<number, Set<string>>>} per streamer, the logins kept from using !clip */
    /**
     * Each streamer's !clip settings: the clip's length, whether the bot's
     * account clips for viewers who have not allowed it, and whether they
     * also get the link to allow it.
     *
     * @returns {Promise<Map<number, {seconds: number, botFallback: boolean, sendLink: boolean}>>}
     */
    async clipSettings() {
        const { rows } = await this.pool.query('SELECT user_id, seconds, bot_fallback, send_link FROM bot_clip_settings');

        return new Map(rows.map((row) => [Number(row.user_id), { seconds: Number(row.seconds), botFallback: Boolean(row.bot_fallback), sendLink: row.send_link !== false }]));
    }

    async clipBlocked() {
        const { rows } = await this.pool.query('SELECT user_id, login FROM bot_clip_blocked');
        const out = new Map();

        for (const row of rows) {
            const id = Number(row.user_id);
            if (!out.has(id)) out.set(id, new Set());
            out.get(id).add(String(row.login).toLowerCase());
        }

        return out;
    }

    /** Notes a !clip attempt and how it went (the clip's id when one was made). */
    async recordClip(userId, twitchUserId, login, outcome, clipId = null) {
        await this.pool.query(
            'INSERT INTO viewer_clips (user_id, twitch_user_id, twitch_login, outcome, clip_id) VALUES ($1, $2, $3, $4, $5)',
            [userId, String(twitchUserId), String(login).toLowerCase(), outcome, clipId]
        );
    }

    /** @returns {Promise<Object<string, string>>} the viewers' clips page, by language */
    async clipPageUrls() {
        const { rows } = await this.pool.query("SELECT value FROM app_settings WHERE key = 'bot.clip_page_urls'");

        try {
            return rows[0] ? JSON.parse(rows[0].value) : {};
        } catch {
            return {};
        }
    }

    /** The StreamOrg content marked live for a user right now, if any. */
    async liveContent(userId) {
        const { rows } = await this.pool.query(
            `SELECT id FROM streams WHERE user_id = $1 AND status = 'live'
           ORDER BY actual_start DESC NULLS LAST, id DESC LIMIT 1`,
            [userId]
        );

        return rows[0] ? Number(rows[0].id) : null;
    }

    /**
     * What matters for a channel's fixed message, contents first: live
     * contents with a message to pin, any whose message the bot pinned
     * (the latest started first), then planned streams (pinStreams).
     */
    async pinTargets(userId) {
        const { rows } = await this.pool.query(
            `SELECT id, title, status, pin_message, pinned_message_id, pinned_text, pinned_by, pin_tried_at
               FROM streams
              WHERE user_id = $1 AND ((status = 'live' AND pin_message IS NOT NULL) OR pinned_message_id IS NOT NULL)
           ORDER BY actual_start DESC NULLS LAST, id DESC`,
            [userId]
        );

        return [...rows.map((r) => this.pinTarget('content', r)), ...(await this.pinStreams(userId)).map((r) => this.pinTarget('stream', r))];
    }

    /**
     * The planned stream on air, when it has a message to pin, and any
     * whose message the bot pinned. On air is the last one started that
     * is not over, or was not when the live began (a live running late),
     * else the one starting within half an hour (a live begun early). It
     * is "live" only while no content is; "lost" is a pin from before the
     * live on air, gone with the live it was made in.
     */
    async pinStreams(userId) {
        const { rows } = await this.pool.query(
            `WITH live AS (
                SELECT max(started_at) AS since FROM twitch_broadcasts WHERE user_id = $1 AND ended_at IS NULL
             ), current AS (
                SELECT p.id FROM planned_streams p, live
                 WHERE p.user_id = $1 AND p.starts_at <= now() + interval '30 minutes'
                   AND p.ends_at > least(now(), coalesce(live.since, now()))
              ORDER BY p.starts_at <= now() DESC, abs(extract(epoch FROM p.starts_at - now()))
                 LIMIT 1
             )
             SELECT p.id, p.title, p.pin_message, p.pinned_message_id, p.pinned_text, p.pinned_by, p.pin_tried_at,
                    CASE WHEN p.id = (SELECT id FROM current)
                          AND NOT EXISTS (SELECT 1 FROM streams WHERE user_id = $1 AND status = 'live')
                         THEN 'live' ELSE 'waiting' END AS status,
                    p.pinned_message_id IS NOT NULL AND coalesce(p.pinned_at < live.since, false) AS lost
               FROM planned_streams p, live
              WHERE p.user_id = $1
                AND ((p.id = (SELECT id FROM current) AND p.pin_message IS NOT NULL) OR p.pinned_message_id IS NOT NULL)
           ORDER BY p.starts_at DESC`,
            [userId]
        );

        return rows;
    }

    /** @param {'content'|'stream'} kind whether the row is of streams (contents) or planned_streams */
    pinTarget(kind, r) {
        return {
            kind,
            id: Number(r.id),
            title: r.title,
            status: r.status,
            pinMessage: r.pin_message,
            pinnedMessageId: r.pinned_message_id,
            pinnedText: r.pinned_text,
            pinnedBy: r.pinned_by,
            pinTriedAt: r.pin_tried_at ? new Date(r.pin_tried_at).getTime() : null,
            lost: r.lost === true,
        };
    }

    async setPin(target, messageId, text, by) {
        await this.pool.query(
            target.kind === 'stream'
                ? 'UPDATE planned_streams SET pinned_message_id = $2, pinned_text = $3, pinned_by = $4, pinned_at = now(), pin_tried_at = NULL WHERE id = $1'
                : 'UPDATE streams SET pinned_message_id = $2, pinned_text = $3, pinned_by = $4, pin_tried_at = NULL WHERE id = $1',
            [target.id, messageId, text, by]
        );
    }

    async clearPin(target) {
        await this.pool.query(
            target.kind === 'stream'
                ? 'UPDATE planned_streams SET pinned_message_id = NULL, pinned_text = NULL, pinned_by = NULL, pinned_at = NULL WHERE id = $1'
                : 'UPDATE streams SET pinned_message_id = NULL, pinned_text = NULL, pinned_by = NULL WHERE id = $1',
            [target.id]
        );
    }

    async pinTried(target) {
        await this.pool.query(`UPDATE ${target.kind === 'stream' ? 'planned_streams' : 'streams'} SET pin_tried_at = now() WHERE id = $1`, [target.id]);
    }

    /**
     * The broadcast a live stream belongs to, created on first sight, with
     * this sample's viewer count added in.
     *
     * @param {{id: string, started_at: string, title: string, viewer_count: number}} live Helix stream
     */
    async openBroadcast(userId, live) {
        const { rows } = await this.pool.query(
            `INSERT INTO twitch_broadcasts (user_id, twitch_stream_id, started_at, title, peak_viewers, viewer_samples, viewer_total)
             VALUES ($1, $2, $3, $4, $5::int, 1, $5::int)
             ON CONFLICT (user_id, twitch_stream_id) DO UPDATE
                SET last_seen_at = now(), ended_at = NULL, title = EXCLUDED.title,
                    peak_viewers = greatest(twitch_broadcasts.peak_viewers, EXCLUDED.peak_viewers),
                    viewer_samples = twitch_broadcasts.viewer_samples + 1,
                    viewer_total = twitch_broadcasts.viewer_total + EXCLUDED.viewer_total
             RETURNING id`,
            [userId, live.id, live.started_at, live.title || null, Number(live.viewer_count) || 0]
        );

        return Number(rows[0].id);
    }

    /** Ends every open broadcast except the ones still live. */
    async closeBroadcasts(liveIds) {
        await this.pool.query(
            'UPDATE twitch_broadcasts SET ended_at = last_seen_at WHERE ended_at IS NULL AND NOT (id = ANY($1::bigint[]))',
            [liveIds]
        );
    }

    /** Keeps viewers' current login and display name, writing only when they changed. */
    async rememberViewers(client, viewers) {
        if (!viewers.length) return;

        await client.query(
            `INSERT INTO chat_viewers (twitch_user_id, login, display_name)
             SELECT * FROM unnest($1::text[], $2::text[], $3::text[])
             ON CONFLICT (twitch_user_id) DO UPDATE
                SET login = EXCLUDED.login, display_name = EXCLUDED.display_name, updated_at = now()
              WHERE chat_viewers.login IS DISTINCT FROM EXCLUDED.login
                 OR chat_viewers.display_name IS DISTINCT FROM EXCLUDED.display_name`,
            [viewers.map((v) => v.id), viewers.map((v) => v.login), viewers.map((v) => v.name || null)]
        );
    }

    /**
     * Adds watch time and messages: one statement per batch, whatever its size.
     * With the live's minute, also marks who was in the chat's viewer list
     * (seconds above zero) and who chatted in that minute
     * (chat_viewer_timelines).
     *
     * @param {{broadcastId: number, userId: number, contentId: ?number, categoryId: string, categoryName: ?string}} at
     * @param {Array<{viewer: {id: string, login: string, name: ?string}, seconds: number, messages: number}>} rows
     * @param {?number} minute minutes since the live started
     */
    async addViewerStats(at, rows, minute = null) {
        if (!rows.length) return;

        const unique = new Map(rows.map((r) => [r.viewer.id, r.viewer]));
        const client = await this.pool.connect();

        try {
            await client.query('BEGIN');
            await this.rememberViewers(client, [...unique.values()]);
            await client.query(
                `INSERT INTO chat_viewer_stats
                     (broadcast_id, user_id, stream_id, category_id, category_name, viewer_id, watch_seconds, messages)
                 SELECT $1, $2, $3, $4, $5, v.id, v.seconds, v.messages
                   FROM unnest($6::text[], $7::int[], $8::int[]) AS v(id, seconds, messages)
                 ON CONFLICT (broadcast_id, viewer_id, stream_id, category_id) DO UPDATE
                    SET watch_seconds = chat_viewer_stats.watch_seconds + EXCLUDED.watch_seconds,
                        messages = chat_viewer_stats.messages + EXCLUDED.messages,
                        category_name = EXCLUDED.category_name,
                        last_seen_at = now()`,
                [
                    at.broadcastId, at.userId, at.contentId, at.categoryId || '', at.categoryName || null,
                    rows.map((r) => r.viewer.id), rows.map((r) => Math.round(r.seconds || 0)), rows.map((r) => r.messages || 0),
                ]
            );
            if (minute !== null) await this.addTimelines(client, at.broadcastId, minute, rows);
            await client.query('COMMIT');
        } catch (e) {
            await client.query('ROLLBACK').catch(() => {});
            throw e;
        } finally {
            client.release();
        }
    }

    /**
     * One minute of each viewer's timeline: sets their bit for the minute
     * when they were in the viewer list (the new value's length tells which
     * bit) and adds the minute and message count when they chatted.
     */
    async addTimelines(client, broadcastId, minute, rows) {
        await client.query(
            `INSERT INTO chat_viewer_timelines (broadcast_id, viewer_id, present, said)
             SELECT $1, v.id,
                    CASE WHEN v.here THEN (repeat('0', $2::int) || '1')::varbit ELSE B'' END,
                    CASE WHEN v.n > 0 THEN ARRAY[$2::int, v.n] ELSE '{}'::int[] END
               FROM unnest($3::text[], $4::bool[], $5::int[]) AS v(id, here, n)
             ON CONFLICT (broadcast_id, viewer_id) DO UPDATE
                SET present = CASE
                        WHEN length(EXCLUDED.present) = 0 THEN chat_viewer_timelines.present
                        WHEN length(EXCLUDED.present) > length(chat_viewer_timelines.present)
                            THEN chat_viewer_timelines.present || substring(EXCLUDED.present FROM length(chat_viewer_timelines.present) + 1)
                        ELSE set_bit(chat_viewer_timelines.present, length(EXCLUDED.present) - 1, 1) END,
                    said = chat_viewer_timelines.said || EXCLUDED.said`,
            [broadcastId, minute, rows.map((r) => r.viewer.id), rows.map((r) => (r.seconds || 0) > 0), rows.map((r) => r.messages || 0)]
        );
    }

    /**
     * One minute of a live (twitch_broadcast_minutes): Twitch's viewer
     * count, how many were in the chat's viewer list (null when it cannot be
     * read), messages, how many chatted, and the category. A second sample
     * in the same minute replaces the counts and adds its messages.
     */
    async addMinute(at, minute, { viewers, chatters, messages, talkers }) {
        await this.pool.query(
            `INSERT INTO twitch_broadcast_minutes (broadcast_id, minute, viewers, chatters, messages, talkers, category_id, category_name)
             VALUES ($1, $2, $3, $4, $5, $6, $7, $8)
             ON CONFLICT (broadcast_id, minute) DO UPDATE
                SET viewers = coalesce(EXCLUDED.viewers, twitch_broadcast_minutes.viewers),
                    chatters = coalesce(EXCLUDED.chatters, twitch_broadcast_minutes.chatters),
                    messages = twitch_broadcast_minutes.messages + EXCLUDED.messages,
                    talkers = greatest(twitch_broadcast_minutes.talkers, EXCLUDED.talkers),
                    category_id = EXCLUDED.category_id, category_name = EXCLUDED.category_name`,
            [at.broadcastId, minute, viewers ?? null, chatters ?? null, messages || 0, talkers || 0, at.categoryId || '', at.categoryName || null]
        );
    }

    /**
     * The overlays whose settings carry chat replies (custom alert,
     * shoutout, watch streak), switched on, oldest first, with the administrators'
     * overlay switches.
     */
    async overlayReplies() {
        const settings = await this.pool.query(
            "SELECT key, value FROM app_settings WHERE key IN ('overlay.enabled', 'overlay.types_off')"
        );
        const value = (key, fallback) => settings.rows.find((r) => r.key === key)?.value ?? fallback;
        const { rows } = await this.pool.query(
            `SELECT user_id, type, settings FROM overlays
              WHERE is_enabled AND type IN ('alert', 'shoutout', 'watch_streak')
              ORDER BY created_at, id`
        );

        return {
            enabled: value('overlay.enabled', '1') === '1',
            typesOff: String(value('overlay.types_off', '')).split(',').map((t) => t.trim()).filter(Boolean),
            rows: rows.map((row) => ({ userId: Number(row.user_id), type: row.type, settings: row.settings || {} })),
        };
    }

    /** Every command row: the defaults (userId null) and the streamers' own versions. */
    async commands() {
        const { rows } = await this.pool.query(
            'SELECT user_id, locale, code, trigger, aliases, response, messages, is_enabled, permission, cooldown_seconds FROM bot_commands'
        );

        return rows.map((row) => ({
            userId: row.user_id === null ? null : Number(row.user_id),
            locale: row.locale,
            messages: row.messages || {},
            code: row.code,
            trigger: row.trigger,
            aliases: row.aliases || [],
            response: row.response,
            enabled: row.is_enabled,
            permission: row.permission,
            cooldown: row.cooldown_seconds,
        }));
    }

    /** Every streamer's own commands. */
    async customCommands() {
        const { rows } = await this.pool.query(
            'SELECT user_id, trigger, aliases, response, is_enabled, permission, cooldown_seconds FROM bot_custom_commands WHERE is_enabled'
        );

        return rows.map((row) => ({
            userId: Number(row.user_id),
            code: 'custom',
            trigger: row.trigger,
            aliases: row.aliases || [],
            response: row.response,
            enabled: row.is_enabled,
            permission: row.permission,
            cooldown: row.cooldown_seconds,
        }));
    }

    /** Every enabled timed message, with when it was last posted. */
    async timers() {
        const { rows } = await this.pool.query(
            `SELECT id, user_id, message, interval_minutes, min_messages, at_start,
                    coalesce(extract(epoch FROM last_sent_at) * 1000, 0) AS last_ms
               FROM bot_timers WHERE is_enabled`
        );

        return rows.map((row) => ({
            id: Number(row.id),
            userId: Number(row.user_id),
            message: row.message,
            intervalMs: row.interval_minutes * 60_000,
            minMessages: row.min_messages,
            atStart: Boolean(row.at_start),
            lastSentAt: Number(row.last_ms),
        }));
    }

    async timerSent(id) {
        await this.pool.query('UPDATE bot_timers SET last_sent_at = now() WHERE id = $1', [id]);
    }

    async joined(userId) {
        await this.pool.query('UPDATE bot_channels SET joined_at = now(), last_error = NULL WHERE user_id = $1', [userId]);
    }

    async channelError(userId, message) {
        await this.pool.query('UPDATE bot_channels SET last_error = $2 WHERE user_id = $1', [userId, String(message).slice(0, 300)]);
    }

    async log(userId, level, message) {
        await this.pool.query(
            'INSERT INTO bot_log (user_id, level, message) VALUES ($1, $2, $3)',
            [userId, level, String(message).slice(0, 500)]
        );
    }

    /**
     * A streamer's giveaways the chat may hear about: open ones, and
     * planned ones that are not a surprise. Never direct gifts.
     *
     * With each, the games of its prizes as its public page lists them
     * (the ones still to win first; a custom prize by its name) and how
     * many prizes it has.
     *
     * @returns {Promise<Array<{id: number, title: string, status: string, keyword: ?string, entryMethod: string,
     *          startsAt: ?Date, endsAt: ?Date, publicCode: string, games: string[], prizeCount: number}>>}
     */
    async giveaways(userId) {
        const { rows } = await this.pool.query(
            `SELECT gw.id, gw.title, gw.status, gw.keyword, gw.entry_method, gw.starts_at, gw.ends_at, gw.public_code,
                    coalesce((SELECT array_agg(coalesce(gm.title, c.title) ORDER BY (w.id IS NOT NULL), p.position, p.id)
                                FROM giveaway_prizes p
                           LEFT JOIN game_keys k ON k.id = p.game_key_id
                           LEFT JOIN games gm ON gm.id = k.game_id
                           LEFT JOIN custom_prizes c ON c.id = p.custom_prize_id
                           LEFT JOIN giveaway_winners w ON w.id = p.winner_id AND w.cancelled_at IS NULL
                               WHERE p.giveaway_id = gw.id), '{}') AS games
               FROM giveaways gw
              WHERE gw.user_id = $1 AND NOT gw.is_direct
                AND (gw.status = 'open' OR (gw.status = 'planned' AND NOT gw.is_surprise))
           ORDER BY gw.status = 'open' DESC, gw.ends_at NULLS LAST, gw.id`,
            [userId]
        );

        return rows.map((row) => ({
            id: Number(row.id),
            title: row.title,
            status: row.status,
            keyword: row.keyword,
            entryMethod: row.entry_method,
            startsAt: row.starts_at,
            endsAt: row.ends_at,
            publicCode: row.public_code,
            games: Array.isArray(row.games) ? row.games : [],
            prizeCount: Array.isArray(row.games) ? row.games.length : 0,
        }));
    }

    /** @returns {Promise<boolean>} true when this viewer just entered, false when they already had */
    async enterGiveaway(giveawayId, viewer) {
        const { rowCount } = await this.pool.query(
            `INSERT INTO giveaway_entries (giveaway_id, twitch_user_id, twitch_login, display_name)
             VALUES ($1, $2, $3, $4) ON CONFLICT (giveaway_id, twitch_user_id) DO NOTHING`,
            [giveawayId, viewer.id, viewer.login, viewer.name || null]
        );

        return rowCount > 0;
    }

    /**
     * Planned (or live) content from the start of today, in the
     * streamer's timezone, for this many days: when, and its games in
     * order (or its Twitch category when it has none).
     *
     * @returns {Promise<Array<{title: string, games: string[], category: ?string, start: Date, status: string}>>}
     */
    async schedule(userId, timezone, days) {
        const { rows } = await this.pool.query(
            `SELECT s.title, s.scheduled_start, s.status, s.category_name,
                    coalesce(array_agg(g.title ORDER BY sg.play_order, g.title) FILTER (WHERE g.id IS NOT NULL), '{}') AS games
               FROM streams s
          LEFT JOIN stream_games sg ON sg.stream_id = s.id
          LEFT JOIN games g         ON g.id = sg.game_id
              WHERE s.user_id = $1 AND s.status IN ('planned', 'live') AND s.scheduled_start IS NOT NULL
                AND (s.scheduled_start AT TIME ZONE $2)::date >= (now() AT TIME ZONE $2)::date
                AND (s.scheduled_start AT TIME ZONE $2)::date < (now() AT TIME ZONE $2)::date + $3::int
           GROUP BY s.id
           ORDER BY s.scheduled_start, s.id
              LIMIT 60`,
            [userId, timezone, days]
        );

        return rows.map((row) => ({
            title: row.title,
            games: row.games || [],
            category: row.category_name || null,
            start: row.scheduled_start,
            status: row.status,
        }));
    }

    /** @returns {Promise<?{id: string, name: string}>} a viewer the bot has seen, by login */
    async viewerByLogin(login) {
        const { rows } = await this.pool.query(
            'SELECT twitch_user_id, coalesce(display_name, login) AS name FROM chat_viewers WHERE login = $1 LIMIT 1',
            [login]
        );

        return rows[0] ? { id: rows[0].twitch_user_id, name: rows[0].name } : null;
    }

    /** @returns {Promise<?{seconds: number, since: Date}>} a viewer's watch time in a channel */
    async watchtime(userId, viewerId) {
        const { rows } = await this.pool.query(
            `SELECT coalesce(sum(watch_seconds), 0) AS seconds, min(first_seen_at) AS since
               FROM chat_viewer_stats WHERE user_id = $1 AND viewer_id = $2`,
            [userId, viewerId]
        );

        return rows[0] && rows[0].since ? { seconds: Number(rows[0].seconds), since: rows[0].since } : null;
    }

    /**
     * @returns {Promise<Array<object>>} the switched-on automatic shoutouts (see AutoShoutouts.load); the
     * message is the chosen shoutout overlay's chat reply when one is chosen and still has one
     */
    async autoShoutouts() {
        const { rows } = await this.pool.query(
            `SELECT a.user_id, a.logins, a.on_raid, a.twitch_shoutout, a.wait_twitch, a.min_minutes, a.min_viewers, a.max_minutes,
                    coalesce(nullif(btrim(o.settings->>'bot_reply'), ''), a.message) AS message
               FROM bot_auto_shoutouts a
               LEFT JOIN overlays o ON o.id = a.message_overlay_id AND o.user_id = a.user_id
              WHERE a.is_enabled`
        );

        return rows.map((r) => ({
            userId: Number(r.user_id),
            logins: r.logins || [],
            onRaid: r.on_raid,
            twitchShoutout: r.twitch_shoutout,
            waitTwitch: r.wait_twitch,
            message: r.message,
            minMinutes: Number(r.min_minutes),
            minViewers: Number(r.min_viewers),
            maxMinutes: Number(r.max_minutes),
        }));
    }

    /**
     * Notes a shoutout given in a live, however it was given (auto, manual,
     * raid, twitch); the first one for a channel is the one kept.
     *
     * @returns {Promise<boolean>} true when this channel had no shoutout in this live yet
     */
    async noteShoutout(userId, broadcastId, login, source) {
        const { rowCount } = await this.pool.query(
            'INSERT INTO bot_auto_shoutout_log (user_id, broadcast_id, login, source) VALUES ($1, $2, $3, $4) ON CONFLICT DO NOTHING',
            [userId, String(broadcastId), String(login).toLowerCase(), source]
        );

        return rowCount === 1;
    }

    /** @returns {Promise<boolean>} whether this channel was already shouted out in this live, in any way */
    async shoutedOut(userId, broadcastId, login) {
        const { rowCount } = await this.pool.query(
            'SELECT 1 FROM bot_auto_shoutout_log WHERE user_id = $1 AND broadcast_id = $2 AND login = $3',
            [userId, String(broadcastId), String(login).toLowerCase()]
        );

        return rowCount > 0;
    }

    /**
     * How long a raid alert stays on screen: the longest time on screen of
     * the streamer's switched-on event overlays that show raids, or 0 when
     * none does.
     */
    async raidAlertSeconds(userId) {
        const { rows } = await this.pool.query(
            `SELECT max(coalesce((settings->>'show_seconds')::numeric, 6)) AS seconds
               FROM overlays
              WHERE user_id = $1 AND type = 'events' AND is_enabled AND coalesce(settings->>'show_raids', 'true') <> 'false'`,
            [userId]
        );

        return Number(rows[0]?.seconds) || 0;
    }

    /** Shows a shoutout on the streamer's shoutout overlays that are switched on (a signal each, as the site sends them). */
    async overlayShoutout(userId, login) {
        const { rows } = await this.pool.query(
            `INSERT INTO overlay_signals (overlay_id, kind, payload)
             SELECT id, 'event', jsonb_build_object('event', 'shoutout', 'user', $2::text) FROM overlays
              WHERE user_id = $1 AND type = 'shoutout' AND is_enabled
             RETURNING id, overlay_id`,
            [userId, String(login).toLowerCase()]
        );

        for (const row of rows) {
            await this.pool.query('SELECT pg_notify($1, $2)', ['streamorg_overlay', JSON.stringify({ overlay: Number(row.overlay_id), signal: Number(row.id) })]);
        }
    }

    /** @returns {Promise<?{login: string, name: string}>} a viewer with a public page turned on, by Twitch login */
    async publicProfile(login) {
        const { rows } = await this.pool.query(
            `SELECT twitch_login, coalesce(nullif(name, ''), display_name, twitch_login) AS name FROM viewers
              WHERE lower(twitch_login) = $1 AND public_profile ORDER BY last_login_at DESC NULLS LAST LIMIT 1`,
            [login]
        );

        return rows[0] ? { login: String(rows[0].twitch_login).toLowerCase(), name: rows[0].name } : null;
    }

    /** @returns {Promise<Object<string, string>>} the address of viewers' public pages, by language */
    async profilePageUrls() {
        const { rows } = await this.pool.query("SELECT value FROM app_settings WHERE key = 'bot.profile_page_urls'");

        try {
            return rows[0] ? JSON.parse(rows[0].value) : {};
        } catch {
            return {};
        }
    }

    /** @returns {Promise<Object<string, string>>} the page where viewers turn their public page on, by language */
    async profileSetupUrls() {
        const { rows } = await this.pool.query("SELECT value FROM app_settings WHERE key = 'bot.profile_setup_urls'");

        try {
            return rows[0] ? JSON.parse(rows[0].value) : {};
        } catch {
            return {};
        }
    }

    /** @returns {Promise<Object<string, string>>} the public prize page address per language, kept by the site */
    async prizePageUrls() {
        const { rows } = await this.pool.query("SELECT value FROM app_settings WHERE key = 'bot.prize_page_urls'");

        try {
            return rows[0] ? JSON.parse(rows[0].value) : {};
        } catch {
            return {};
        }
    }

    /** @returns {Promise<Array<{id: number, userId: number, message: string}>>} what the site asked to post, taken off the outbox */
    async takeOutbox() {
        const { rows } = await this.pool.query(
            `DELETE FROM bot_outbox RETURNING id, user_id, message, created_at > now() - interval '${OUTBOX_TTL}' AS fresh`
        );

        return rows.filter((row) => row.fresh).sort((a, b) => Number(a.id) - Number(b.id))
            .map((row) => ({ id: Number(row.id), userId: Number(row.user_id), message: row.message }));
    }

    /**
     * Something that happened in a channel (see channel_events).
     *
     * @param {{type: string, actorId?: ?string, actorLogin?: ?string, actorName?: ?string, amount?: ?number,
     *          tier?: ?string, message?: ?string, data?: object, at?: ?string}} event
     */
    async recordEvent(userId, event) {
        await this.pool.query(
            `INSERT INTO channel_events (user_id, at, type, actor_id, actor_login, actor_name, amount, tier, message, data)
             VALUES ($1, coalesce($2::timestamptz, now()), $3, $4, $5, $6, $7, $8, $9, $10)`,
            [
                userId, event.at || null, event.type, event.actorId || null, event.actorLogin || null, event.actorName || null,
                Number.isFinite(event.amount) ? Math.round(event.amount) : null, event.tier || null,
                event.message ? String(event.message).slice(0, 500) : null, JSON.stringify(event.data || {}),
            ]
        );
    }

    /**
     * Sends something only the bot sees (a follow) to the channel's enabled
     * events overlays, as a signal they read on their next check (and
     * announced, like StreamOrg's own signals).
     *
     * @param {{event: string, user: string}} payload
     */
    async signalEventOverlays(userId, payload) {
        const { rows } = await this.pool.query(
            `INSERT INTO overlay_signals (overlay_id, kind, payload)
             SELECT id, 'event', $2::jsonb FROM overlays WHERE user_id = $1 AND type = 'events' AND is_enabled
             RETURNING overlay_id, id`,
            [userId, JSON.stringify(payload)]
        );

        for (const row of rows) {
            await this.pool.query('SELECT pg_notify($1, $2)', ['streamorg_overlay', JSON.stringify({ overlay: Number(row.overlay_id), signal: Number(row.id) })]);
        }
    }

    /** A new follow also joins the follower list, once that list is being kept. */
    async rememberFollower(userId, follower) {
        await this.pool.query(
            `INSERT INTO channel_followers (user_id, follower_id, login, display_name, followed_at)
             SELECT $1, $2, $3, $4, $5 WHERE EXISTS (SELECT 1 FROM follower_tracking WHERE user_id = $1 AND follower_count IS NOT NULL)
             ON CONFLICT (user_id, follower_id) DO UPDATE SET login = EXCLUDED.login, display_name = EXCLUDED.display_name`,
            [userId, follower.id, follower.login, follower.name || null, follower.followedAt || null]
        );
    }

    /**
     * Channels whose follower list is due its daily look: switched on by
     * an administrator, while the unfollows setting is on.
     *
     * @returns {Promise<number[]>} user ids
     */
    async followersDue() {
        const { rows } = await this.pool.query(
            `SELECT f.user_id FROM follower_tracking f
              WHERE f.is_enabled
                AND EXISTS (SELECT 1 FROM app_settings s WHERE s.key = 'unfollows.enabled' AND s.value = '1')
                AND (f.checked_at IS NULL OR f.checked_at < now() - interval '23 hours')
           ORDER BY f.checked_at NULLS FIRST`
        );

        return rows.map((row) => Number(row.user_id));
    }

    /**
     * Compares a channel's follower list with the one kept from last
     * time: who is gone becomes an unfollow, who is new a follow (unless
     * the follow was already recorded as it happened). The first look
     * only keeps the list.
     *
     * @param {Array<{id: string, login: string, name: ?string, followedAt: ?string}>} followers
     * @returns {Promise<{first: boolean, gone: number, added: number}>}
     */
    async applyFollowers(userId, followers, total) {
        const client = await this.pool.connect();

        try {
            await client.query('BEGIN');

            const tracked = await client.query('SELECT follower_count FROM follower_tracking WHERE user_id = $1 FOR UPDATE', [userId]);
            const first = !tracked.rows[0] || tracked.rows[0].follower_count === null;
            const ids = followers.map((f) => f.id);
            let gone = 0;
            let added = 0;

            if (!first) {
                const removed = await client.query(
                    `DELETE FROM channel_followers WHERE user_id = $1 AND NOT (follower_id = ANY($2::text[]))
                     RETURNING follower_id, login, display_name, followed_at`,
                    [userId, ids]
                );

                for (const row of removed.rows) {
                    await client.query(
                        `INSERT INTO channel_events (user_id, type, actor_id, actor_login, actor_name, data)
                         VALUES ($1, 'unfollow', $2, $3, $4, $5)`,
                        [userId, row.follower_id, row.login, row.display_name, JSON.stringify({ followed_at: row.followed_at })]
                    );
                }

                gone = removed.rowCount;
            }

            const inserted = await client.query(
                `INSERT INTO channel_followers (user_id, follower_id, login, display_name, followed_at)
                 SELECT $1, f.id, f.login, f.name, f.followed_at
                   FROM unnest($2::text[], $3::text[], $4::text[], $5::timestamptz[]) AS f(id, login, name, followed_at)
                 ON CONFLICT (user_id, follower_id) DO UPDATE SET login = EXCLUDED.login, display_name = EXCLUDED.display_name
                 RETURNING follower_id, login, display_name, followed_at, (xmax = 0) AS fresh`,
                [userId, ids, followers.map((f) => f.login), followers.map((f) => f.name || null), followers.map((f) => f.followedAt || null)]
            );

            if (!first) {
                for (const row of inserted.rows.filter((r) => r.fresh)) {
                    const known = await client.query(
                        `SELECT 1 FROM channel_events WHERE user_id = $1 AND type = 'follow' AND actor_id = $2
                            AND at > now() - interval '3 days' LIMIT 1`,
                        [userId, row.follower_id]
                    );

                    if (known.rowCount === 0) {
                        await client.query(
                            `INSERT INTO channel_events (user_id, at, type, actor_id, actor_login, actor_name)
                             VALUES ($1, coalesce($2, now()), 'follow', $3, $4, $5)`,
                            [userId, row.followed_at, row.follower_id, row.login, row.display_name]
                        );
                        added++;
                    }
                }
            }

            await client.query(
                `INSERT INTO follower_tracking (user_id, checked_at, follower_count, last_error) VALUES ($1, now(), $2, NULL)
                 ON CONFLICT (user_id) DO UPDATE SET checked_at = now(), follower_count = $2, last_error = NULL`,
                [userId, total]
            );
            await client.query('COMMIT');

            return { first, gone, added };
        } catch (e) {
            await client.query('ROLLBACK').catch(() => {});
            throw e;
        } finally {
            client.release();
        }
    }

    /** The follower list could not be read: said on the admin page, tried again in a few hours. */
    async followersFailed(userId, reason) {
        await this.pool.query(
            "UPDATE follower_tracking SET last_error = $2, checked_at = now() - interval '18 hours' WHERE user_id = $1",
            [userId, String(reason).slice(0, 300)]
        );
    }

    /**
     * Activity is kept for two weeks, viewer statistics for STATS_RETENTION,
     * events for EVENTS_RETENTION except raids, kept like the statistics
     * so which raiders' people stay can be compared over months.
     */
    async prune() {
        await this.pool.query("DELETE FROM bot_log WHERE at < now() - interval '14 days'");
        await this.pool.query(`DELETE FROM channel_events WHERE at < now() - interval '${EVENTS_RETENTION}' AND type <> 'raid'`);
        await this.pool.query(`DELETE FROM channel_events WHERE at < now() - interval '${STATS_RETENTION}'`);
        await this.pool.query(`DELETE FROM twitch_broadcasts WHERE started_at < now() - interval '${STATS_RETENTION}'`);
        await this.pool.query(
            `DELETE FROM chat_viewers v
              WHERE v.updated_at < now() - interval '1 day'
                AND NOT EXISTS (SELECT 1 FROM chat_viewer_stats s WHERE s.viewer_id = v.twitch_user_id)`
        );
    }
}
