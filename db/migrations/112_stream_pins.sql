-- =====================================================================
-- The pin of a planned stream's own fixed message, as the chat bot left
-- it: the same columns contents have (see 093_content_pin_message.sql),
-- plus pinned_at. A planned stream can hold several lives, and the end of
-- a live takes its pin away, so a pin older than the live on air is gone.
-- =====================================================================

ALTER TABLE planned_streams ADD COLUMN IF NOT EXISTS pinned_message_id text;
ALTER TABLE planned_streams ADD COLUMN IF NOT EXISTS pinned_text text;
ALTER TABLE planned_streams ADD COLUMN IF NOT EXISTS pinned_by text CHECK (pinned_by IN ('bot', 'streamer'));
ALTER TABLE planned_streams ADD COLUMN IF NOT EXISTS pinned_at timestamptz;
ALTER TABLE planned_streams ADD COLUMN IF NOT EXISTS pin_tried_at timestamptz;

CREATE INDEX IF NOT EXISTS planned_streams_pinned_idx ON planned_streams (user_id) WHERE pinned_message_id IS NOT NULL;
