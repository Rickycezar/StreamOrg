-- =====================================================================
-- Automatic shoutouts wait for the stream: a minimum time into it and a
-- minimum number of viewers, or a maximum time after which the viewer
-- count no longer matters. wait_twitch makes an automatic shoutout wait
-- until Twitch accepts its /shoutout before showing anything.
--
-- The log now notes how each channel was shouted out in a broadcast
-- (automatic, a !sh typed in chat, a raid, or a /shoutout given on
-- Twitch), since any of them means the automatic one is already given.
-- =====================================================================

ALTER TABLE bot_auto_shoutouts ADD COLUMN IF NOT EXISTS min_minutes smallint NOT NULL DEFAULT 30 CHECK (min_minutes BETWEEN 0 AND 240);
ALTER TABLE bot_auto_shoutouts ADD COLUMN IF NOT EXISTS min_viewers integer NOT NULL DEFAULT 10 CHECK (min_viewers BETWEEN 0 AND 100000);
ALTER TABLE bot_auto_shoutouts ADD COLUMN IF NOT EXISTS max_minutes smallint NOT NULL DEFAULT 60 CHECK (max_minutes BETWEEN 0 AND 480);
ALTER TABLE bot_auto_shoutouts ADD COLUMN IF NOT EXISTS wait_twitch boolean NOT NULL DEFAULT false;
ALTER TABLE bot_auto_shoutouts DROP CONSTRAINT IF EXISTS bot_auto_shoutouts_wait_order;
ALTER TABLE bot_auto_shoutouts ADD CONSTRAINT bot_auto_shoutouts_wait_order CHECK (max_minutes >= min_minutes);

ALTER TABLE bot_auto_shoutout_log ADD COLUMN IF NOT EXISTS source text NOT NULL DEFAULT 'auto'
    CHECK (source IN ('auto', 'manual', 'raid', 'twitch'));
