-- =====================================================================
-- Game profiles: how a viewer looks in a hosted game (for boss-draw, the
-- melee and ranged heroes, an effect and a finale; ids from the
-- manifest's cosmetics). One row per viewer and game; what a row leaves
-- out is the game's default. Games read them by Twitch login through
-- /games/<name>/profiles (GameProfiles).
-- =====================================================================

CREATE TABLE game_profiles (
    viewer_id   bigint NOT NULL REFERENCES viewers(id) ON DELETE CASCADE,
    game        text NOT NULL CHECK (game ~ '^[a-z0-9-]{2,40}$'),
    look        jsonb NOT NULL DEFAULT '{}' CHECK (jsonb_typeof(look) = 'object'),
    updated_at  timestamptz NOT NULL DEFAULT now(),
    PRIMARY KEY (viewer_id, game)
);

CREATE INDEX viewers_twitch_login ON viewers (lower(twitch_login));
