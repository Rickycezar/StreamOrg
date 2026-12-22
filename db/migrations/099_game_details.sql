-- =====================================================================
-- What a streamer needs to present a game on stream: every developer
-- and publisher (games keep linking their first one of each, as before)
-- and, for Steam games, the latest official news post (Steam's community
-- announcements): its title, address, date and the start of its text.
-- The news is read when the game is added and again, at most twice a
-- day, when someone opens the game's details; news_checked_at says when.
-- The synopsis is the description games already have. Prices are never
-- stored: they are asked of Steam when the streamer wants them.
-- =====================================================================

ALTER TABLE games
    ADD COLUMN IF NOT EXISTS developers      text[] NOT NULL DEFAULT '{}',
    ADD COLUMN IF NOT EXISTS publishers      text[] NOT NULL DEFAULT '{}',
    ADD COLUMN IF NOT EXISTS news            jsonb,
    ADD COLUMN IF NOT EXISTS news_checked_at timestamptz;
