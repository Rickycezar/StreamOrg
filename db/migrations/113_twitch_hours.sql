-- =====================================================================
-- Twitch by the hour: for each category StreamOrg's streamers use, how
-- many streams were live on Twitch, their viewers together and the
-- median viewers of a stream; in every language and in Portuguese (pt_).
-- No channel is stored. TwitchHours collects it and keeps 12 months.
--
-- One row holds a category's whole day (UTC) to stay small: each array is
-- read by position, [1] being 00:00 and [24] 23:00. Only positions that
-- were written exist, so read them as column[i] and never with unnest().
-- streams[i] NULL: not collected that hour; 0: collected, nobody live (the
-- other columns are then left out). pt_streams[i] NULL while streams[i]
-- is not: nobody live in Portuguese. Category 0 is all the collected
-- categories together.
--
-- twitch_hour_runs says when each hour was really collected.
-- twitch_connections.language is the channel's language on Twitch.
-- =====================================================================

CREATE TABLE twitch_category_hours (
    category_id bigint NOT NULL,
    day         date   NOT NULL,
    streams     int[],
    viewers     int[],
    median      real[],
    pt_streams  int[],
    pt_viewers  int[],
    pt_median   real[],
    PRIMARY KEY (category_id, day)
) WITH (fillfactor = 90);

CREATE TABLE twitch_hour_runs (
    hour         timestamptz PRIMARY KEY,
    collected_at timestamptz NOT NULL,
    seconds      integer     NOT NULL,
    categories   integer     NOT NULL,
    streams      integer     NOT NULL
);

ALTER TABLE twitch_connections ADD COLUMN IF NOT EXISTS language text;
