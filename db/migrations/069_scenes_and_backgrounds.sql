-- =====================================================================
-- Scenes as a look, and viewers' own backgrounds.
--
-- A game's battle scenes become a kind of look (cosmetic_items and
-- cosmetic_grants accept "scene"): a viewer's public page shows each of
-- their heroes in a square of the scene they chose.
--
-- viewers.background_*: an image a viewer uploaded for their public page
-- (kept re-encoded under media/viewers/), with where it is centred (x, y
-- in percent) and how much it is zoomed; shown faded behind the page.
-- =====================================================================

ALTER TABLE cosmetic_items DROP CONSTRAINT cosmetic_items_kind_check;
ALTER TABLE cosmetic_items ADD CONSTRAINT cosmetic_items_kind_check CHECK (kind IN ('hero', 'effect', 'finale', 'scene'));

ALTER TABLE cosmetic_grants DROP CONSTRAINT cosmetic_grants_kind_check;
ALTER TABLE cosmetic_grants ADD CONSTRAINT cosmetic_grants_kind_check CHECK (kind IN ('hero', 'effect', 'finale', 'scene'));

ALTER TABLE viewers
    ADD COLUMN background_path text,
    ADD COLUMN background_x numeric(5, 2) NOT NULL DEFAULT 50 CHECK (background_x BETWEEN 0 AND 100),
    ADD COLUMN background_y numeric(5, 2) NOT NULL DEFAULT 50 CHECK (background_y BETWEEN 0 AND 100),
    ADD COLUMN background_zoom numeric(4, 2) NOT NULL DEFAULT 1 CHECK (background_zoom BETWEEN 1 AND 4),
    ADD COLUMN background_updated_at timestamptz;
