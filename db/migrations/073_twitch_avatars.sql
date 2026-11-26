-- =====================================================================
-- Chatters' Twitch profile pictures, for overlays that show avatars (the
-- chat widget's option): kept a day, so a busy chat asks Twitch once a
-- day per chatter at most.
--
-- twitch_avatars   one row per Twitch account: its picture's address
--                  (null when the account has none or no longer exists)
--                  and when it was asked.
-- =====================================================================

CREATE TABLE twitch_avatars (
    twitch_user_id text        PRIMARY KEY CHECK (twitch_user_id ~ '^[0-9]{1,20}$'),
    url            text,
    fetched_at     timestamptz NOT NULL DEFAULT now()
);

CREATE INDEX twitch_avatars_fetched ON twitch_avatars (fetched_at);
