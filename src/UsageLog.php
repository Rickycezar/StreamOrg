<?php
declare(strict_types=1);

/**
 * Records how StreamOrg is used, for Administration → Usage: one row per
 * signed-in person, area and day counting their page views (no addresses,
 * no paths beyond the area), and daily counters for requests without a
 * session, such as a game asking for its players' looks.
 *
 * Recording never gets in the way of a page: any failure is ignored. Rows
 * older than KEEP_DAYS are dropped by the hourly job (bin/usage_rollup.php).
 */
final class UsageLog
{
    /** How long the log is kept. */
    public const KEEP_DAYS = 400;

    /** First path segments (or first two) that are areas of their own; anything else counts as "other". */
    private const AREAS = [
        ''              => 'home',
        'dashboard'     => 'home',
        'content'       => 'planning',
        'collabs'       => 'planning',
        'streamers'     => 'planning',
        'negotiations'  => 'planning',
        'embargoes'     => 'planning',
        'vault'         => 'vault',
        'keys'          => 'vault',
        'giveaways'     => 'giveaways',
        'prizes'        => 'giveaways',
        'bot'           => 'bot',
        'overlays'      => 'overlays',
        'media-library' => 'overlays',
        'stats'         => 'stats',
        'events'        => 'stats',
        'unfollows'     => 'stats',
        'catalog'       => 'catalog',
        'profile'       => 'profile',
        'preferences'   => 'profile',
        'notifications' => 'profile',
        'support'       => 'support',
        'help'          => 'support',
        'admin'         => 'admin',
        'me'            => 'viewer',
        'viewer'        => 'viewer',
        'player'        => 'viewer',
        'giveaway'      => 'viewer',
        'claim'         => 'viewer',
        'me/game'       => 'game',
    ];

    /** Every area the log can hold, in the order the screens list them. */
    public const AREA_LIST = ['home', 'planning', 'vault', 'giveaways', 'bot', 'overlays', 'stats', 'catalog', 'profile', 'support', 'viewer', 'game', 'admin', 'other'];

    /** The area a path belongs to. */
    public static function area(string $path): string
    {
        $parts = explode('/', strtolower(trim($path, '/')));

        return self::AREAS[$parts[0] . '/' . ($parts[1] ?? '')] ?? self::AREAS[$parts[0]] ?? 'other';
    }

    /**
     * Counts this request as a page view, after it was answered: only a
     * GET that ended as an HTML page (status 200), by someone signed in.
     */
    public static function recordPage(string $method, string $path): void
    {
        if ($method !== 'GET' || http_response_code() !== 200 || !empty($_SERVER['HTTP_TURBO_FRAME'])) {
            return;
        }

        foreach (headers_list() as $header) {
            if (stripos($header, 'content-type:') === 0 && stripos($header, 'text/html') === false) {
                return;
            }
        }

        try {
            $userId   = Auth::id();
            $viewerId = $userId === null ? (int) (Viewers::current()['id'] ?? 0) : 0;

            if ($userId === null && $viewerId === 0) {
                return;
            }

            self::hit($userId, $viewerId ?: null, self::area($path));
        } catch (Throwable) {
        }
    }

    /** Adds a page view for a person (exactly one of the two ids) in an area today. */
    public static function hit(?int $userId, ?int $viewerId, string $area): void
    {
        $pdo = Database::connection();

        $pdo->prepare(
            'INSERT INTO usage_days (day, user_id, viewer_id, area, hits) VALUES (current_date, ?, ?, ?, 1)
             ON CONFLICT (day, (coalesce(user_id, 0)), (coalesce(viewer_id, 0)), area) DO UPDATE SET hits = usage_days.hits + 1'
        )->execute([$userId, $viewerId, $area]);
    }

    /** Adds to a daily counter: $hits requests asking about $items things. */
    public static function count(string $kind, string $ref = '', int $items = 0): void
    {
        try {
            Database::connection()->prepare(
                'INSERT INTO usage_counters (day, kind, ref, hits, items) VALUES (current_date, ?, ?, 1, ?)
                 ON CONFLICT (day, kind, ref) DO UPDATE SET hits = usage_counters.hits + 1, items = usage_counters.items + excluded.items'
            )->execute([$kind, mb_substr($ref, 0, 80), max(0, $items)]);
        } catch (Throwable) {
        }
    }

    /** Drops what is older than KEEP_DAYS. */
    public static function prune(): void
    {
        $pdo = Database::connection();
        $pdo->exec('DELETE FROM usage_days WHERE day < current_date - ' . self::KEEP_DAYS);
        $pdo->exec('DELETE FROM usage_counters WHERE day < current_date - ' . self::KEEP_DAYS);
    }
}
