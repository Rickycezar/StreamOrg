-- =====================================================================
-- A history of each viewer's looks, for the administrators' page per
-- viewer: every look given, taken back, redeemed with a code or given to
-- many at once, and every prize link made for a look.
--
-- cosmetic_log   one row per event: the viewer (null for a prize link not
--                claimed yet: twitch_login says who it is for), the look,
--                what happened (grant, revoke, redeem, bulk, prize), the
--                code involved, who did it, and a note (the criteria of a
--                gift to many, the claim link's winner id).
--
-- The looks given before this migration are written in as they were
-- (given, or redeemed with a code), with their dates.
-- =====================================================================

CREATE TABLE cosmetic_log (
    id           bigint GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
    viewer_id    bigint REFERENCES viewers(id) ON DELETE CASCADE,
    twitch_login text,
    game         text NOT NULL,
    kind         text NOT NULL CHECK (kind IN ('hero', 'effect', 'finale', 'scene')),
    item_id      text NOT NULL,
    action       text NOT NULL CHECK (action IN ('grant', 'revoke', 'redeem', 'bulk', 'prize')),
    code_id      bigint REFERENCES cosmetic_codes(id) ON DELETE SET NULL,
    by_user      bigint REFERENCES users(id) ON DELETE SET NULL,
    note         text CHECK (note IS NULL OR char_length(note) <= 500),
    at           timestamptz NOT NULL DEFAULT now(),
    CHECK (viewer_id IS NOT NULL OR twitch_login IS NOT NULL)
);

CREATE INDEX cosmetic_log_viewer ON cosmetic_log (viewer_id, at DESC);
CREATE INDEX cosmetic_log_login ON cosmetic_log (lower(twitch_login), at DESC) WHERE twitch_login IS NOT NULL;

INSERT INTO cosmetic_log (viewer_id, game, kind, item_id, action, code_id, by_user, at)
SELECT viewer_id, game, kind, item_id, CASE source WHEN 'code' THEN 'redeem' ELSE 'grant' END, code_id, granted_by, created_at
  FROM cosmetic_grants
 ORDER BY created_at;
