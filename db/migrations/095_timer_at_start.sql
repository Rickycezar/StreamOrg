-- =====================================================================
-- A timed message can post its first message as soon as the stream
-- starts, instead of waiting its interval and its chat messages first.
-- =====================================================================

ALTER TABLE bot_timers ADD COLUMN IF NOT EXISTS at_start boolean NOT NULL DEFAULT false;
