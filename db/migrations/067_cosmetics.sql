-- =====================================================================
-- Owning game looks (heroes, effects, finales of the hosted games).
--
-- cosmetic_items: per game look, how to get it (shown on public profiles,
-- Portuguese and English) and, when an administrator decided it, whether
-- everybody has it (free); NULL follows the game's manifest ("free" on
-- each look). The game's defaults are always free.
-- cosmetic_grants: looks given to a viewer, by an administrator or a code.
-- cosmetic_codes / cosmetic_code_uses: codes that give looks when
-- redeemed (only their hash is kept), each with a number of uses and an
-- optional end; a viewer redeems a code once.
-- viewers.public_profile: whether /player?u=<login> shows the viewer.
-- auth_attempts: the "cosmetic_code" scope throttles code guessing.
-- =====================================================================

CREATE TABLE cosmetic_items (
    game          text NOT NULL CHECK (game ~ '^[a-z0-9-]{2,40}$'),
    kind          text NOT NULL CHECK (kind IN ('hero', 'effect', 'finale')),
    item_id       text NOT NULL CHECK (item_id ~ '^[a-z0-9_]{1,40}$'),
    free          boolean,
    condition_pt  text CHECK (condition_pt IS NULL OR char_length(condition_pt) <= 500),
    condition_en  text CHECK (condition_en IS NULL OR char_length(condition_en) <= 500),
    updated_at    timestamptz NOT NULL DEFAULT now(),
    updated_by    bigint REFERENCES users(id) ON DELETE SET NULL,
    PRIMARY KEY (game, kind, item_id)
);

CREATE TABLE cosmetic_codes (
    id          bigint GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
    code_hash   text NOT NULL UNIQUE,
    code_hint   text NOT NULL,
    game        text NOT NULL,
    items       jsonb NOT NULL CHECK (jsonb_typeof(items) = 'array' AND jsonb_array_length(items) > 0),
    max_uses    integer NOT NULL DEFAULT 1 CHECK (max_uses BETWEEN 1 AND 100000),
    uses        integer NOT NULL DEFAULT 0,
    expires_at  timestamptz,
    note        text CHECK (note IS NULL OR char_length(note) <= 200),
    created_by  bigint REFERENCES users(id) ON DELETE SET NULL,
    created_at  timestamptz NOT NULL DEFAULT now(),
    disabled_at timestamptz
);

CREATE TABLE cosmetic_grants (
    id          bigint GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
    viewer_id   bigint NOT NULL REFERENCES viewers(id) ON DELETE CASCADE,
    game        text NOT NULL,
    kind        text NOT NULL CHECK (kind IN ('hero', 'effect', 'finale')),
    item_id     text NOT NULL,
    source      text NOT NULL CHECK (source IN ('admin', 'code')),
    code_id     bigint REFERENCES cosmetic_codes(id) ON DELETE SET NULL,
    granted_by  bigint REFERENCES users(id) ON DELETE SET NULL,
    created_at  timestamptz NOT NULL DEFAULT now(),
    UNIQUE (viewer_id, game, kind, item_id)
);

CREATE TABLE cosmetic_code_uses (
    code_id     bigint NOT NULL REFERENCES cosmetic_codes(id) ON DELETE CASCADE,
    viewer_id   bigint NOT NULL REFERENCES viewers(id) ON DELETE CASCADE,
    created_at  timestamptz NOT NULL DEFAULT now(),
    PRIMARY KEY (code_id, viewer_id)
);

ALTER TABLE viewers ADD COLUMN public_profile boolean NOT NULL DEFAULT false;

ALTER TABLE auth_attempts DROP CONSTRAINT auth_attempts_scope_check;
ALTER TABLE auth_attempts ADD CONSTRAINT auth_attempts_scope_check
    CHECK (scope IN ('login', 'vault', 'password', 'reset', 'signup', 'viewer', 'cosmetic_code'));
