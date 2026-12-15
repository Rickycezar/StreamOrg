-- =====================================================================
-- Moderators a streamer lets into their channel statistics. Access is
-- by Twitch account (the moderator signs in as a viewer with Twitch) and
-- only to that one channel; the streamer adds and removes them. The
-- channel's Twitch account at the time is kept, so access ends if the
-- streamer connects a different Twitch channel.
-- =====================================================================

CREATE TABLE stats_access (
    user_id        bigint      NOT NULL REFERENCES users(id) ON DELETE CASCADE,
    channel_twitch_id text     NOT NULL,
    twitch_user_id text        NOT NULL,
    twitch_login   text        NOT NULL,
    display_name   text,
    granted_at     timestamptz NOT NULL DEFAULT now(),
    PRIMARY KEY (user_id, twitch_user_id)
);

CREATE INDEX stats_access_viewer ON stats_access (twitch_user_id);
