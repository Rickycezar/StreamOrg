-- =====================================================================
-- Each user's text size for the signed-in app (Profile → Appearance):
-- normal, large, larger or huge (100, 112.5, 125 and 135%). Overlays,
-- games, the viewer area and the public pages always stay at normal.
-- =====================================================================

ALTER TABLE users ADD COLUMN IF NOT EXISTS text_size text NOT NULL DEFAULT 'normal'
    CHECK (text_size IN ('normal', 'large', 'larger', 'huge'));
