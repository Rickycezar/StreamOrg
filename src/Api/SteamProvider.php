<?php
declare(strict_types=1);

/**
 * Steam's public storefront endpoints. No API key exists for these, which
 * is why this provider is available by default.
 */
final class SteamProvider extends Provider
{
    public function code(): string
    {
        return 'steam';
    }

    public function requiredCredentials(): array
    {
        return [];
    }

    public function search(string $term): array
    {
        $term = trim($term);

        if ($term === '') {
            return [];
        }

        $response = Http::get('https://steamcommunity.com/actions/SearchApps/' . rawurlencode($term));
        $data     = Http::json($response);

        if ($data === null) {
            return [];
        }

        $results = [];

        foreach (array_slice($data, 0, 20) as $item) {
            if (!isset($item['appid'], $item['name'])) {
                continue;
            }

            $results[] = [
                'ref'   => (string) $item['appid'],
                'title' => (string) $item['name'],
                'year'  => null,
                'image' => isset($item['logo']) ? (string) $item['logo'] : null,
            ];
        }

        return $results;
    }

    public function fetch(string $ref): ?array
    {
        $response = Http::get(
            'https://store.steampowered.com/api/appdetails?appids=' . rawurlencode($ref) . '&l=english'
        );
        $payload = Http::json($response);

        if ($payload === null) {
            return null;
        }

        $entry = $payload[$ref] ?? reset($payload);

        if (!is_array($entry) || empty($entry['success']) || !isset($entry['data'])) {
            return null;
        }

        $data = $entry['data'];

        $release = self::parseRelease($data['release_date']['date'] ?? null);

        $genres = [];
        foreach ($data['genres'] ?? [] as $genre) {
            if (isset($genre['description'])) {
                $genres[] = (string) $genre['description'];
            }
        }

        $appId = (string) ($data['steam_appid'] ?? $ref);

        return [
            'ref'          => $appId,
            'title'        => (string) ($data['name'] ?? ''),
            'description'  => isset($data['short_description'])
                ? trim(strip_tags((string) $data['short_description']))
                : null,
            'release_date'      => $release['date'],
            'release_precision' => $release['precision'],
            'release_raw'       => $release['raw'],
            'publishers'   => array_values(array_filter(array_map('strval', $data['publishers'] ?? []))),
            'developers'   => array_values(array_filter(array_map('strval', $data['developers'] ?? []))),
            'genres'       => $genres,
            'cover_url'    => isset($data['header_image']) ? (string) $data['header_image'] : null,
            'images'       => (self::glance([$appId]) ?? [])[$appId]['images'] ?? self::images($appId, $data),
            'store_url'    => 'https://store.steampowered.com/app/' . $appId,
        ];
    }

    /**
     * Artwork for each place the app shows a game, when the store items
     * call (glance) did not answer: the store fields from appdetails, and
     * the library art (box art, hero, logo) at the fixed paths older apps
     * use; a title without it simply fails that download.
     *
     * @return array<string,string> kind => URL
     */
    private static function images(string $appId, array $data): array
    {
        $images = [];

        if (!empty($data['header_image'])) {
            $images['header'] = (string) $data['header_image'];
        }

        if (!empty($data['capsule_image'])) {
            $images['capsule'] = (string) $data['capsule_image'];
        }

        parse_str((string) parse_url((string) ($data['header_image'] ?? ''), PHP_URL_QUERY), $query);
        $stamp = isset($query['t']) ? '?t=' . rawurlencode((string) $query['t']) : '';
        $base  = 'https://shared.akamai.steamstatic.com/store_item_assets/steam/apps/' . rawurlencode($appId) . '/';

        $images['portrait'] = $base . 'library_600x900_2x.jpg' . $stamp;
        $images['hero']     = $base . 'library_hero.jpg' . $stamp;
        $images['logo']     = $base . 'logo.png' . $stamp;

        return $images;
    }

    /** How many apps one store-items call asks about (Steam answers 200 in about a second). */
    public const GLANCE_BATCH = 100;

    private const ASSET_BASE = 'https://shared.akamai.steamstatic.com/store_item_assets/';

    /**
     * A quick look at many apps in one call (IStoreBrowseService/GetItems,
     * no key needed): each app's name, whether Steam hides it from its
     * store (unlisted: kept for those who own it, often after a new
     * edition replaced it), its release (date and precision) and the
     * addresses of its artwork. Apps Steam does not know are left out;
     * null when Steam did not answer.
     *
     * @param list<string> $appIds
     * @return ?array<string, array{title:string, unlisted:bool, release:array{date:?string, precision:string}, images:array<string,string>}>
     */
    public static function glance(array $appIds): ?array
    {
        $ids = array_values(array_filter($appIds, static fn (string $id): bool => ctype_digit($id)));

        if ($ids === []) {
            return [];
        }

        $response = Http::get('https://api.steampowered.com/IStoreBrowseService/GetItems/v1/?' . http_build_query([
            'input_json' => json_encode([
                'ids'          => array_map(static fn (string $id): array => ['appid' => (int) $id], $ids),
                'context'      => ['language' => 'english', 'country_code' => 'US'],
                'data_request' => ['include_assets' => true, 'include_release' => true, 'include_basic_info' => true],
            ]),
        ]));
        $items = Http::json($response)['response']['store_items'] ?? null;

        if ((int) $response['status'] !== 200 || !is_array($items)) {
            return null;
        }

        $out = [];

        foreach ($items as $item) {
            if ((int) ($item['success'] ?? 0) === 1 && isset($item['appid'])) {
                $out[(string) $item['appid']] = [
                    'title'    => (string) ($item['name'] ?? ''),
                    'unlisted' => !empty($item['unlisted']),
                    'release'  => self::glanceRelease(is_array($item['release'] ?? null) ? $item['release'] : []),
                    'images'   => self::assetImages(is_array($item['assets'] ?? null) ? $item['assets'] : []),
                ];
            }
        }

        return $out;
    }

    /**
     * A store item's artwork addresses by kind. Steam puts new or replaced
     * art in a folder named by its hash, so another path means another
     * image; older apps still keep files at fixed names, and only those
     * have a logo at logo.png (the store items do not list logos).
     *
     * @return array<string,string> kind => URL
     */
    public static function assetImages(array $assets): array
    {
        $format = (string) ($assets['asset_url_format'] ?? '');

        if (!str_contains($format, '${FILENAME}')) {
            return [];
        }

        $files = [
            'header'   => $assets['header'] ?? null,
            'capsule'  => $assets['small_capsule'] ?? null,
            'portrait' => $assets['library_capsule_2x'] ?? $assets['library_capsule'] ?? null,
            'hero'     => $assets['library_hero'] ?? null,
        ];

        if (is_string($files['hero']) && !str_contains($files['hero'], '/')) {
            $files['logo'] = 'logo.png';
        }

        $images = [];

        foreach ($files as $kind => $file) {
            if (is_string($file) && $file !== '') {
                $images[$kind] = self::ASSET_BASE . str_replace('${FILENAME}', $file, $format);
            }
        }

        return $images;
    }

    /**
     * A store item's release as date and precision: an exact date, a month,
     * a year (a quarter is a year, as "Q1 2027" parses), or unknown ("coming
     * soon", "to be announced"). Steam's dates are its own (Pacific) days.
     *
     * @return array{date:?string, precision:string}
     */
    public static function glanceRelease(array $release): array
    {
        $at = isset($release['steam_release_date']) ? (int) $release['steam_release_date'] : null;
        $display = empty($release['is_coming_soon']) ? 'date_full' : (string) ($release['coming_soon_display'] ?? '');

        if ($at === null || !str_starts_with($display, 'date_')) {
            return ['date' => null, 'precision' => 'unknown'];
        }

        $day = (new DateTimeImmutable('@' . $at))->setTimezone(new DateTimeZone('America/Los_Angeles'));

        return match ($display) {
            'date_full'  => ['date' => $day->format('Y-m-d'), 'precision' => 'day'],
            'date_month' => ['date' => $day->format('Y-m-01'), 'precision' => 'month'],
            default      => ['date' => $day->format('Y-01-01'), 'precision' => 'year'],
        };
    }

    /** An artwork address without its ?t= stamp: the same path is the same image. */
    public static function samePath(?string $a, ?string $b): bool
    {
        return $a !== null && $b !== null && strtok($a, '?') === strtok($b, '?');
    }
}
