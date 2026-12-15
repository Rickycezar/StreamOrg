-- =====================================================================
-- Two more kinds of key: demo and playtest, beside common and review
-- (review is shown as "pre-release"). lang key: key_type.<code>
-- =====================================================================

ALTER TABLE game_keys DROP CONSTRAINT IF EXISTS game_keys_key_type_check;
ALTER TABLE game_keys ADD CONSTRAINT game_keys_key_type_check CHECK (key_type IN ('common', 'review', 'demo', 'playtest'));
