<?php
declare(strict_types=1);

/**
 * Artwork for a game look's catalog entry (see Cosmetics::catalogGame),
 * drawn from the game's own files: its arena ground behind, the hero's
 * first idle frame scaled up without smoothing, and for an effect a hero
 * wearing it, for a finale a hero in a gold glow. Written like downloaded
 * art (media/games/<id>/, recorded in game_images), in the sizes the
 * pages use: header (card covers), capsule, portrait (ticket stubs) and
 * thumb.
 */
final class CosmeticArt
{
    /** kind => [width, height] */
    private const SIZES = ['header' => [920, 430], 'capsule' => [462, 174], 'portrait' => [600, 900], 'thumb' => [92, 44]];

    /**
     * Draws and records every size for a look. False when the game lacks
     * what is needed (no ground image, no sprite for the hero).
     */
    public static function draw(int $gameId, string $game, string $kind, string $id): bool
    {
        $dir    = Games::dir($game);
        $ground = @imagecreatefrompng($dir . '/imagens/land.png');
        $heroes = GameProfiles::sprites($game)['heroes'];
        $look   = Cosmetics::looks($game)[$kind][$id] ?? null;

        if ($ground === false || $look === null) {
            return false;
        }

        $heroId = match ($kind) {
            'hero'   => $id,
            'finale' => $look['heroes'][0] ?? (GameProfiles::defaults($game)['melee'] ?? ''),
            default  => GameProfiles::defaults($game)['melee'] ?? '',
        };
        $hero = $heroes[$heroId] ?? null;

        if ($hero === null || ($hero['box'] ?? null) === null) {
            return false;
        }

        $folder = dirname(__DIR__) . '/public/media/games/' . $gameId;

        if (!is_dir($folder) && !mkdir($folder, 0775, true) && !is_dir($folder)) {
            return false;
        }

        $pdo = Database::connection();

        foreach (self::SIZES as $size => [$w, $h]) {
            $image = self::canvas($ground, $w, $h);
            self::drawLook($image, $game, $kind, $id, $hero, $w, $h);

            $path = 'media/games/' . $gameId . '/' . $size . '.png';
            imagepng($image, dirname(__DIR__) . '/public/' . $path, 6);
            imagedestroy($image);

            $pdo->prepare(
                'INSERT INTO game_images (game_id, kind, path, width, height, bytes, updated_at) VALUES (?, ?, ?, ?, ?, ?, now())
                 ON CONFLICT (game_id, kind) DO UPDATE SET path = EXCLUDED.path, width = EXCLUDED.width, height = EXCLUDED.height,
                        bytes = EXCLUDED.bytes, updated_at = now()'
            )->execute([$gameId, $size, $path, $w, $h, (int) filesize(dirname(__DIR__) . '/public/' . $path)]);
        }

        imagedestroy($ground);

        return true;
    }

    /** The ground, cut to the size's shape from its lower middle and scaled without smoothing. */
    private static function canvas(GdImage $ground, int $w, int $h): GdImage
    {
        $gw = imagesx($ground);
        $gh = imagesy($ground);
        $cw = $gw;
        $ch = (int) round($gw * $h / $w);

        if ($ch > $gh) {
            $ch = $gh;
            $cw = (int) round($gh * $w / $h);
        }

        $image = imagecreatetruecolor($w, $h);
        imagecopyresized($image, $ground, 0, 0, (int) (($gw - $cw) / 2), (int) min($gh - $ch, max(0, $gh * .62 - $ch / 2)), $w, $h, $cw, $ch);

        $shade = imagecolorallocatealpha($image, 6, 10, 24, 90);
        imagefilledrectangle($image, 0, 0, $w, $h, $shade);

        return $image;
    }

    /** The hero (with the effect, or the finale's glow) standing on the ground. */
    private static function drawLook(GdImage $image, string $game, string $kind, string $id, array $hero, int $w, int $h): void
    {
        [$bx, $by, $bw, $bh] = array_map('intval', $hero['box']);
        $scale  = max(1, (int) floor(min($h * .55 / $bh, $w * .5 / $bw)));
        $feetX  = (int) ($w / 2);
        $feetY  = (int) ($h * .86);
        $sheet  = @imagecreatefrompng(Games::dir($game) . '/' . self::localPath($game, $hero['url']));

        if ($sheet === false) {
            return;
        }

        if ($kind === 'finale') {
            self::glow($image, $feetX, (int) ($feetY - ($bh * $scale) / 2), (int) ($bh * $scale * 1.1));
        }

        $frame = imagecreatetruecolor($bw, $bh);
        imagealphablending($frame, false);
        imagesavealpha($frame, true);
        imagecopy($frame, $sheet, 0, 0, (int) $bx, (int) ($hero['row'] * $hero['h'] + $by), (int) $bw, (int) $bh);

        if (!empty($hero['flip'])) {
            imageflip($frame, IMG_FLIP_HORIZONTAL);
        }

        $ax   = !empty($hero['flip']) ? $hero['w'] - $hero['anchor'][0] : $hero['anchor'][0];
        $left = (int) round($feetX - ($ax - (!empty($hero['flip']) ? $hero['w'] - $bx - $bw : $bx)) * $scale);
        $top  = (int) round($feetY - ($hero['anchor'][1] - $by) * $scale);

        if ($kind === 'finale') {
            $gold = imagecreatetruecolor($bw, $bh);
            imagealphablending($gold, false);
            imagesavealpha($gold, true);
            imagecopy($gold, $frame, 0, 0, 0, 0, $bw, $bh);
            imagefilter($gold, IMG_FILTER_COLORIZE, 255, 200, 60, 40);
            imagecopyresized($image, $gold, $left - $scale, $top - $scale, 0, 0, $bw * $scale + 2 * $scale, $bh * $scale + 2 * $scale, $bw, $bh);
            imagedestroy($gold);
        }

        imagealphablending($image, true);
        imagecopyresized($image, $frame, $left, $top, 0, 0, (int) ($bw * $scale), (int) ($bh * $scale), (int) $bw, (int) $bh);
        imagedestroy($frame);
        imagedestroy($sheet);

        if ($kind === 'effect') {
            $effect = GameProfiles::sprites($game)['effects'][$id] ?? null;

            if ($effect !== null) {
                self::effect($image, $game, $effect, $hero, $feetX, $feetY, $scale);
            }
        }
    }

    /** The effect's frames around the hero, as the game places them, tinted gold. */
    private static function effect(GdImage $image, string $game, array $effect, array $hero, int $feetX, int $feetY, int $scale): void
    {
        $sheet = @imagecreatefrompng(Games::dir($game) . '/' . self::localPath($game, $effect['url']));

        if ($sheet === false) {
            return;
        }

        foreach (GameProfiles::effectCopies($effect, $hero) as $n => [$x, $y, , $copyScale]) {
            $frame = imagecreatetruecolor($effect['w'], $effect['h']);
            imagealphablending($frame, false);
            imagesavealpha($frame, true);
            imagecopy($frame, $sheet, 0, 0, (3 + $n) % $effect['count'] * $effect['w'], $effect['row'] * $effect['h'], $effect['w'], $effect['h']);
            self::tint($frame, [255, 205, 70]);

            $size = (int) round($effect['w'] * $copyScale * $scale / $effect['heroScale']);
            $cx   = (int) round($feetX + $x * $scale / $effect['heroScale']);
            $cy   = (int) round($feetY + $y * $scale / $effect['heroScale']);
            imagecopyresized($image, $frame, (int) ($cx - $size / 2), (int) ($cy - $size / 2), 0, 0, $size, $size, $effect['w'], $effect['h']);
            imagedestroy($frame);
        }

        imagedestroy($sheet);
    }

    /** Tints an image towards a colour by brightness, keeping its transparency. */
    private static function tint(GdImage $image, array $rgb): void
    {
        for ($y = 0, $h = imagesy($image); $y < $h; $y++) {
            for ($x = 0, $w = imagesx($image); $x < $w; $x++) {
                $c = imagecolorat($image, $x, $y);
                $a = ($c >> 24) & 127;

                if ($a === 127) {
                    continue;
                }

                $l = ((($c >> 16) & 255) * .3 + (($c >> 8) & 255) * .59 + ($c & 255) * .11) / 255;
                imagesetpixel($image, $x, $y, imagecolorallocatealpha($image, (int) min(255, $rgb[0] * (.4 + $l)), (int) min(255, $rgb[1] * (.4 + $l)), (int) min(255, $rgb[2] * (.4 + $l)), $a));
            }
        }
    }

    /** A soft gold halo, centred on (x, y). */
    private static function glow(GdImage $image, int $x, int $y, int $radius): void
    {
        imagealphablending($image, true);

        for ($r = $radius; $r > 0; $r -= max(1, (int) ($radius / 24))) {
            $alpha = (int) (127 - 60 * (1 - $r / $radius));
            imagefilledellipse($image, $x, $y, $r * 2, $r * 2, imagecolorallocatealpha($image, 255, 205, 70, $alpha));
        }
    }

    /** A sprite's address (/games/<game>/…) back to its path in the package. */
    private static function localPath(string $game, string $url): string
    {
        return (string) preg_replace('#^.*?/games/' . preg_quote($game, '#') . '/#', '', $url);
    }
}
