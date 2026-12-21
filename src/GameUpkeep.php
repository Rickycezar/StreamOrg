<?php
declare(strict_types=1);

/**
 * Administration → Games → Actions: the catalogue's bulk upkeep, run in
 * small steps from the page (each step a short request, with a progress
 * bar), so nothing runs for minutes at once and no provider is flooded.
 *
 * - dates: games without an exact release date, or with one still to
 *   come, asked again; a game whose date changed gets its new details and
 *   its users' release embargoes follow.
 * - artwork: every game's artwork, downloading only what changed.
 * - convert: games added by hand linked to their sure Steam match.
 * - categories: Twitch categories looked up for games with the stand-in.
 *
 * Dates and artwork first glance at many games per call (Steam's store
 * items, 100 at a time; IGDB, all at once). Dates then fetch in full only
 * the games whose date changed, a few seconds apart (Steam allows about
 * 200 detail calls in 5 minutes); artwork downloads only the images whose
 * address changed, straight from the image servers, with no further API
 * call. Three failures in a row stop the run (a provider slowing down); it
 * can be run again later. The run's state lives in the administrator's
 * session.
 */
final class GameUpkeep
{
    public const ACTIONS = ['dates', 'artwork', 'convert', 'categories'];

    /** Games worked on per step, so a step stays around ten seconds at most. */
    private const PER_STEP = ['dates' => 3, 'convert' => 3, 'artwork' => 6, 'categories' => 8];

    /** Time between two games (API calls for dates and converting; image downloads for artwork), across steps. */
    private const GAP_MS = ['dates' => 2000, 'convert' => 2000, 'artwork' => 300];

    /** Failed fetches in a row that stop the run. */
    private const FAIL_LIMIT = 3;

    /** Most changed games listed in the result. */
    private const LIST_MAX = 60;

    private const SESSION = 'game_upkeep';

    /** A game picked for a key or content is looked at again at most this often. */
    public const TOUCH_HOURS = 24;

    /** SQL: the games each glancing action looks at. */
    private const SCOPES = [
        'dates'   => "source_provider IN ('steam', 'igdb') AND source_ref IS NOT NULL
                      AND (release_precision <> 'day' OR release_date IS NULL OR release_date >= CURRENT_DATE - 1)",
        'artwork' => "source_provider IN ('steam', 'igdb') AND source_ref IS NOT NULL",
    ];

    /**
     * How many games each action would look at now.
     *
     * @return array<string, int>
     */
    public static function counts(PDO $pdo): array
    {
        return [
            'dates'      => (int) $pdo->query('SELECT count(*) FROM games WHERE ' . self::SCOPES['dates'])->fetchColumn(),
            'artwork'    => (int) $pdo->query('SELECT count(*) FROM games WHERE ' . self::SCOPES['artwork'])->fetchColumn(),
            'convert'    => (int) $pdo->query('SELECT count(*) FROM games WHERE source_provider IS NULL')->fetchColumn(),
            'categories' => TwitchCategories::defaults($pdo),
        ];
    }

    /**
     * One step of an action ($start begins it again): what it did and how
     * far the run is.
     *
     * @return array{ok:bool, done:bool, progress:float, status:string, summary:?string, changed:list<string>, failed:list<string>, gone:list<string>, error:?string}
     */
    public static function step(PDO $pdo, string $action, bool $start): array
    {
        if (!in_array($action, self::ACTIONS, true)) {
            throw new UserError(__('ui.message.invalid_input'));
        }

        $state = $start ? self::begin($pdo, $action) : ($_SESSION[self::SESSION][$action] ?? self::begin($pdo, $action));

        match (true) {
            $state['done']               => null,
            $action === 'categories'     => self::categoriesStep($pdo, $state),
            $state['scan'] !== []        => self::scanStep($pdo, $action, $state),
            $state['due'] !== []         => self::fetchStep($pdo, $action, $state),
            default                      => $state['done'] = true,
        };

        if (!$state['done'] && $state['scan'] === [] && $state['due'] === [] && $action !== 'categories') {
            $state['done'] = true;
        }

        $_SESSION[self::SESSION][$action] = $state;

        return self::report($action, $state);
    }

    /** A fresh run: the games to glance at (or, to convert, the games to do). */
    private static function begin(PDO $pdo, string $action): array
    {
        $state = [
            'scan' => [], 'due' => [], 'units' => 0, 'worked' => 0, 'checked' => 0, 'same' => 0, 'gone' => 0,
            'changed' => [], 'failed' => [], 'goneTitles' => [], 'fails' => 0, 'stopped' => false, 'done' => false, 'last' => 0.0, 'found' => 0,
        ];

        if (isset(self::SCOPES[$action])) {
            $state['scan'] = $pdo->query('SELECT id, source_provider AS provider, source_ref AS ref FROM games WHERE ' . self::SCOPES[$action] . ' ORDER BY id')->fetchAll();
            $state['units'] = (int) ceil(count(array_filter($state['scan'], static fn (array $g): bool => $g['provider'] === 'steam')) / SteamProvider::GLANCE_BATCH)
                + (array_filter($state['scan'], static fn (array $g): bool => $g['provider'] === 'igdb') !== [] ? 1 : 0);
        } elseif ($action === 'convert') {
            $state['due'] = $pdo->query('SELECT id, title FROM games WHERE source_provider IS NULL ORDER BY title')->fetchAll();
            $state['units'] = count($state['due']);
        } else {
            $state['units'] = max(1, TwitchCategories::defaults($pdo));
        }

        return $state;
    }

    /**
     * Glances at the next batch: Steam games 100 at a time, IGDB ones all
     * at once; the ones whose date differs from what is stored are queued
     * for a full fetch, the ones with changed artwork for its download.
     */
    private static function scanStep(PDO $pdo, string $action, array &$state): void
    {
        $provider = $state['scan'][0]['provider'];
        $take     = $provider === 'steam' ? SteamProvider::GLANCE_BATCH : count($state['scan']);
        $batch    = [];

        foreach ($state['scan'] as $i => $game) {
            if ($game['provider'] === $provider && count($batch) < $take) {
                $batch[] = $game;
                unset($state['scan'][$i]);
            }
        }

        $state['scan'] = array_values($state['scan']);
        $refs   = array_map(static fn (array $g): string => (string) $g['ref'], $batch);
        $glance = $provider === 'steam' ? SteamProvider::glance($refs) : (IgdbProvider::forTwitch()?->glance($refs) ?? []);
        $state['worked']++;

        if ($glance === null) {
            $state['scan'] = [];
            $state['stopped'] = true;
            $state['done'] = true;

            return;
        }

        $stored = self::stored($pdo, array_map(static fn (array $g): int => (int) $g['id'], $batch));

        if ($provider === 'steam') {
            $delisted = $listed = [];

            foreach ($batch as $game) {
                $seen = $glance[(string) $game['ref']] ?? null;

                if ($seen === null || $seen['unlisted']) {
                    $delisted[] = (int) $game['id'];
                } else {
                    $listed[] = (int) $game['id'];
                }
            }

            self::markDelisted($pdo, $delisted, $listed);
        }

        foreach ($batch as $game) {
            $state['checked']++;
            $now = $glance[(string) $game['ref']] ?? null;
            $was = $stored[(int) $game['id']] ?? null;

            if ($now === null || $was === null) {
                $state['gone']++;
                $state['goneTitles'][] = $was['title'] ?? '#' . $game['id'];
                continue;
            }

            $images = $action === 'artwork' ? self::changedImages($was['images'], self::images($provider, $now)) : [];

            if ($action === 'artwork' ? $images !== [] : self::releaseChanged($was['date'], $was['precision'], self::releaseOf($provider, $now))) {
                $state['due'][] = ['id' => (int) $game['id'], 'title' => $was['title'], 'images' => $images];
                $state['units']++;
            } else {
                $state['same']++;
            }
        }
    }

    /**
     * What is stored for these games: title, release, and the artwork
     * address each kind was downloaded from (with whether the file is
     * still there).
     *
     * @param list<int> $ids
     * @return array<int, array{title:string, date:?string, precision:string, images:array<string, ?string>}>
     */
    private static function stored(PDO $pdo, array $ids): array
    {
        $stmt = $pdo->prepare(
            "SELECT g.id, g.title, g.release_date, g.release_precision,
                    coalesce(json_object_agg(i.kind, i.source_url || '|' || i.path) FILTER (WHERE i.kind IS NOT NULL), '{}') AS images
               FROM games g LEFT JOIN game_images i ON i.game_id = g.id
              WHERE g.id = ANY(CAST(? AS bigint[]))
              GROUP BY g.id"
        );
        $stmt->execute(['{' . implode(',', $ids) . '}']);
        $out = [];

        foreach ($stmt->fetchAll() as $r) {
            $images = [];

            foreach (json_decode((string) $r['images'], true) ?: [] as $kind => $both) {
                [$url, $path] = explode('|', (string) $both, 2) + [1 => ''];
                $images[$kind] = is_file(GameImages::absolute($path)) ? $url : null;
            }

            $out[(int) $r['id']] = ['title' => (string) $r['title'], 'date' => $r['release_date'], 'precision' => (string) $r['release_precision'], 'images' => $images];
        }

        return $out;
    }

    /** A glanced game's artwork addresses by kind. */
    private static function images(string $provider, array $now): array
    {
        if ($provider === 'steam') {
            return $now['images'];
        }

        return $now['cover'] !== null ? ['portrait' => 'https://images.igdb.com/igdb/image/upload/t_cover_big_2x/' . $now['cover'] . '.jpg'] : [];
    }

    /** @return array{date:?string, precision:string} a glanced game's release */
    private static function releaseOf(string $provider, array $now): array
    {
        return $provider === 'steam' ? $now['release'] : ['date' => $now['release_date'], 'precision' => $now['release_date'] !== null ? 'day' : 'unknown'];
    }

    /**
     * The artwork to download: kinds the store lists at another path than
     * the one stored (the ?t= stamp aside), or whose file is missing.
     *
     * @param array<string, ?string> $stored kind => source address (null: file missing)
     * @param array<string, string> $now kind => address the store lists
     * @return array<string, string>
     */
    public static function changedImages(array $stored, array $now): array
    {
        return array_filter($now, static fn (string $url, string $kind): bool => !SteamProvider::samePath($stored[$kind] ?? null, $url), ARRAY_FILTER_USE_BOTH);
    }

    /**
     * Whether a release moved: another precision, or another day (a day's
     * slack for time zones), month or year. An exact day is never replaced
     * by a vaguer date (as GameCatalog::importFromProvider keeps it), so
     * that is no change.
     *
     * @param array{date:?string, precision:string} $now
     */
    public static function releaseChanged(?string $date, string $precision, array $now): bool
    {
        if ($precision === 'day' && $now['precision'] !== 'day') {
            return false;
        }

        if ($precision !== $now['precision']) {
            return true;
        }

        if ($precision === 'unknown' || $date === null || $now['date'] === null) {
            return ($date === null) !== ($now['date'] === null);
        }

        return match ($precision) {
            'day'   => abs((new DateTimeImmutable($date))->diff(new DateTimeImmutable($now['date']))->days) > 1,
            'month' => substr($date, 0, 7) !== substr($now['date'], 0, 7),
            default => substr($date, 0, 4) !== substr($now['date'], 0, 4),
        };
    }

    /**
     * Fetches the next few queued games in full, FETCH_GAP_MS apart; for
     * dates, the users' automatic release embargoes follow a new exact
     * date. Converting links a game by hand to its Steam match instead.
     */
    private static function fetchStep(PDO $pdo, string $action, array &$state): void
    {
        $steam = $action === 'convert' ? Providers::get('steam') : null;

        foreach (array_splice($state['due'], 0, self::PER_STEP[$action]) as $game) {
            $wait = (int) (self::GAP_MS[$action] - (microtime(true) - $state['last']) * 1000);

            if ($wait > 0) {
                usleep($wait * 1000);
            }

            $state['last'] = microtime(true);
            $state['worked']++;

            try {
                $line = match ($action) {
                    'convert' => self::convertOne($pdo, $steam, $game),
                    'artwork' => self::artworkOne($pdo, $game, $state),
                    default   => self::refreshOne((int) $game['id']),
                };
                $state['fails'] = 0;

                if ($line !== null && count($state['changed']) < self::LIST_MAX) {
                    $state['changed'][] = $line;
                }

                $state['found'] += $line !== null ? 1 : 0;
            } catch (Throwable $e) {
                ErrorLog::note("game upkeep {$action} #{$game['id']}: " . $e->getMessage());
                $state['failed'][] = (string) $game['title'];
                $state['fails']++;

                if ($state['fails'] >= self::FAIL_LIMIT) {
                    $state['due'] = [];
                    $state['stopped'] = true;
                    $state['done'] = true;

                    return;
                }
            }
        }
    }

    /**
     * Fetches one game again, its date changed; the users' automatic release
     * embargoes follow a new exact date. The line to list, or null when the
     * full details said otherwise.
     */
    private static function refreshOne(int $gameId): ?string
    {
        return Database::transaction(static function (PDO $tx) use ($gameId): ?string {
            $stmt = $tx->prepare('SELECT source_provider, source_ref, release_date, release_precision FROM games WHERE id = ?');
            $stmt->execute([$gameId]);
            $was = $stmt->fetch();
            $provider = $was['source_provider'] === 'igdb' ? IgdbProvider::forTwitch() : Providers::get((string) $was['source_provider']);

            if ($provider === null || !$provider->isAvailable()) {
                throw new RuntimeException('provider unavailable');
            }

            $now = GameCatalog::importFromProvider($tx, $provider, (string) $was['source_ref'], false);

            if ($now['precision'] === 'day' && $now['release'] !== null) {
                $tx->prepare("UPDATE game_embargoes SET lifts_at = ? WHERE game_id = ? AND kind = 'release' AND source = 'release_date'")
                    ->execute([$now['release'], $gameId]);
            }

            $from = self::release($was['release_date'], (string) $was['release_precision']);
            $to   = self::release($now['release'], $now['precision']);

            return $from === $to ? null : $now['title'] . ': ' . $from . ' → ' . $to;
        });
    }

    /**
     * Downloads one game's changed artwork; its line, or null when nothing
     * came. An image that would not download is listed as failed without
     * stopping the run: some games simply have no logo.
     */
    private static function artworkOne(PDO $pdo, array $game, array &$state): ?string
    {
        $result = GameImages::sync($pdo, (int) $game['id'], $game['images']);

        if ($result['failed'] !== []) {
            $state['failed'][] = $game['title'] . ' (' . self::kinds($result['failed']) . ')';
        }

        return $result['downloaded'] === [] ? null : $game['title'] . ' (' . self::kinds($result['downloaded']) . ')';
    }

    /** @param list<string> $kinds artwork kinds, as people read them */
    private static function kinds(array $kinds): string
    {
        return implode(', ', array_map(static fn (string $kind): string => __('ui.game_actions.kind_' . $kind), $kinds));
    }

    /** Links one game added by hand to its sure Steam match; its line, or null when there is none. */
    private static function convertOne(PDO $pdo, ?Provider $steam, array $game): ?string
    {
        if ($steam === null || !$steam->isAvailable()) {
            throw new RuntimeException('Steam unavailable');
        }

        $appId = GameCatalog::steamFor($pdo, (int) $game['id']);

        if ($appId === null) {
            return null;
        }

        $done = Database::transaction(static fn (PDO $tx): array => GameCatalog::attach($tx, (int) $game['id'], $steam, $appId));

        return (string) $done['title'];
    }

    /** One batch of Twitch category look-ups (TwitchCategories::fillMissing). */
    private static function categoriesStep(PDO $pdo, array &$state): void
    {
        $result = TwitchCategories::fillMissing($pdo, true, self::PER_STEP['categories']);
        $state['worked'] += $result['checked'];
        $state['checked'] += $result['checked'];
        $state['found'] += $result['found'];
        $state['left'] = $result['left'];
        $state['done'] = $result['checked'] === 0 || $result['left'] === 0;
    }

    /**
     * Whether a picked game is due for its quiet update (see touch): from
     * a store, and not looked at within TOUCH_HOURS.
     */
    public static function touchDue(PDO $pdo, int $gameId): bool
    {
        $stmt = $pdo->prepare(
            "SELECT 1 FROM games WHERE id = ? AND source_provider IN ('steam', 'igdb') AND source_ref IS NOT NULL
                AND (source_synced_at IS NULL OR source_synced_at < now() - make_interval(hours => ?))"
        );
        $stmt->execute([$gameId, self::TOUCH_HOURS]);

        return $stmt->fetchColumn() !== false;
    }

    /**
     * The quiet update of one game picked for a key or content (run by
     * bin/touch_game.php, away from the page): one glance at its store,
     * then only what changed. A new name or release date fetches the game
     * in full (users' release embargoes follow an exact date); changed
     * artwork is downloaded; otherwise nothing more is asked. The game is
     * claimed first, so two picks at once update it once.
     *
     * @return list<string> what changed: title, release, artwork, unlisted
     */
    public static function touch(PDO $pdo, int $gameId): array
    {
        $claim = $pdo->prepare(
            "UPDATE games SET source_synced_at = now()
              WHERE id = ? AND source_provider IN ('steam', 'igdb') AND source_ref IS NOT NULL
                AND (source_synced_at IS NULL OR source_synced_at < now() - make_interval(hours => ?))
          RETURNING source_provider, source_ref"
        );
        $claim->execute([$gameId, self::TOUCH_HOURS]);
        $game = $claim->fetch();

        if ($game === false) {
            return [];
        }

        $provider = (string) $game['source_provider'];
        $ref      = (string) $game['source_ref'];
        $glance   = $provider === 'steam' ? SteamProvider::glance([$ref]) : IgdbProvider::forTwitch()?->glance([$ref]);

        if ($glance === null) {
            throw new RuntimeException("{$provider} did not answer");
        }

        $now = $glance[$ref] ?? null;
        $was = self::stored($pdo, [$gameId])[$gameId] ?? null;

        if ($provider === 'steam') {
            self::markDelisted($pdo, $now === null || !empty($now['unlisted']) ? [$gameId] : [], $now === null ? [] : [$gameId]);
        }

        if ($now === null || $was === null) {
            ErrorLog::note("game #{$gameId} ({$provider} {$ref}) is not listed by its store anymore");

            return [];
        }

        $changed = [];

        if ($now['title'] !== '' && GameCatalog::title($now['title']) !== $was['title']) {
            $changed[] = 'title';
        }

        if (self::releaseChanged($was['date'], $was['precision'], self::releaseOf($provider, $now))) {
            $changed[] = 'release';
        }

        $images = self::changedImages($was['images'], self::images($provider, $now));

        if ($changed !== []) {
            self::refreshOne($gameId);
        }

        if ($images !== [] && GameImages::sync($pdo, $gameId, $images)['downloaded'] !== []) {
            $changed[] = 'artwork';
        }

        if (!empty($now['unlisted'])) {
            $changed[] = 'unlisted';
        }

        return $changed;
    }

    /**
     * Keeps games' "delisted" mark current: set (once, keeping since when)
     * for games their store hides or no longer lists, cleared for the
     * listed ones.
     *
     * @param list<int> $delisted
     * @param list<int> $listed
     */
    private static function markDelisted(PDO $pdo, array $delisted, array $listed): void
    {
        $pdo->prepare('UPDATE games SET store_delisted_at = coalesce(store_delisted_at, now()) WHERE id = ANY(CAST(? AS bigint[])) AND store_delisted_at IS NULL')
            ->execute(['{' . implode(',', $delisted) . '}']);
        $pdo->prepare('UPDATE games SET store_delisted_at = NULL WHERE id = ANY(CAST(? AS bigint[])) AND store_delisted_at IS NOT NULL')
            ->execute(['{' . implode(',', $listed) . '}']);
    }

    /** A release as people read it: the day, the month, the year, or "no date". */
    private static function release(?string $date, string $precision): string
    {
        if ($date === null || $precision === 'unknown') {
            return __('ui.game_actions.no_date');
        }

        return match ($precision) {
            'day'   => fmt_date($date),
            'month' => date('m/Y', (int) strtotime($date)),
            default => substr($date, 0, 4),
        };
    }

    /** The step's answer for the page. */
    private static function report(string $action, array $state): array
    {
        $A = static fn (string $key): string => __('ui.game_actions.' . $key);
        $progress = $state['done'] ? 1.0 : min(0.99, $state['worked'] / max(1, $state['units']));

        $status = match (true) {
            $state['done']        => '',
            $action === 'categories' => sprintf($A('status_categories'), StatsView::num($state['left'] ?? 0)),
            $state['scan'] !== [] => sprintf($A('status_glance'), StatsView::num($state['checked'])),
            default               => sprintf($A('status_fetch'), StatsView::num(count($state['due']))),
        };

        $summary = null;

        if ($state['done']) {
            $summary = match ($action) {
                'dates'      => sprintf($A('done_dates'), StatsView::num($state['checked']), StatsView::num($state['found'])),
                'artwork'    => sprintf($A('done_artwork'), StatsView::num($state['checked']), StatsView::num($state['found'])),
                'convert'    => sprintf($A('done_convert'), StatsView::num($state['worked']), StatsView::num($state['found'])),
                default      => sprintf($A('done_categories'), StatsView::num($state['checked']), StatsView::num($state['found'])),
            };

            if ($state['gone'] > 0) {
                $summary .= ' ' . ($state['gone'] === 1 ? $A('done_gone_one') : sprintf($A('done_gone'), StatsView::num($state['gone'])));
            }

            if ($state['stopped']) {
                $summary .= ' ' . $A('stopped');
            }
        }

        return [
            'ok'       => true,
            'done'     => $state['done'],
            'progress' => round($progress, 3),
            'status'   => $status,
            'summary'  => $summary,
            'changed'  => $state['done'] ? $state['changed'] : [],
            'failed'   => $state['done'] ? $state['failed'] : [],
            'gone'     => $state['done'] ? $state['goneTitles'] : [],
            'error'    => null,
        ];
    }
}
