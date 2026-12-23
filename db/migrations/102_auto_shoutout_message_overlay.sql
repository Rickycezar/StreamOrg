-- =====================================================================
-- The automatic shoutout's message can be a shoutout overlay's own
-- reply (message_overlay_id) instead of its own text (message), so the
-- two stay the same; with the overlay gone it falls back to the text.
-- =====================================================================

ALTER TABLE bot_auto_shoutouts
    ADD COLUMN IF NOT EXISTS message_overlay_id bigint REFERENCES overlays(id) ON DELETE SET NULL;
