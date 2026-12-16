-- =====================================================================
-- A prize sent straight to the winner's own vault. A winner who is also a
-- StreamOrg creator can claim a prize into their vault instead of seeing
-- its code: the code goes into a new, sealed key of theirs (origin
-- 'prize', never shown to them until they reveal it), and the prize keeps
-- no copy of it, so neither the claim page nor "My prizes" can show it.
--
-- giveaway_prizes.sent_to_vault_at: when the prize went to the vault.
-- game_keys.received_prize_id: the prize a key came from (origin 'prize').
-- =====================================================================

ALTER TABLE game_keys DROP CONSTRAINT game_keys_origin_check;
ALTER TABLE game_keys ADD CONSTRAINT game_keys_origin_check CHECK (origin IN ('own', 'transfer', 'streamorg', 'prize'));

ALTER TABLE game_keys
    ADD COLUMN received_prize_id bigint REFERENCES giveaway_prizes(id) ON DELETE SET NULL;

ALTER TABLE giveaway_prizes
    ADD COLUMN sent_to_vault_at timestamptz;
