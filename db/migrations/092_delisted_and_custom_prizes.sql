-- =====================================================================
-- Games their store no longer lists (Steam "unlisted", or gone from the
-- store): the vault marks their keys, which can be worth more.
-- =====================================================================

ALTER TABLE games ADD COLUMN IF NOT EXISTS store_delisted_at timestamptz;

COMMENT ON COLUMN games.store_delisted_at IS
    'Since when the store hides or no longer lists the game (GameUpkeep); NULL while it is listed.';

-- =====================================================================
-- Custom prizes: a streamer's own prizes for giveaways (a secret text to
-- reveal, instructions to get it, or a question the winner answers), kept
-- in the vault's "Custom prizes" tab or added straight to a giveaway; and
-- templates to make them again. The text (payload) is encrypted like a
-- key code (Vault), so it goes through the same claim and copies. A prize
-- of a giveaway is a key or a custom prize; the winner's answer is sealed
-- with the giveaway's lock.
-- =====================================================================

CREATE TABLE IF NOT EXISTS custom_prizes (
    id               bigint      GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
    user_id          bigint      NOT NULL REFERENCES users (id) ON DELETE CASCADE,
    title            text        NOT NULL CHECK (length(title) BETWEEN 1 AND 80),
    description      text        CHECK (description IS NULL OR length(description) <= 500),
    kind             text        NOT NULL CHECK (kind IN ('reveal', 'instructions', 'answer')),
    icon             text,
    image_path       text,
    image_updated_at timestamptz,
    payload          text,
    is_template      boolean     NOT NULL DEFAULT false,
    given_at         timestamptz,
    created_at       timestamptz NOT NULL DEFAULT now(),
    updated_at       timestamptz NOT NULL DEFAULT now(),
    CHECK (is_template OR payload IS NOT NULL)
);

CREATE INDEX IF NOT EXISTS custom_prizes_user ON custom_prizes (user_id, is_template, created_at DESC);

COMMENT ON COLUMN custom_prizes.payload IS
    'The text revealed, the instructions, or the question: encrypted with the owner''s vault, like game_keys.key_code. A template of a secret keeps none.';

ALTER TABLE giveaway_prizes ALTER COLUMN game_key_id DROP NOT NULL;
ALTER TABLE giveaway_prizes
    ADD COLUMN IF NOT EXISTS custom_prize_id bigint UNIQUE REFERENCES custom_prizes (id) ON DELETE RESTRICT,
    ADD COLUMN IF NOT EXISTS answer          text,
    ADD COLUMN IF NOT EXISTS answered_at     timestamptz;

ALTER TABLE giveaway_prizes DROP CONSTRAINT IF EXISTS giveaway_prizes_key_or_custom;
ALTER TABLE giveaway_prizes ADD CONSTRAINT giveaway_prizes_key_or_custom
    CHECK (num_nonnulls(game_key_id, custom_prize_id) = 1);

COMMENT ON COLUMN giveaway_prizes.answer IS
    'The winner''s answer to a custom prize''s question, sealed with the giveaway lock (Giveaways::sealAnswer).';

ALTER TABLE prize_removals ADD COLUMN IF NOT EXISTS custom_prize_id bigint REFERENCES custom_prizes (id) ON DELETE SET NULL;
