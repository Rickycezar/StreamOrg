<?php
declare(strict_types=1);

/**
 * Keeps planned content in step with what the Twitch channel is doing.
 *
 * Fed by TwitchEventSub with three facts — the channel went online, went
 * offline, or changed category — and applies these rules:
 *
 * - Category change while live: live content whose games do not include
 *   the new category is finished. If nothing is left live, the content
 *   planned for the session that matches the category starts. When
 *   nothing matches the streamer is between games (chatting, say), and
 *   the next change is checked the same way.
 * - Content planned inside the stream on air (PlannedStreams::onAir) is
 *   tried before the rest of the session's.
 * - Online: the current category is checked as above.
 * - Offline: live content is finished, and content planned for the
 *   session that never happened goes back to the undated backlog.
 *   Content planned for later the same day stays: there may be a second
 *   stream.
 *
 * "The session" runs from the start of the day the stream went live to
 * the end of the current day, in the user's time zone, so a stream that
 * crosses midnight still finds the evening's plans.
 *
 * A content that starts this way and was never sent to Twitch through
 * StreamOrg gets its title and tags sent on its own, and the chat bot is
 * woken to pin its fixed message. When a category change ends a content
 * and starts no other, the channel gets its stream's title and tags back
 * (TwitchPush::handBack) and the bot the stream's fixed message.
 *
 * Every action is written to twitch_live_log.
 *
 * Overrun (see overrun(), every minute): a content still live past its
 * planned end grows to a little past now, the contents after it in its
 * stream move later one after another, and the streams after it are
 * pushed later as far as needed.
 */
final class LiveTracker
{
    /** How far past now an overrunning content is planned to end, in minutes (then rounded up to 5). */
    public const OVERRUN_AHEAD = 5;

    /** Twitch's own "Just Chatting" category: matches content without games. */
    public const JUST_CHATTING = '509658';

    /** @var list<array{int, int, DateTimeImmutable}> content started in the current transaction, for afterCommit() */
    private static array $started = [];

    /** @var list<array{int, int, DateTimeImmutable, DateTimeImmutable}> content finished with nothing after it, for afterCommit(): user, content, when, live since */
    private static array $ended = [];

    /**
     * What waits for the transaction to be committed, so Twitch is never
     * called while the connection is locked: content that started and
     * was never sent to Twitch gets its title and tags sent, a channel
     * left between contents gets its stream's back, and the chat bot is
     * woken to pin the right fixed message. Call it after the commit.
     */
    public static function afterCommit(): void
    {
        $started       = self::$started;
        $ended         = self::$ended;
        self::$started = [];
        self::$ended   = [];

        foreach ($started as [$userId, $streamId, $at]) {
            self::sendUnsent($userId, $streamId, $at);
            ChatBot::wakePins($userId);
        }

        foreach ($ended as [$userId, $streamId, $at, $since]) {
            self::handBack($userId, $streamId, $at, $since);
            ChatBot::wakePins($userId);
        }
    }

    /** Whether afterCommit() has anything to do. */
    public static function hasPending(): bool
    {
        return self::$started !== [] || self::$ended !== [];
    }

    /** Forgets what afterCommit() would do (the transaction was rolled back). */
    public static function discard(): void
    {
        self::$started = [];
        self::$ended   = [];
    }

    public static function online(int $userId, DateTimeImmutable $at, ?string $categoryId = null, ?string $categoryName = null): void
    {
        $conn = self::lockConnection($userId);

        if ($conn === null) {
            return;
        }

        if ($categoryId !== null && $categoryId !== '') {
            $conn['category_id']   = $categoryId;
            $conn['category_name'] = (string) $categoryName;
        }

        Database::connection()->prepare(
            'UPDATE twitch_connections SET is_live = true, live_since = ?, category_id = ?, category_name = ? WHERE user_id = ?'
        )->execute([$at->format(DATE_ATOM), $conn['category_id'], $conn['category_name'], $userId]);

        self::log($userId, 'online', null, $conn['category_name'], $at);

        if (!empty($conn['category_id'])) {
            self::follow($userId, (string) $conn['category_id'], (string) $conn['category_name'], $at, $at);
        }
    }

    public static function categoryChanged(int $userId, string $categoryId, string $categoryName, DateTimeImmutable $at): void
    {
        $conn = self::lockConnection($userId);

        if ($conn === null || $categoryId === '') {
            return;
        }

        $changed = $conn['category_id'] !== $categoryId;

        Database::connection()->prepare(
            'UPDATE twitch_connections SET category_id = ?, category_name = ? WHERE user_id = ?'
        )->execute([$categoryId, $categoryName, $userId]);

        if (!$changed || !$conn['is_live']) {
            return;
        }

        self::log($userId, 'category', null, $categoryName, $at);

        $since = $conn['live_since'] !== null ? new DateTimeImmutable($conn['live_since']) : $at;
        self::follow($userId, $categoryId, $categoryName, $at, $since);
    }

    /**
     * Every live content past (or about to pass) its planned end: it grows
     * to OVERRUN_AHEAD minutes past now, and what comes after it moves
     * later (see overrunOne). A user whose plan cannot move that way (a
     * fixed content in the way) is left as it is.
     *
     * @return int the contents grown
     */
    public static function overrun(?DateTimeImmutable $now = null): int
    {
        $now  = $now ?? new DateTimeImmutable();
        $stmt = Database::connection()->prepare(
            "SELECT s.id, s.user_id, extract(epoch FROM s.scheduled_start)::bigint AS starts,
                    coalesce(s.planned_minutes, u.content_minutes) AS minutes
               FROM streams s JOIN users u ON u.id = s.user_id
              WHERE s.status = 'live' AND s.scheduled_start IS NOT NULL
                AND s.scheduled_start + make_interval(mins => coalesce(s.planned_minutes, u.content_minutes)) < to_timestamp(?)"
        );
        $stmt->execute([$now->getTimestamp() + 60]);
        $grown = 0;

        foreach ($stmt->fetchAll() as $row) {
            $minutes = (int) ceil((($now->getTimestamp() - (int) $row['starts']) / 60 + self::OVERRUN_AHEAD) / 5) * 5;

            if ($minutes <= (int) $row['minutes']) {
                continue;
            }

            try {
                self::overrunOne((int) $row['user_id'], (int) $row['id'], $minutes);
                $grown++;
            } catch (UserError | LiveConflict $e) {
                ErrorLog::note('Overrun of content ' . $row['id'] . ': ' . $e->getMessage());
            }
        }

        return $grown;
    }

    /**
     * One overrunning content gets its new length; each content after it
     * in its stream starts no earlier than the one before ends; the
     * stream grows to hold them and pushes the streams after it later.
     */
    public static function overrunOne(int $userId, int $contentId, int $minutes): void
    {
        LivePlanner::run($userId, array_fill(0, 100, 'push_later'), static function (PDO $pdo) use ($userId, $contentId, $minutes): void {
            $stmt = $pdo->prepare(
                "SELECT p.id FROM planned_streams p JOIN streams s ON s.id = ?
                  WHERE p.user_id = ? AND p.starts_at <= s.scheduled_start AND p.ends_at > s.scheduled_start
                  ORDER BY p.starts_at LIMIT 1"
            );
            $stmt->execute([$contentId, $userId]);
            $liveId = $stmt->fetchColumn();

            if ($liveId === false) {
                $pdo->prepare('UPDATE streams SET planned_minutes = ? WHERE id = ?')->execute([$minutes, $contentId]);
                LivePlanner::fitContent($pdo, $userId, $contentId);
                return;
            }

            $ids = LivePlanner::track($pdo, $userId, LivePlanner::live($pdo, $userId, (int) $liveId));
            $pdo->prepare('UPDATE streams SET planned_minutes = ? WHERE id = ?')->execute([$minutes, $contentId]);

            $stmt = $pdo->prepare(
                "SELECT s.id, s.status, s.collab_session_id, extract(epoch FROM s.scheduled_start)::bigint AS starts,
                        coalesce(s.planned_minutes, u.content_minutes) * 60 AS length
                   FROM streams s JOIN users u ON u.id = s.user_id
                  WHERE s.id = ANY(CAST(? AS bigint[]))
                  ORDER BY s.scheduled_start, s.id"
            );
            $stmt->execute([pg_int_array($ids)]);
            $at = null;

            foreach ($stmt->fetchAll() as $item) {
                if ((int) $item['id'] === $contentId) {
                    $at = (int) $item['starts'] + (int) $item['length'];
                    continue;
                }

                if ($at === null) {
                    continue;
                }

                $start = (int) $item['starts'];

                if ($start < $at && $item['status'] === 'planned' && $item['collab_session_id'] === null) {
                    $pdo->prepare('UPDATE streams SET scheduled_start = to_timestamp(?) WHERE id = ?')->execute([$at, $item['id']]);
                    $start = $at;
                }

                $at = max($at, $start + (int) $item['length']);
            }

            LivePlanner::hold($pdo, $userId, (int) $liveId);
        });
    }

    public static function offline(int $userId, DateTimeImmutable $at): void
    {
        $conn = self::lockConnection($userId);

        if ($conn === null) {
            return;
        }

        $pdo   = Database::connection();
        $since = $conn['live_since'] !== null ? new DateTimeImmutable($conn['live_since']) : $at;

        foreach (self::liveStreams($userId) as $stream) {
            self::finish($userId, $stream, $at);
        }

        [$from] = self::window($userId, $since, $at);

        $stmt = $pdo->prepare(
            "UPDATE streams SET scheduled_start = NULL, updated_at = now()
              WHERE user_id = ? AND status = 'planned' AND collab_session_id IS NULL
                AND scheduled_start >= ? AND scheduled_start <= ?
          RETURNING id, title"
        );
        $stmt->execute([$userId, $from->format(DATE_ATOM), $at->format(DATE_ATOM)]);

        foreach ($stmt->fetchAll() as $row) {
            self::log($userId, 'unscheduled', (int) $row['id'], $row['title'], $at);
        }

        $pdo->prepare('UPDATE twitch_connections SET is_live = false, live_since = NULL WHERE user_id = ?')
            ->execute([$userId]);

        self::log($userId, 'offline', null, null, $at);
    }

    /**
     * Whether a Twitch category is one of these games: by the category id
     * remembered for the game (shared or the user's own pick), else by a
     * close-enough title. Content without games matches Just Chatting.
     *
     * @param list<array{id:int|string, title:string, category_id:?string}> $games
     * @return array{id:int, by:string}|null the matching game and how it matched ('id' or 'title'); id 0 for Just Chatting
     */
    public static function match(array $games, string $categoryId, string $categoryName): ?array
    {
        if ($games === []) {
            return $categoryId === self::JUST_CHATTING ? ['id' => 0, 'by' => 'id'] : null;
        }

        foreach ($games as $game) {
            if (($game['category_id'] ?? null) === $categoryId) {
                return ['id' => (int) $game['id'], 'by' => 'id'];
            }
        }

        foreach ($games as $game) {
            if (self::sameTitle((string) $game['title'], $categoryName)) {
                return ['id' => (int) $game['id'], 'by' => 'title'];
            }
        }

        return null;
    }

    /**
     * Titles that name the same game: equal once normalised, or a typo
     * apart. "Hades" and "Hades II" stay different.
     */
    public static function sameTitle(string $a, string $b): bool
    {
        $a = self::normalise($a);
        $b = self::normalise($b);

        if ($a === '' || $b === '') {
            return false;
        }

        if ($a === $b) {
            return true;
        }

        $length = max(strlen($a), strlen($b));

        return $length >= 8 && levenshtein($a, $b) <= intdiv($length, 12);
    }

    /** Lower case, plain letters and digits, roman numerals as digits, no edition suffix. */
    public static function normalise(string $title): string
    {
        $title = mb_strtolower($title, 'UTF-8');
        $title = strtr($title, [
            'á' => 'a', 'à' => 'a', 'â' => 'a', 'ã' => 'a', 'ä' => 'a', 'å' => 'a',
            'é' => 'e', 'è' => 'e', 'ê' => 'e', 'ë' => 'e',
            'í' => 'i', 'ì' => 'i', 'î' => 'i', 'ï' => 'i',
            'ó' => 'o', 'ò' => 'o', 'ô' => 'o', 'õ' => 'o', 'ö' => 'o', 'ø' => 'o',
            'ú' => 'u', 'ù' => 'u', 'û' => 'u', 'ü' => 'u',
            'ç' => 'c', 'ñ' => 'n', 'ß' => 'ss', '&' => ' and ',
        ]);
        $title = preg_replace("/['’`´]/u", '', $title);
        $title = preg_replace('/[^a-z0-9]+/', ' ', $title);
        $title = preg_replace('/\b(?:(?:game of the year|goty|definitive|ultimate|complete|deluxe|digital deluxe|enhanced|standard|gold|premium)\s+)?edition\b.*$/', '', $title);
        $title = preg_replace('/^the\s+/', '', trim($title));

        $roman = ['ii' => '2', 'iii' => '3', 'iv' => '4', 'v' => '5', 'vi' => '6', 'vii' => '7', 'viii' => '8', 'ix' => '9', 'x' => '10'];
        $words = array_map(static fn (string $w): string => $roman[$w] ?? $w, explode(' ', $title));

        return trim(implode(' ', $words));
    }

    /** Applies a category to the session: see the class description. */
    private static function follow(int $userId, string $categoryId, string $categoryName, DateTimeImmutable $at, DateTimeImmutable $since): void
    {
        $stillLive = false;
        $finished  = null;

        foreach (self::liveStreams($userId) as $stream) {
            if (self::matchStream($userId, $stream, $categoryId, $categoryName) !== null) {
                $stillLive = true;
                continue;
            }

            self::finish($userId, $stream, $at);
            $finished = (int) $stream['id'];
        }

        if ($stillLive) {
            return;
        }

        [$from, $to] = self::window($userId, $since, $at);
        $onAir = PlannedStreams::onAir($userId, $at, $since);

        $stmt = Database::connection()->prepare(
            "SELECT id, title, category_id FROM streams
              WHERE user_id = ? AND status = 'planned'
                AND scheduled_start >= ? AND scheduled_start < ?
           ORDER BY EXISTS (SELECT 1 FROM planned_streams p WHERE p.id = ? AND p.starts_at <= streams.scheduled_start
                               AND p.ends_at > streams.scheduled_start) DESC,
                    abs(extract(epoch FROM scheduled_start - ?::timestamptz)), scheduled_start"
        );
        $stmt->execute([$userId, $from->format(DATE_ATOM), $to->format(DATE_ATOM), $onAir['id'] ?? null, $at->format(DATE_ATOM)]);

        foreach ($stmt->fetchAll() as $stream) {
            $match = self::matchStream($userId, $stream, $categoryId, $categoryName);

            if ($match === null) {
                continue;
            }

            if ($match['by'] === 'title' && $match['id'] > 0) {
                self::remember($userId, $match['id'], $categoryId, $categoryName);
            }

            Database::connection()->prepare(
                "UPDATE streams SET status = 'live', actual_start = coalesce(actual_start, ?), updated_at = now()
                  WHERE id = ? AND user_id = ?"
            )->execute([$at->format(DATE_ATOM), $stream['id'], $userId]);

            self::log($userId, 'started', (int) $stream['id'], $stream['title'], $at);
            self::$started[] = [$userId, (int) $stream['id'], $at];

            return;
        }

        self::log($userId, 'chatting', null, $categoryName, $at);

        if ($finished !== null) {
            self::$ended[] = [$userId, $finished, $at, $since];
        }
    }

    private static function finish(int $userId, array $stream, DateTimeImmutable $at): void
    {
        Database::connection()->prepare(
            "UPDATE streams
                SET status = 'done', ended_at = greatest(?::timestamptz, coalesce(actual_start, ?::timestamptz)), updated_at = now()
              WHERE id = ? AND user_id = ?"
        )->execute([$at->format(DATE_ATOM), $at->format(DATE_ATOM), $stream['id'], $userId]);

        self::trimOverrun((int) $stream['id']);
        self::log($userId, 'finished', (int) $stream['id'], $stream['title'], $at);
    }

    /**
     * A content just finished whose planned end lies a little after its
     * real one (the margin overrun() plans ahead) is cut to end when it
     * really did: what overrun() added past it never happened.
     */
    public static function trimOverrun(int $contentId): void
    {
        Database::connection()->prepare(
            "UPDATE streams s
                SET planned_minutes = greatest(1, ceil(extract(epoch FROM s.ended_at - s.scheduled_start) / 60))::int
               FROM users u
              WHERE s.id = ? AND u.id = s.user_id AND s.status = 'done' AND s.scheduled_start IS NOT NULL AND s.ended_at > s.scheduled_start
                AND s.scheduled_start + make_interval(mins => coalesce(s.planned_minutes, u.content_minutes)) > s.ended_at
                AND s.scheduled_start + make_interval(mins => coalesce(s.planned_minutes, u.content_minutes)) <= s.ended_at + make_interval(mins => ?)"
        )->execute([$contentId, self::OVERRUN_AHEAD + 5]);
    }

    /** A title match becomes this user's category pick for the game, unless they already have one. */
    private static function remember(int $userId, int $gameId, string $categoryId, string $categoryName): void
    {
        Database::connection()->prepare(
            'INSERT INTO user_twitch_categories (user_id, game_id, category_id, category_name)
             VALUES (?, ?, ?, ?) ON CONFLICT (user_id, game_id) DO NOTHING'
        )->execute([$userId, $gameId, $categoryId, $categoryName]);
    }

    /** @return list<array{id:int, title:string}> */
    private static function liveStreams(int $userId): array
    {
        $stmt = Database::connection()->prepare(
            "SELECT id, title, category_id FROM streams WHERE user_id = ? AND status = 'live' ORDER BY actual_start NULLS LAST, id"
        );
        $stmt->execute([$userId]);

        return $stmt->fetchAll();
    }

    /**
     * Whether a category is this content's: its own Twitch category when it
     * has one, otherwise (or also) one of its games.
     *
     * @param array{id:int|string, category_id:?string} $stream
     * @return array{id:int, by:string}|null
     */
    private static function matchStream(int $userId, array $stream, string $categoryId, string $categoryName): ?array
    {
        if (($stream['category_id'] ?? null) !== null && $stream['category_id'] === $categoryId) {
            return ['id' => 0, 'by' => 'category'];
        }

        $games = self::games($userId, (int) $stream['id']);

        if ($games === [] && ($stream['category_id'] ?? null) !== null) {
            return null;
        }

        return self::match($games, $categoryId, $categoryName);
    }

    /**
     * A content's games with the Twitch category each is known by: the
     * user's own pick, else the shared one. The Just Chatting stand-in of
     * games Twitch does not list (source "default") is not a category to
     * match: such a game is matched by its title only, or a switch to Just
     * Chatting would start it.
     *
     * @return list<array{id:int, title:string, category_id:?string}>
     */
    private static function games(int $userId, int $streamId): array
    {
        $stmt = Database::connection()->prepare(
            "SELECT g.id, g.title,
                    coalesce(utc.category_id, CASE WHEN g.twitch_category_source = 'default' THEN NULL ELSE g.twitch_category_id END) AS category_id
               FROM stream_games sg
               JOIN games g ON g.id = sg.game_id
          LEFT JOIN user_twitch_categories utc ON utc.game_id = g.id AND utc.user_id = ?
              WHERE sg.stream_id = ?
           ORDER BY sg.play_order"
        );
        $stmt->execute([$userId, $streamId]);

        return $stmt->fetchAll();
    }

    /**
     * From the start of the day the stream went live to the end of the
     * day of $at, in the user's time zone.
     *
     * @return array{0: DateTimeImmutable, 1: DateTimeImmutable}
     */
    private static function window(int $userId, DateTimeImmutable $since, DateTimeImmutable $at): array
    {
        $stmt = Database::connection()->prepare('SELECT timezone FROM users WHERE id = ?');
        $stmt->execute([$userId]);
        $zone = new DateTimeZone((string) ($stmt->fetchColumn() ?: Config::get('app.timezone', 'UTC')));

        $from = $since->setTimezone($zone)->setTime(0, 0);
        $to   = $at->setTimezone($zone)->setTime(0, 0)->modify('+1 day');

        return [min($from, $at->setTimezone($zone)->setTime(0, 0)), $to];
    }

    /** The connection row, locked so overlapping notifications apply one at a time. */
    private static function lockConnection(int $userId): ?array
    {
        $stmt = Database::connection()->prepare(
            'SELECT is_live, live_since, category_id, category_name FROM twitch_connections WHERE user_id = ? FOR UPDATE'
        );
        $stmt->execute([$userId]);
        $row = $stmt->fetch();

        return $row === false ? null : $row;
    }

    /**
     * A content that starts without its title and tags having been sent to
     * Twitch through StreamOrg gets them sent now, the category left as
     * the channel has it (it is what started the content). A refusal (a
     * title too long, Twitch not answering) is only logged.
     */
    private static function sendUnsent(int $userId, int $streamId, DateTimeImmutable $at): void
    {
        $stmt = Database::connection()->prepare('SELECT title, twitch_pushed_at FROM streams WHERE id = ? AND user_id = ?');
        $stmt->execute([$streamId, $userId]);
        $row = $stmt->fetch();

        if ($row === false || $row['twitch_pushed_at'] !== null) {
            return;
        }

        try {
            TwitchPush::push($userId, $streamId, 'keep');
            self::log($userId, 'sent', $streamId, (string) $row['title'], $at);
        } catch (UserError $e) {
            self::log($userId, 'send_failed', $streamId, $e->getMessage(), $at);
        } catch (Throwable $e) {
            ErrorLog::note('Live tracker send: ' . $e->getMessage());
            self::log($userId, 'send_failed', $streamId, null, $at);
        }
    }

    /**
     * The channel gets the title and tags of the stream on air back,
     * unless a content went live again meanwhile. A refusal is only logged.
     */
    private static function handBack(int $userId, int $contentId, DateTimeImmutable $at, DateTimeImmutable $since): void
    {
        $planned = PlannedStreams::onAir($userId, $at, $since);

        if ($planned === null || self::liveStreams($userId) !== []) {
            return;
        }

        $stmt = Database::connection()->prepare('SELECT title FROM streams WHERE id = ? AND user_id = ?');
        $stmt->execute([$contentId, $userId]);

        try {
            if (TwitchPush::handBack($userId, $planned, (string) $stmt->fetchColumn())) {
                self::log($userId, 'sent', null, $planned['title'], $at);
            }
        } catch (UserError $e) {
            self::log($userId, 'send_failed', null, $e->getMessage(), $at);
        } catch (Throwable $e) {
            ErrorLog::note('Live tracker hand back: ' . $e->getMessage());
            self::log($userId, 'send_failed', null, null, $at);
        }
    }

    private static function log(int $userId, string $kind, ?int $streamId, ?string $detail, DateTimeImmutable $at): void
    {
        Database::connection()->prepare(
            'INSERT INTO twitch_live_log (user_id, kind, stream_id, detail, at) VALUES (?, ?, ?, ?, ?)'
        )->execute([$userId, $kind, $streamId, $detail, $at->format(DATE_ATOM)]);
    }
}
