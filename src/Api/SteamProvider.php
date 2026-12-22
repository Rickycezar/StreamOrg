<?php
declare(strict_types=1);

/**
 * Steam's public storefront endpoints. No API key exists for these, which
 * is why this provider is available by default.
 */
final class SteamProvider extends Provider
{
    /** The longest news text kept; a whole post usually fits. */
    private const NEWS_MAX = 20000;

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
     * A game's latest official news post (its community announcements),
     * as plain text: BBCode, HTML and image placeholders taken out, its
     * paragraphs kept as line breaks, cut at a word near 600 characters
     * (Steam's own cut drops the paragraph marks, so the whole post is
     * read).
     *
     * @return ?array{title:string, url:string, date:string, excerpt:string} null when it has none
     * @throws RuntimeException when Steam does not answer
     */
    public static function news(string $appId): ?array
    {
        $payload = Http::json(Http::get(
            'https://api.steampowered.com/ISteamNews/GetNewsForApp/v2/?format=json&count=1&maxlength=0&feeds=steam_community_announcements&appid=' . rawurlencode($appId)
        ));

        if (!is_array($payload) || !isset($payload['appnews'])) {
            throw new RuntimeException('Steam news did not answer for app ' . $appId);
        }

        $item = $payload['appnews']['newsitems'][0] ?? null;

        if (!is_array($item) || trim((string) ($item['title'] ?? '')) === '') {
            return null;
        }

        $text = self::newsText((string) ($item['contents'] ?? ''));

        return [
            'title'   => trim((string) $item['title']),
            'url'     => isset($item['gid']) ? 'https://store.steampowered.com/news/app/' . rawurlencode($appId) . '/view/' . rawurlencode((string) $item['gid']) : (string) ($item['url'] ?? ''),
            'date'    => gmdate(DATE_ATOM, (int) ($item['date'] ?? time())),
            'text'    => $text,
        ];
    }

    /**
     * A news post's text as plain text: BBCode and HTML tags (with or
     * without attributes) and image placeholders taken out, paragraphs kept
     * as line breaks, list items as "• " lines, cut at a word only when it
     * is longer than NEWS_MAX.
     */
    public static function newsText(string $text): string
    {
        $text = (string) preg_replace('~\[img[^\]]*\].*?\[/img\]|\{STEAM_CLAN_IMAGE\}\S*~is', ' ', $text);
        $text = (string) preg_replace('~<li\b[^>]*>|\[\*\]~i', "\n• ", $text);
        $text = (string) preg_replace('~</?(?:p|br|div|ul|ol|h\d|hr|table|tr)\b[^>]*>|\[/?(?:p|br|list|olist|h\d|hr|table|tr|quote)\b[^\]]*\]~i', "\n", $text);
        $text = (string) preg_replace('~<[^>]*>|\[/?[a-z][a-z0-9]*(?:[ =][^\]]*)?\]~i', '', $text);
        $text = html_entity_decode($text, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $text = (string) preg_replace(['/[ \t\x{00A0}]+/u', '/ *\n */', '/\n{3,}/', '/\n\n(?=• )/u'], [' ', "\n", "\n\n", "\n"], $text);
        $text = trim($text);

        if (mb_strlen($text) > self::NEWS_MAX) {
            $cut  = mb_substr($text, 0, self::NEWS_MAX);
            $text = rtrim(mb_substr($cut, 0, max(self::NEWS_MAX - 200, (int) mb_strrpos($cut, ' '))), " ,.;:\n") . '…';
        }

        return $text;
    }

    /**
     * A game's price on Steam now, in a country's store (asked on demand,
     * never stored), with its developers and publishers from the same
     * answer.
     *
     * @return ?array{price:?string, regular:?string, discount:int, free:bool, developers:list<string>, publishers:list<string>} null when Steam has no such app
     * @throws RuntimeException when Steam does not answer
     */
    public static function price(string $appId, string $country): ?array
    {
        $payload = Http::json(Http::get(
            'https://store.steampowered.com/api/appdetails?appids=' . rawurlencode($appId) . '&cc=' . rawurlencode(strtolower($country)) . '&l=english'
        ));

        if (!is_array($payload)) {
            throw new RuntimeException('Steam did not answer for app ' . $appId);
        }

        $entry = $payload[$appId] ?? reset($payload);

        if (!is_array($entry) || empty($entry['success']) || !isset($entry['data'])) {
            return null;
        }

        $data  = $entry['data'];
        $price = $data['price_overview'] ?? null;

        return [
            'price'      => is_array($price) ? (string) ($price['final_formatted'] ?? '') : null,
            'regular'    => is_array($price) && (int) ($price['discount_percent'] ?? 0) > 0 ? (string) ($price['initial_formatted'] ?? '') : null,
            'discount'   => is_array($price) ? (int) ($price['discount_percent'] ?? 0) : 0,
            'free'       => !empty($data['is_free']),
            'developers' => array_values(array_filter(array_map('strval', $data['developers'] ?? []))),
            'publishers' => array_values(array_filter(array_map('strval', $data['publishers'] ?? []))),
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
