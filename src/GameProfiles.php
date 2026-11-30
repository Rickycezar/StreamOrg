<?php
declare(strict_types=1);

/**
 * How viewers look in a hosted game (see 066_game_profiles.sql). A game
 * that offers looks lists them in its manifest's "cosmetics": heroes for
 * each side (melee, ranged), effects and finales, each with an id, a text
 * key for its name and maybe a preview image; the default hero and finale
 * are marked "default". A finale may be limited to some sides or heroes.
 *
 * A look is a hero per side, an effect, a finale per side (the one
 * played when the viewer wins on that side), and the scene their public
 * page shows them in (StreamOrg's alone: not sent to the game). It keeps only what the game
 * still offers and the viewer owns (Cosmetics); a finale that does not
 * fit the side's hero falls back to the default; what a look leaves out
 * is the default.
 *
 * The game asks for the looks of the players in a draw through
 * /games/<name>/profiles?logins=a,b,c (answer()): every login asked is
 * answered, so a player without a profile gets the defaults.
 */
final class GameProfiles
{
    public const MAX_LOGINS = 50;

    public const SIDES = ['melee', 'ranged'];

    /** The keys of a look and the manifest slot each one picks from. */
    private const KEYS = ['melee' => 'melee', 'ranged' => 'ranged', 'effect' => 'effects', 'finale_melee' => 'finales', 'finale_ranged' => 'finales', 'scene' => 'scenes'];

    /**
     * The looks a game offers, by slot (melee, ranged, effects, finales),
     * or null when it offers none. Finales say which sides and heroes they
     * are for (null: any).
     *
     * @return ?array<string, list<array{id: string, name: string, description: ?string, preview: ?string, default: bool, free: bool, sides: ?list<string>, heroes: ?list<string>}>>
     */
    public static function catalog(string $game): ?array
    {
        $cosmetics = Games::manifest($game)['cosmetics'] ?? null;

        if (!is_array($cosmetics)) {
            return null;
        }

        $catalog = [];
        $list    = static fn (mixed $v): ?array => is_array($v) ? array_values(array_filter($v, static fn ($x): bool => is_string($x) && preg_match('/^[a-z0-9_]{1,40}$/', $x) === 1)) : null;

        $image = static fn (mixed $v): ?string => is_string($v) && preg_match('#^[A-Za-z0-9_./-]+\.(png|webp|gif|jpe?g)$#', $v) && !str_contains($v, '..') ? $v : null;

        foreach (['melee', 'ranged', 'effects', 'finales', 'scenes'] as $slot) {
            $catalog[$slot] = [];

            foreach ((array) ($cosmetics[$slot] ?? ($slot === 'scenes' ? self::scenesFromOption($game) : [])) as $item) {
                if (is_array($item) && is_string($item['id'] ?? null) && preg_match('/^[a-z0-9_]{1,40}$/', $item['id'])) {
                    $catalog[$slot][] = [
                        'id'          => $item['id'],
                        'name'        => is_string($item['name'] ?? null) ? $item['name'] : $item['id'],
                        'description' => is_string($item['description'] ?? null) ? $item['description'] : null,
                        'preview'     => is_string($item['preview'] ?? null) && preg_match('#^[A-Za-z0-9_./-]+\.(png|webp|gif|jpe?g)$#', $item['preview']) && !str_contains($item['preview'], '..') ? $item['preview'] : null,
                        'default'     => ($item['default'] ?? false) === true,
                        'free'        => ($item['free'] ?? false) === true,
                        'sides'       => $slot === 'finales' ? $list($item['sides'] ?? null) : null,
                        'heroes'      => $slot === 'finales' ? $list($item['heroes'] ?? null) : null,
                        'finale'      => in_array($slot, self::SIDES, true) && is_string($item['finale'] ?? null) && preg_match('/^[a-z0-9_]{1,40}$/', $item['finale']) ? $item['finale'] : null,
                        'backdrop'    => $slot === 'scenes' ? $image($item['backdrop'] ?? null) : null,
                        'spots'       => $slot === 'scenes' ? self::spots($item['spots'] ?? null) : null,
                        'heroScale'   => $slot === 'scenes' && is_numeric($item['heroScale'] ?? null) ? max(.5, (float) $item['heroScale']) : 3.0,
                    ];
                }
            }
        }

        $finaleIds = array_column($catalog['finales'], 'id');

        foreach (self::SIDES as $side) {
            foreach ($catalog[$side] as $i => $hero) {
                if ($hero['finale'] !== null && !in_array($hero['finale'], $finaleIds, true)) {
                    $catalog[$side][$i]['finale'] = null;
                }
            }
        }

        return $catalog['melee'] === [] && $catalog['ranged'] === [] ? null : $catalog;
    }

    /**
     * The finale a hero brings with them (a hero item's "finale" in the
     * manifest): the game always plays it for that hero, no other finale
     * may go with them, and owning the hero means owning it. Null when the
     * hero has none.
     */
    public static function heroFinale(string $game, string $side, ?string $hero): ?string
    {
        foreach (self::catalog($game)[$side] ?? [] as $item) {
            if ($item['id'] === $hero) {
                return $item['finale'];
            }
        }

        return null;
    }

    /** @return array<string, string> every hero that brings a finale of their own => that finale */
    public static function heroFinales(string $game): array
    {
        $out = [];

        foreach (self::SIDES as $side) {
            foreach (self::catalog($game)[$side] ?? [] as $item) {
                if ($item['finale'] !== null) {
                    $out[$item['id']] = $item['finale'];
                }
            }
        }

        return $out;
    }

    /**
     * The address of a game's preview page for a kind of look (its
     * manifest's "previews", e.g. "finale": "preview.html", contract 7a.4),
     * or null when it has none.
     */
    public static function previewUrl(string $game, string $kind): ?string
    {
        $path = Games::manifest($game)['previews'][$kind] ?? null;

        return is_string($path) && preg_match('#^[A-Za-z0-9_./-]+\.html(\?[A-Za-z0-9_=&.-]*)?$#', $path) && !str_contains($path, '..')
            ? url('/games/' . $game . '/' . $path)
            : null;
    }

    /**
     * A game that does not list its scenes as looks yet: its battle's
     * "scene" option's choices (but "random"), every one free, the first
     * the default; no backdrop (the pages use the plain ground).
     *
     * @return list<array>
     */
    private static function scenesFromOption(string $game): array
    {
        foreach ((array) (Games::manifest($game)['options'] ?? []) as $option) {
            if (($option['key'] ?? null) === 'scene' && is_array($option['choices'] ?? null)) {
                $ids = array_values(array_filter($option['choices'], static fn ($c): bool => is_string($c) && $c !== 'random'));

                return array_map(static fn (string $id, int $i): array => ['id' => $id, 'name' => 'option.scene.' . $id, 'free' => true, 'default' => $i === 0], $ids, array_keys($ids));
            }
        }

        return [];
    }

    /**
     * A scene's hero spots, per side: the feet point and the square cut
     * around it, in backdrop pixels; null when it gives none.
     *
     * @return ?array<string, array{x: float, y: float, crop: ?array{0: float, 1: float, 2: float}}>
     */
    private static function spots(mixed $spots): ?array
    {
        if (!is_array($spots)) {
            return null;
        }

        $out = [];

        foreach (self::SIDES as $side) {
            $spot = $spots[$side] ?? null;

            if (is_array($spot) && is_numeric($spot['x'] ?? null) && is_numeric($spot['y'] ?? null)) {
                $crop = is_array($spot['crop'] ?? null) && count($spot['crop']) === 3 && array_filter($spot['crop'], 'is_numeric') === $spot['crop'] ? array_map('floatval', array_values($spot['crop'])) : null;
                $out[$side] = ['x' => (float) $spot['x'], 'y' => (float) $spot['y'], 'crop' => $crop];
            }
        }

        return $out === [] ? null : $out;
    }

    /**
     * How a scene shows in a square for a side: the image, its size, the
     * square cut from it and the hero's feet in it (in image pixels), and
     * the hero's scale against the image. A scene without a backdrop of
     * its own uses the game's plain ground with a spot per side.
     *
     * @return ?array{url: string, w: int, h: int, crop: array{0: float, 1: float, 2: float}, feet: array{0: float, 1: float}, heroScale: float}
     */
    public static function sceneSquare(string $game, ?array $scene, string $side): ?array
    {
        $path = $scene['backdrop'] ?? null;
        $file = $path !== null ? Games::dir($game) . '/' . $path : Games::dir($game) . '/imagens/land.png';
        [$w, $h] = @getimagesize($file) ?: [0, 0];

        if ($w === 0) {
            return null;
        }

        $spot = $scene['spots'][$side] ?? null;

        if ($path === null) {
            $size = min($h * .56, $w * .45);
            $feet = [$side === 'melee' ? $w * .3 : $w * .7, $h * .86];
            $hero = 4.0;
        } else {
            $size = $spot['crop'][2] ?? min($w, $h) * .7;
            $feet = [$spot['x'] ?? $w / 2, $spot['y'] ?? $h * .8];
            $hero = (float) ($scene['heroScale'] ?? 3);
        }

        $crop = $spot['crop'] ?? [max(0, min($w - $size, $feet[0] - $size / 2)), max(0, min($h - $size, $feet[1] - $size * .82)), $size];

        return [
            'url'       => url('/games/' . $game . '/' . ($path ?? 'imagens/land.png')),
            'w'         => (int) $w, 'h' => (int) $h,
            'crop'      => [(float) $crop[0], (float) $crop[1], (float) $crop[2]],
            'feet'      => [(float) $feet[0], (float) $feet[1]],
            'heroScale' => $hero,
        ];
    }

    /**
     * The CSS variables that draw a scene square (see viewer/_square.php):
     * the scene's cut as background and where the hero's feet stand, the
     * hero sized to the square with container units.
     */
    public static function squareStyle(array $square): string
    {
        [$cx, $cy, $cs] = $square['crop'];

        return sprintf(
            '--scene: url(\'%s\'); --bgw: %.3F%%; --bgx: %.3F%%; --bgy: %.3F%%; --feet-x: %.3F%%; --feet-y: %.3F%%; --zoom: %.3F; --px: calc(100cqw / %.3F)',
            e($square['url']),
            $square['w'] / $cs * 100,
            $square['w'] > $cs ? $cx / ($square['w'] - $cs) * 100 : 50,
            $square['h'] > $cs ? $cy / ($square['h'] - $cs) * 100 : 50,
            ($square['feet'][0] - $cx) / $cs * 100,
            ($square['feet'][1] - $cy) / $cs * 100,
            $square['heroScale'],
            $cs
        );
    }

    /** The games that offer looks. @return list<string> */
    public static function games(): array
    {
        return array_values(array_filter(array_keys(Games::all()), static fn (string $game): bool => self::catalog($game) !== null));
    }

    /**
     * The look everybody has until they choose: each side's default hero
     * (else its first) and the default finale on both sides; no effect.
     *
     * @return array<string, string>
     */
    public static function defaults(string $game): array
    {
        $catalog = self::catalog($game) ?? [];
        $look    = [];

        foreach (self::SIDES as $side) {
            $pick = self::defaultOf($catalog[$side] ?? []);

            if ($pick !== null) {
                $look[$side] = $pick;
            }
        }

        $finale = self::defaultOf($catalog['finales'] ?? [], false);

        foreach (self::SIDES as $side) {
            if ($finale !== null) {
                $look['finale_' . $side] = $finale;
            }
        }

        $scene = self::defaultOf($catalog['scenes'] ?? []);

        if ($scene !== null) {
            $look['scene'] = $scene;
        }

        return $look;
    }

    /** Whether a finale (a catalog item) may be played on a side with that hero. */
    public static function finaleFits(array $finale, string $side, ?string $hero): bool
    {
        return ($finale['sides'] === null || in_array($side, $finale['sides'], true))
            && ($finale['heroes'] === null || ($hero !== null && in_array($hero, $finale['heroes'], true)));
    }

    /**
     * A look reduced to what the game offers now and, given what the viewer
     * owns, to what they own. An older single "finale" counts for both
     * sides.
     *
     * @param ?array<string, array<string, true>> $owned Cosmetics::owned()
     * @return array<string, string>
     */
    public static function clean(string $game, mixed $look, ?array $owned = null): array
    {
        $catalog = self::catalog($game);

        if ($catalog === null || !is_array($look)) {
            return [];
        }

        foreach (self::SIDES as $side) {
            if (!isset($look['finale_' . $side]) && isset($look['finale'])) {
                $look['finale_' . $side] = $look['finale'];
            }
        }

        $clean = [];

        foreach (self::KEYS as $key => $slot) {
            $id = $look[$key] ?? null;

            if (is_string($id) && in_array($id, array_column($catalog[$slot], 'id'), true)
                && ($owned === null || isset($owned[Cosmetics::KINDS[$slot]][$id]))) {
                $clean[$key] = $id;
            }
        }

        return $clean;
    }

    /**
     * A whole look: the choices over the defaults, each side's finale
     * checked against that side's hero (the default finale when it does
     * not fit, none when not even that does); a hero that brings a finale
     * of their own always gets it.
     *
     * @return array<string, string>
     */
    public static function resolve(string $game, array $chosen): array
    {
        $look    = array_replace(self::defaults($game), $chosen);
        $finales = array_column(self::catalog($game)['finales'] ?? [], null, 'id');
        $default = self::defaultOf(array_values($finales), false);

        foreach (self::SIDES as $side) {
            $key = 'finale_' . $side;
            $own = self::heroFinale($game, $side, $look[$side] ?? null);

            if ($own !== null) {
                $look[$key] = $own;
                continue;
            }

            if (isset($look[$key]) && !self::finaleFits($finales[$look[$key]], $side, $look[$side] ?? null)) {
                unset($look[$key]);
            }

            if (!isset($look[$key]) && $default !== null && self::finaleFits($finales[$default], $side, $look[$side] ?? null)) {
                $look[$key] = $default;
            }
        }

        return $look;
    }

    /** @return array<string, string> the look a viewer chose and still may use, without the defaults */
    public static function chosen(int $viewerId, string $game): array
    {
        $stmt = Database::connection()->prepare('SELECT look FROM game_profiles WHERE viewer_id = ? AND game = ?');
        $stmt->execute([$viewerId, $game]);
        $look = $stmt->fetchColumn();

        return $look === false ? [] : self::clean($game, json_decode((string) $look, true), Cosmetics::owned($viewerId, $game));
    }

    /** @return array<string, string> how a viewer looks in a game */
    public static function lookOf(int $viewerId, string $game): array
    {
        return self::resolve($game, self::chosen($viewerId, $game));
    }

    /** Stores a viewer's look (what the game does not offer or they do not own is dropped). */
    public static function save(int $viewerId, string $game, array $look): void
    {
        if (self::catalog($game) === null) {
            return;
        }

        Database::connection()->prepare(
            'INSERT INTO game_profiles (viewer_id, game, look) VALUES (?, ?, ?)
             ON CONFLICT (viewer_id, game) DO UPDATE SET look = EXCLUDED.look, updated_at = now()'
        )->execute([$viewerId, $game, json_encode((object) self::clean($game, $look, Cosmetics::owned($viewerId, $game)))]);
    }

    /** Drops a viewer's look in a game: back to the defaults. */
    public static function forget(int $viewerId, string $game): void
    {
        Database::connection()->prepare('DELETE FROM game_profiles WHERE viewer_id = ? AND game = ?')->execute([$viewerId, $game]);
    }

    /**
     * The looks of the players a game asked about: every login, its
     * viewer's look (only what they own) over the defaults, the defaults
     * when it has no viewer or no profile. "finale" repeats the melee one
     * for games older than per-side finales. Null when the request is not
     * valid.
     *
     * @param string $logins comma-separated Twitch logins
     * @return ?array<string, array<string, string>>
     */
    public static function answer(string $game, string $logins): ?array
    {
        $list = array_values(array_unique(array_filter(explode(',', strtolower($logins)), 'strlen')));

        if ($list === [] || count($list) > self::MAX_LOGINS || self::catalog($game) === null) {
            return null;
        }

        foreach ($list as $login) {
            if (!preg_match('/^[a-z0-9_]{1,25}$/', $login)) {
                return null;
            }
        }

        $stmt = Database::connection()->prepare(
            'SELECT DISTINCT ON (lower(v.twitch_login)) lower(v.twitch_login) AS login, v.id, gp.look
               FROM viewers v JOIN game_profiles gp ON gp.viewer_id = v.id AND gp.game = ?
              WHERE lower(v.twitch_login) = ANY (?::text[])
              ORDER BY lower(v.twitch_login), v.last_login_at DESC NULLS LAST, gp.updated_at DESC'
        );
        $stmt->execute([$game, '{' . implode(',', $list) . '}']);
        $found = [];

        foreach ($stmt->fetchAll() as $row) {
            $found[$row['login']] = $row;
        }

        $owned  = Cosmetics::ownedBy(array_map('intval', array_column($found, 'id')), $game);
        $answer = [];

        foreach ($list as $login) {
            $row   = $found[$login] ?? null;
            $look  = self::resolve($game, $row === null ? [] : self::clean($game, json_decode((string) $row['look'], true), $owned[(int) $row['id']]));
            unset($look['scene']);
            $answer[$login] = $look + (isset($look['finale_melee']) ? ['finale' => $look['finale_melee']] : []);
        }

        return $answer;
    }

    /**
     * How a game's looks move, for animated previews: per hero its sprite
     * sheet (one animation per row, frames left to right), frame size, the
     * point its feet stand on, its idle loop and an attack for each side
     * it can play; per effect its animation, how big it is next to the
     * hero, where its copies stand around the feet, its tint and twinkle.
     * All from the manifest ("sprite" on the cosmetics items, contract
     * 7a.1). Empty when the game describes none: the pages show the still
     * previews.
     *
     * @return array{heroes: array<string, array>, effects: array<string, array>}
     */
    public static function sprites(string $game): array
    {
        static $cache = [];

        return $cache[$game] ??= ['heroes' => self::manifestSprites($game), 'effects' => self::manifestEffects($game)];
    }

    /**
     * The heroes' animations from the manifest (contract 7a.1): each melee
     * and ranged item's "sprite", in the shape sprites() returns. A hero
     * drawn facing left is mirrored, so its feet point is mirrored too.
     *
     * @return array<string, array>
     */
    private static function manifestSprites(string $game): array
    {
        $cosmetics = Games::manifest($game)['cosmetics'] ?? [];
        $heroes    = [];

        foreach (self::SIDES as $slot) {
            foreach ((array) ($cosmetics[$slot] ?? []) as $item) {
                $sprite = is_array($item) ? ($item['sprite'] ?? null) : null;
                $id     = is_array($item) ? (string) ($item['id'] ?? '') : '';
                $path   = is_array($sprite) ? (string) ($sprite['sheet'] ?? '') : '';
                $idle   = $sprite['animations']['idle'] ?? null;

                if (isset($heroes[$id]) || !is_array($idle) || !preg_match('#^[A-Za-z0-9_./-]+\.png$#', $path) || str_contains($path, '..') || !is_file(Games::dir($game) . '/' . $path)) {
                    continue;
                }

                [$width, $height] = getimagesize(Games::dir($game) . '/' . $path) ?: [0, 0];
                $w    = max(1, (int) ($sprite['frame']['w'] ?? 0));
                $h    = max(1, (int) ($sprite['frame']['h'] ?? 0));
                $flip = ($sprite['faces'] ?? 'right') === 'left';
                $feet = [(float) ($sprite['anchor'][0] ?? $w / 2), (float) ($sprite['anchor'][1] ?? $h)];

                $attacks = [];

                foreach (self::SIDES as $side) {
                    $name   = $sprite['attacks'][$side][0] ?? null;
                    $attack = is_string($name) ? ($sprite['animations'][$name] ?? null) : null;

                    if (is_array($attack)) {
                        $attacks[$side] = ['row' => (int) $attack['row'], 'count' => max(1, (int) $attack['count'])];
                    }
                }

                $heroes[$id] = [
                    'url'     => url('/games/' . $game . '/' . $path),
                    'w'       => $w, 'h' => $h,
                    'sheet'   => [(int) $width, (int) $height],
                    'row'     => (int) $idle['row'], 'count' => max(1, (int) $idle['count']),
                    'ms'      => (int) ($idle['durations'][0] ?? 100),
                    'feet'    => [$flip ? $w - $feet[0] : $feet[0], $feet[1]],
                    'flip'    => $flip,
                    'anchor'  => $feet,
                    'box'     => is_array($idle['box'] ?? null) && count($idle['box']) === 4 ? array_map('floatval', array_values($idle['box'])) : null,
                    'attacks' => $attacks,
                ];
            }
        }

        return $heroes;
    }

    /**
     * The effects' animations from the manifest (contract 7a.1): each
     * effect item's "sprite": its sheet and animation, its scale next to
     * the hero's (scale / heroScale), the copies placed around the feet
     * [x, y, delay ms] in game pixels, a CSS filter, the twinkle, and an
     * optional "fit" to the hero's body (see effectCopies()).
     *
     * @return array<string, array>
     */
    private static function manifestEffects(string $game): array
    {
        $effects = [];

        foreach ((array) (Games::manifest($game)['cosmetics']['effects'] ?? []) as $item) {
            $sprite = is_array($item) ? ($item['sprite'] ?? null) : null;
            $id     = is_array($item) ? (string) ($item['id'] ?? '') : '';
            $path   = is_array($sprite) ? (string) ($sprite['sheet'] ?? '') : '';
            $anim   = $sprite['animation'] ?? null;

            if ($id === '' || !is_array($anim) || !preg_match('#^[A-Za-z0-9_./-]+\.png$#', $path) || str_contains($path, '..') || !is_file(Games::dir($game) . '/' . $path)) {
                continue;
            }

            [$width, $height] = getimagesize(Games::dir($game) . '/' . $path) ?: [0, 0];
            $scale = max(.1, (float) ($sprite['scale'] ?? 1));
            $hero  = max(.1, (float) ($sprite['heroScale'] ?? 3));

            $placements = [];

            foreach ((array) ($sprite['placements'] ?? []) as $place) {
                if (is_array($place) && is_numeric($place['x'] ?? null) && is_numeric($place['y'] ?? null)) {
                    $placements[] = [(float) $place['x'], (float) $place['y'], max(0, (int) ($place['delayMs'] ?? 0))];
                }
            }

            $filter  = is_string($sprite['filter'] ?? null) && preg_match('/^[a-z0-9().,%#\s-]{1,300}$/i', $sprite['filter']) ? $sprite['filter'] : null;
            $twinkle = is_array($sprite['twinkle'] ?? null) && is_array($sprite['twinkle']['keyframes'] ?? null) ? [
                'ms'        => max(100, (int) ($sprite['twinkle']['ms'] ?? 2000)),
                'easing'    => is_string($sprite['twinkle']['easing'] ?? null) && preg_match('/^[a-z-]{1,20}$/', $sprite['twinkle']['easing']) ? $sprite['twinkle']['easing'] : 'linear',
                'keyframes' => array_values(array_filter(array_map(static function ($k): ?array {
                    if (!is_array($k)) {
                        return null;
                    }

                    $frame = ['offset' => max(0, min(1, (float) ($k['offset'] ?? 0)))];

                    if (is_numeric($k['opacity'] ?? null)) {
                        $frame['opacity'] = (float) $k['opacity'];
                    }

                    if (is_string($k['transform'] ?? null) && preg_match('/^[a-z0-9().,%\s-]{1,120}$/i', $k['transform'])) {
                        $frame['transform'] = $k['transform'];
                    }

                    return $frame;
                }, $sprite['twinkle']['keyframes']))),
            ] : null;

            $effects[$id] = [
                'url'        => url('/games/' . $game . '/' . $path),
                'w'          => max(1, (int) ($sprite['frame']['w'] ?? 0)), 'h' => max(1, (int) ($sprite['frame']['h'] ?? 0)),
                'sheet'      => [(int) $width, (int) $height],
                'row'        => (int) ($anim['row'] ?? 0), 'count' => max(1, (int) ($anim['count'] ?? 1)),
                'ms'         => (int) ($anim['durations'][0] ?? 100),
                'scale'      => $scale, 'ratio' => $scale / $hero,
                'placements' => $placements,
                'filter'     => $filter,
                'twinkle'    => $twinkle,
                'heroScale'  => $hero,
                'fit'        => ($sprite['fit']['to'] ?? null) === 'body' && is_array($sprite['fit']['content'] ?? null) && count($sprite['fit']['content']) === 4
                    ? ['cover' => max(.1, (float) ($sprite['fit']['cover'] ?? 1)), 'content' => array_map('floatval', array_values($sprite['fit']['content']))]
                    : null,
            ];
        }

        return $effects;
    }

    /**
     * Where an effect's copies stand for a hero: each [x, y, delay ms,
     * scale], x and y from the feet in game pixels at the hero's scale.
     * An effect with "fit" (contract 7a.1) is centred on the hero's body
     * and scaled to cover its idle box: its placements then only give the
     * copies and their delays, not where they stand. Otherwise (or without
     * a hero) its own scale and placements stand.
     *
     * @return list<array{0: float, 1: float, 2: int, 3: float}>
     */
    public static function effectCopies(array $effect, ?array $hero): array
    {
        $fit = $effect['fit'] ?? null;

        if ($fit === null || $hero === null || ($hero['box'] ?? null) === null) {
            return array_map(static fn (array $p): array => [$p[0], $p[1], $p[2], (float) $effect['scale']], $effect['placements']);
        }

        [$bx, $by, $bw, $bh] = $hero['box'];
        [$cx, $cy, $cw, $ch] = $fit['content'];
        [$ax, $ay]           = $hero['anchor'];
        $h     = (float) $effect['heroScale'];
        $scale = (float) max(1, round($fit['cover'] * max($bw / max(1, $cw), $bh / max(1, $ch)) * $h));
        $m     = !empty($hero['flip']) ? -1 : 1;
        $x     = $m * ($bx + $bw / 2 - $ax) * $h - ($cx + $cw / 2 - $effect['w'] / 2) * $scale;
        $y     = ($by + $bh / 2 - $ay) * $h - ($cy + $ch / 2 - $effect['h'] / 2) * $scale;

        return array_map(static fn (array $p): array => [$x, $y, $p[2], $scale], $effect['placements']);
    }

    /** The id marked default in a slot, else (when $first) its first one. */
    private static function defaultOf(array $items, bool $first = true): ?string
    {
        foreach ($items as $item) {
            if ($item['default']) {
                return $item['id'];
            }
        }

        return $first && $items !== [] ? $items[0]['id'] : null;
    }
}
