<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;

/** Theme families resolve to the variant to paint first, for each mode. */
final class ThemesTest extends TestCase
{
    public function testModesPickTheRightVariant(): void
    {
        self::assertSame('sepia', Themes::forUser(['theme' => 'ember', 'theme_mode' => 'light'])['variant']);
        self::assertSame('ember', Themes::forUser(['theme' => 'ember', 'theme_mode' => 'dark'])['variant']);

        $auto = Themes::forUser(['theme' => 'harbour', 'theme_mode' => 'auto']);
        self::assertSame(['harbour-light', 'harbour-light', 'harbour', 'auto'], [$auto['variant'], $auto['light'], $auto['dark'], $auto['mode']]);
    }

    public function testUnknownOrMissingValuesFallBackToTheDefaults(): void
    {
        self::assertSame(['light', 'auto'], [Themes::forUser(null)['variant'], Themes::forUser(null)['mode']]);
        self::assertSame('light', Themes::forUser(['theme' => 'kelp', 'theme_mode' => 'sideways'])['variant']);
    }

    public function testEveryFamilyHasALightAndADarkVariant(): void
    {
        $assets = dirname(__DIR__, 2) . '/public/assets/';
        $css = file_get_contents($assets . 'app.css') . file_get_contents($assets . 'looks.css');

        foreach (Themes::FAMILIES as $family => $variants) {
            self::assertCount(2, $variants, $family);

            foreach ($variants as $i => $variant) {
                self::assertMatchesRegularExpression(
                    '/\[data-theme="' . preg_quote($variant, '/') . '"\] \{\s*color-scheme: ' . ($i === 0 ? 'light' : 'dark') . ';/',
                    $css,
                    "{$family}: {$variant}"
                );
                self::assertStringContainsString('.theme-swatch.theme-' . $variant . ' ', $css, "{$family}: {$variant} swatch");
            }
        }
    }

    public function testThePickerGroupsEveryFamilyOnceAndEachLookHasItsVariants(): void
    {
        $groups = Themes::groups();

        self::assertSame(['clean', ...Themes::LOOKS], array_keys($groups));
        self::assertSame(array_keys(Themes::FAMILIES), array_merge(...array_values(array_map(array_keys(...), $groups))));

        foreach (Themes::LOOKS as $look) {
            self::assertGreaterThanOrEqual(3, count($groups[$look]), $look);
            self::assertSame($look, array_key_first($groups[$look]));
        }
    }

    public function testTheDatabaseAcceptsEveryFamily(): void
    {
        $files = glob(dirname(__DIR__, 2) . '/db/migrations/*.sql') ?: [];
        $last  = '';

        foreach ($files as $file) {
            $sql  = (string) file_get_contents($file);
            $last = str_contains($sql, 'ADD CONSTRAINT users_theme_check') ? $sql : $last;
        }

        foreach (array_keys(Themes::FAMILIES) as $family) {
            self::assertStringContainsString("'{$family}'", $last, $family);
        }
    }

    public function testEveryTextSizeHasItsRootSizeAndUnknownOnesAreNormal(): void
    {
        $css = (string) file_get_contents(dirname(__DIR__, 2) . '/public/assets/app.css');

        foreach (Themes::TEXT_SIZES as $size => $percent) {
            if ($size !== Themes::DEFAULT_TEXT_SIZE) {
                self::assertStringContainsString(':root[data-text-size="' . $size . '"] { font-size: ' . $percent . '%; }', $css, $size);
            }
        }

        self::assertSame('huge', Themes::textSize(['text_size' => 'huge']));
        self::assertSame('normal', Themes::textSize(['text_size' => 'gigantic']));
        self::assertSame('normal', Themes::textSize(null));
        self::assertStringContainsString('data-text-size="larger"', Themes::htmlAttributes(['text_size' => 'larger']));
    }
}
