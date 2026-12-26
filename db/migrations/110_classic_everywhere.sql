-- Classic for the four new looks (Themes).

ALTER TABLE users DROP CONSTRAINT IF EXISTS users_theme_check;

ALTER TABLE users ADD CONSTRAINT users_theme_check
    CHECK (theme IN ('classic', 'contrast', 'ember', 'moss', 'blossom', 'coral', 'harbour',
                     'material', 'material-classic', 'material-lime', 'material-graphite', 'material-ember', 'material-coral', 'material-blossom',
                     'solid', 'solid-classic', 'solid-wine', 'solid-graphite', 'solid-ember', 'solid-coral', 'solid-blossom',
                     'glass', 'glass-classic', 'glass-aurora', 'glass-smoke', 'glass-ember', 'glass-coral', 'glass-blossom',
                     'bold', 'bold-classic', 'bold-acid', 'bold-arcade', 'bold-ember', 'bold-coral', 'bold-blossom'));
