-- Colour variants of the material, solid, glass and bold looks (Themes).

ALTER TABLE users DROP CONSTRAINT IF EXISTS users_theme_check;

ALTER TABLE users ADD CONSTRAINT users_theme_check
    CHECK (theme IN ('classic', 'contrast', 'ember', 'moss', 'blossom', 'coral', 'harbour',
                     'material', 'material-lime', 'material-graphite',
                     'solid', 'solid-wine', 'solid-graphite',
                     'glass', 'glass-aurora', 'glass-smoke',
                     'bold', 'bold-acid', 'bold-arcade'));
