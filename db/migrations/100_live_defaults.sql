-- =====================================================================
-- What a new stream starts with (Profile → Defaults): its Twitch
-- category (Just Chatting unless changed; empty for none), its tags
-- (none set: the channel's tags at the time) and a title and fixed
-- message the stream form offers to fill in with a click.
--
-- Tag suggestions for planned streams. Twitch tags are free text and
-- Twitch has no list of them to search, so the tags the channels live
-- in a category use now (in one language: category_id "509658:pt") are
-- counted and kept here for a day (most used first), next to the
-- streamer's own channel tags and past streams.
-- =====================================================================

ALTER TABLE users
    ADD COLUMN IF NOT EXISTS live_category_id   text DEFAULT '509658',
    ADD COLUMN IF NOT EXISTS live_category_name text DEFAULT 'Just Chatting',
    ADD COLUMN IF NOT EXISTS live_tags          text[] NOT NULL DEFAULT '{}',
    ADD COLUMN IF NOT EXISTS live_title         text,
    ADD COLUMN IF NOT EXISTS live_pin           text;

CREATE TABLE IF NOT EXISTS twitch_category_tags (
    category_id text PRIMARY KEY,
    tags        text[] NOT NULL DEFAULT '{}',
    checked_at  timestamptz NOT NULL DEFAULT now()
);
