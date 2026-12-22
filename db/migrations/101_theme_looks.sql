-- =====================================================================
-- Four more theme families that change the look as well as the
-- colours: material, solid, glass and bold (see looks.css).
-- =====================================================================

ALTER TABLE users DROP CONSTRAINT IF EXISTS users_theme_check;

ALTER TABLE users ADD CONSTRAINT users_theme_check
    CHECK (theme IN ('classic', 'contrast', 'ember', 'moss', 'blossom', 'coral', 'harbour',
                     'material', 'solid', 'glass', 'bold'));
