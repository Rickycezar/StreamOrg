-- =====================================================================
-- Game looks delivered as keys: a single-use cosmetic code can live in a
-- vault like any key (given by StreamOrg, transferred, gifted, given away),
-- under the "streamorg" platform and source, and for a catalog entry of
-- its own per look (with art drawn from the game's sprites).
--
-- cosmetic_items.catalog_game_id: the look's catalog entry.
-- game_keys.cosmetic_code_id: the code a key holds; once that code is
-- redeemed the key is only a record (its code cannot be revealed and its
-- status cannot change).
-- =====================================================================

INSERT INTO game_platforms (code, family, sort_order) VALUES ('streamorg', 'other', 90) ON CONFLICT DO NOTHING;
INSERT INTO key_platforms (code, website, sort_order) VALUES ('streamorg', 'https://streamorg.com', 90) ON CONFLICT DO NOTHING;

ALTER TABLE cosmetic_items ADD COLUMN catalog_game_id bigint REFERENCES games(id) ON DELETE SET NULL;

ALTER TABLE game_keys ADD COLUMN cosmetic_code_id bigint REFERENCES cosmetic_codes(id) ON DELETE SET NULL;
CREATE INDEX game_keys_cosmetic_code ON game_keys (cosmetic_code_id) WHERE cosmetic_code_id IS NOT NULL;

ALTER TABLE key_transfer_items ADD COLUMN cosmetic_code_id bigint REFERENCES cosmetic_codes(id) ON DELETE SET NULL;
