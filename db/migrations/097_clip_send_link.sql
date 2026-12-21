-- =====================================================================
-- !clip by the bot's account can also send the viewer the link to allow
-- clips under their own name (the "permission" message), on by default.
-- =====================================================================

ALTER TABLE bot_clip_settings ADD COLUMN IF NOT EXISTS send_link boolean NOT NULL DEFAULT true;
