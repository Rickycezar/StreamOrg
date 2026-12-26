-- Ember and Coral for the solid, glass and bold looks (Themes).

ALTER TABLE users DROP CONSTRAINT IF EXISTS users_theme_check;

ALTER TABLE users ADD CONSTRAINT users_theme_check
    CHECK (theme IN ('classic', 'contrast', 'ember', 'moss', 'blossom', 'coral', 'harbour',
                     'material', 'material-lime', 'material-graphite', 'material-ember', 'material-coral',
                     'solid', 'solid-wine', 'solid-graphite', 'solid-ember', 'solid-coral',
                     'glass', 'glass-aurora', 'glass-smoke', 'glass-ember', 'glass-coral',
                     'bold', 'bold-acid', 'bold-arcade', 'bold-ember', 'bold-coral'));
