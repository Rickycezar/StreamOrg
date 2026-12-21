-- =====================================================================
-- Each live minute by minute, written by the chat bot's tracker once a
-- minute, for a stream's statistics (/stats/stream): what the minute-by-
-- minute view of a live needs and twitch_broadcasts / chat_viewer_stats
-- only keep as totals. Deleted with their live (12 months).
--
-- twitch_broadcast_minutes: per minute of a live (minutes since it
--   started), Twitch's viewer count at that minute (null when unknown),
--   how many people were in the chat's viewer list (null when the list
--   cannot be read), how many messages and how many people chatted, and
--   the category streamed.
-- chat_viewer_timelines: per live and viewer, the minutes they were in
--   the chat's viewer list (bit n set: there in minute n) and the minutes
--   they chatted in, with how many messages (said: minute, count, minute,
--   count…).
-- =====================================================================

CREATE TABLE twitch_broadcast_minutes (
    broadcast_id  bigint  NOT NULL REFERENCES twitch_broadcasts (id) ON DELETE CASCADE,
    minute        integer NOT NULL CHECK (minute >= 0),
    viewers       integer CHECK (viewers IS NULL OR viewers >= 0),
    chatters      integer CHECK (chatters IS NULL OR chatters >= 0),
    messages      integer NOT NULL DEFAULT 0 CHECK (messages >= 0),
    talkers       integer NOT NULL DEFAULT 0 CHECK (talkers >= 0),
    category_id   text    NOT NULL DEFAULT '',
    category_name text,
    PRIMARY KEY (broadcast_id, minute)
);

CREATE TABLE chat_viewer_timelines (
    broadcast_id bigint     NOT NULL REFERENCES twitch_broadcasts (id) ON DELETE CASCADE,
    viewer_id    text       NOT NULL REFERENCES chat_viewers (twitch_user_id) ON DELETE CASCADE,
    present      varbit     NOT NULL DEFAULT B'',
    said         integer[]  NOT NULL DEFAULT '{}',
    PRIMARY KEY (broadcast_id, viewer_id)
);
