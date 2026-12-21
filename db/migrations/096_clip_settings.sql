-- =====================================================================
-- !clip settings per streamer: how many seconds a clip lasts (Twitch
-- takes 5 to 60, 30 by default) and whether the bot's own account clips
-- for a viewer who has not allowed clips on their clips page.
-- =====================================================================

CREATE TABLE IF NOT EXISTS bot_clip_settings (
    user_id      bigint PRIMARY KEY REFERENCES users(id) ON DELETE CASCADE,
    seconds      smallint NOT NULL DEFAULT 30 CHECK (seconds BETWEEN 5 AND 60),
    bot_fallback boolean NOT NULL DEFAULT false,
    updated_at   timestamptz NOT NULL DEFAULT now()
);
