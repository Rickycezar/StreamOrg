-- =====================================================================
-- Key bundles (KeyBundles): keys grouped by their owner after adding
-- them (a game and its DLCs, several games of a pack, any platforms),
-- handed out as one item.
--
-- key_bundles: a bundle, with an optional name. game_keys.bundle_id is
-- the bundle a key belongs to (always one of its owner's).
--
-- giveaway_prize_extras: the other keys of a bundle given as one prize.
-- The prize keeps its main key in giveaway_prizes; the rest are listed
-- here when the bundle is added, each with its own sealed copy (private
-- vaults, and every claimed code), and they are claimed with it. A key
-- is a prize once, whether main or extra.
--
-- key_transfer_items.bundle_ref / bundle_title: the sender's bundle a
-- sent key belonged to, so the receiver gets the same bundle back.
-- =====================================================================

CREATE TABLE key_bundles (
    id          bigint GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
    user_id     bigint NOT NULL REFERENCES users(id) ON DELETE CASCADE,
    title       text CHECK (title IS NULL OR char_length(title) BETWEEN 1 AND 120),
    created_at  timestamptz NOT NULL DEFAULT now()
);

CREATE INDEX key_bundles_user ON key_bundles (user_id);

ALTER TABLE game_keys ADD COLUMN bundle_id bigint REFERENCES key_bundles(id) ON DELETE SET NULL;

CREATE INDEX game_keys_bundle ON game_keys (bundle_id) WHERE bundle_id IS NOT NULL;

CREATE TABLE giveaway_prize_extras (
    id           bigint GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
    prize_id     bigint NOT NULL REFERENCES giveaway_prizes(id) ON DELETE CASCADE,
    game_key_id  bigint NOT NULL UNIQUE REFERENCES game_keys(id) ON DELETE RESTRICT,
    sealed_code  text
);

CREATE INDEX giveaway_prize_extras_prize ON giveaway_prize_extras (prize_id);

ALTER TABLE key_transfer_items
    ADD COLUMN bundle_ref bigint,
    ADD COLUMN bundle_title text;
