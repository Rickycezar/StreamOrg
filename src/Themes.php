<?php
declare(strict_types=1);

/**
 * Theme families: each has a light and a dark variant, and the user picks
 * a mode — light, dark, or auto (follow the device's setting).
 *
 * The variants are the [data-theme="…"] blocks in app.css; the material,
 * solid, glass and bold families live in looks.css, which also changes
 * their fonts, shapes, borders and shadows. The server
 * renders the variant for the chosen mode; for auto it renders the light
 * one and public/assets/theme.js swaps to the dark one before the first
 * paint when the device prefers dark, and again whenever that changes.
 * See 026_theme_families_and_avatars.sql.
 */
final class Themes
{
    /** family => [light variant, dark variant], in the order they are offered. */
    public const FAMILIES = [
        'classic'  => ['light', 'dark'],
        'ember'    => ['sepia', 'ember'],
        'moss'     => ['moss', 'kelp'],
        'blossom'  => ['blush', 'violet'],
        'coral'    => ['coral-light', 'dim'],
        'harbour'  => ['harbour-light', 'harbour'],
        'contrast' => ['contrast', 'midnight'],
        'material' => ['material-light', 'material-dark'],
        'material-classic'  => ['material-classic-light', 'material-classic-dark'],
        'material-lime'     => ['material-lime-light', 'material-lime-dark'],
        'material-graphite' => ['material-graphite-light', 'material-graphite-dark'],
        'material-ember'    => ['material-ember-light', 'material-ember-dark'],
        'material-coral'    => ['material-coral-light', 'material-coral-dark'],
        'material-blossom'  => ['material-blossom-light', 'material-blossom-dark'],
        'solid'    => ['solid-light', 'solid-dark'],
        'solid-classic'     => ['solid-classic-light', 'solid-classic-dark'],
        'solid-wine'        => ['solid-wine-light', 'solid-wine-dark'],
        'solid-graphite'    => ['solid-graphite-light', 'solid-graphite-dark'],
        'solid-ember'       => ['solid-ember-light', 'solid-ember-dark'],
        'solid-coral'       => ['solid-coral-light', 'solid-coral-dark'],
        'solid-blossom'     => ['solid-blossom-light', 'solid-blossom-dark'],
        'glass'    => ['glass-light', 'glass-dark'],
        'glass-classic'     => ['glass-classic-light', 'glass-classic-dark'],
        'glass-aurora'      => ['glass-aurora-light', 'glass-aurora-dark'],
        'glass-smoke'       => ['glass-smoke-light', 'glass-smoke-dark'],
        'glass-ember'       => ['glass-ember-light', 'glass-ember-dark'],
        'glass-coral'       => ['glass-coral-light', 'glass-coral-dark'],
        'glass-blossom'     => ['glass-blossom-light', 'glass-blossom-dark'],
        'bold'     => ['brutal-light', 'brutal-dark'],
        'bold-classic'      => ['brutal-classic-light', 'brutal-classic-dark'],
        'bold-acid'         => ['brutal-acid-light', 'brutal-acid-dark'],
        'bold-arcade'       => ['brutal-arcade-light', 'brutal-arcade-dark'],
        'bold-ember'        => ['brutal-ember-light', 'brutal-ember-dark'],
        'bold-coral'        => ['brutal-coral-light', 'brutal-coral-dark'],
        'bold-blossom'      => ['brutal-blossom-light', 'brutal-blossom-dark'],
    ];

    /** Families that are a look of their own, each with colour variants named "<look>-<colour>". */
    public const LOOKS = ['material', 'solid', 'glass', 'bold'];

    public const MODES = ['light', 'dark', 'auto'];

    public const DEFAULT_FAMILY = 'classic';
    public const DEFAULT_MODE   = 'auto';

    /**
     * The families by style, for the picker's two steps (a style, then its
     * colours): the ones that change only colours under "clean", then each
     * look with its variants.
     *
     * @return array<string, array<string, array{0:string, 1:string}>>
     */
    public static function groups(): array
    {
        $groups = [];

        foreach (self::FAMILIES as $family => $variants) {
            $groups[self::style($family)][$family] = $variants;
        }

        return $groups;
    }

    /** The style a family belongs to: a key of groups(). */
    public static function style(string $family): string
    {
        $look = explode('-', $family)[0];

        return in_array($look, self::LOOKS, true) ? $look : 'clean';
    }

    public static function isFamily(string $family): bool
    {
        return isset(self::FAMILIES[$family]);
    }

    public static function isMode(string $mode): bool
    {
        return in_array($mode, self::MODES, true);
    }

    /**
     * The attributes for <html>: the variant to paint first, both variants
     * and the mode, for theme.js.
     *
     * @return array{variant:string, light:string, dark:string, mode:string}
     */
    public static function forUser(?array $user): array
    {
        $family = (string) ($user['theme'] ?? '');
        $mode   = (string) ($user['theme_mode'] ?? '');

        $family = self::isFamily($family) ? $family : self::DEFAULT_FAMILY;
        $mode   = self::isMode($mode) ? $mode : self::DEFAULT_MODE;

        [$light, $dark] = self::FAMILIES[$family];

        return [
            'variant' => $mode === 'dark' ? $dark : $light,
            'light'   => $light,
            'dark'    => $dark,
            'mode'    => $mode,
        ];
    }

    /** The text sizes of the signed-in app, by name, as a share of the normal size (see app.css). */
    public const TEXT_SIZES = ['normal' => 100, 'large' => 112.5, 'larger' => 125, 'huge' => 135];

    public const DEFAULT_TEXT_SIZE = 'normal';

    public static function isTextSize(string $size): bool
    {
        return isset(self::TEXT_SIZES[$size]);
    }

    /** The user's text size, or the normal one. */
    public static function textSize(?array $user): string
    {
        $size = (string) ($user['text_size'] ?? '');

        return self::isTextSize($size) ? $size : self::DEFAULT_TEXT_SIZE;
    }

    /** The data attributes for <html>, escaped: the theme and the text size. */
    public static function htmlAttributes(?array $user): string
    {
        $t = self::forUser($user);

        return 'data-theme="' . e($t['variant']) . '" data-theme-light="' . e($t['light'])
            . '" data-theme-dark="' . e($t['dark']) . '" data-theme-mode="' . e($t['mode']) . '"'
            . ' data-text-size="' . e(self::textSize($user)) . '"';
    }
}
