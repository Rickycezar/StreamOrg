-- =====================================================================
-- A message for the chat bot to post and pin while a content is live,
-- and to unpin when it is over: pin_message is the streamer's text; the
-- pin as it stands is pinned_message_id (the chat message the bot
-- posted), pinned_text (what it said, to re-pin after an edit) and
-- pinned_by (bot or streamer: whose permission pinned it, to unpin it
-- the same way); pin_tried_at spaces out retries when Twitch refuses.
--
-- The live log also notes when the live routine sent a content's title
-- and tags to Twitch on its own (the streamer had not sent them).
-- =====================================================================

ALTER TABLE streams ADD COLUMN IF NOT EXISTS pin_message text
    CHECK (pin_message IS NULL OR char_length(pin_message) BETWEEN 1 AND 500);
ALTER TABLE streams ADD COLUMN IF NOT EXISTS pinned_message_id text;
ALTER TABLE streams ADD COLUMN IF NOT EXISTS pinned_text text;
ALTER TABLE streams ADD COLUMN IF NOT EXISTS pinned_by text CHECK (pinned_by IN ('bot', 'streamer'));
ALTER TABLE streams ADD COLUMN IF NOT EXISTS pin_tried_at timestamptz;

CREATE INDEX IF NOT EXISTS streams_pinned_idx ON streams (user_id) WHERE pinned_message_id IS NOT NULL;

ALTER TABLE twitch_live_log DROP CONSTRAINT IF EXISTS twitch_live_log_kind_check;
ALTER TABLE twitch_live_log ADD CONSTRAINT twitch_live_log_kind_check
    CHECK (kind IN ('online', 'offline', 'category', 'started', 'finished', 'unscheduled', 'chatting', 'sent', 'send_failed'));
