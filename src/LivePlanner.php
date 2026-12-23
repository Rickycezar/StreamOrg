<?php
declare(strict_types=1);

/**
 * Keeps a creator's streams apart while contents and streams change.
 *
 * A content belongs to the stream whose span holds its start, and every
 * dated content has one (see 098_planned_streams.sql). Changes go through
 * run(): it pauses the database's own settling, makes the change, makes
 * the streams it touched hold their contents, settles the rest and checks
 * that no two streams overlap, all in one transaction.
 *
 * When a change would make a stream overlap another, run() stops with a
 * LiveConflict naming the earlier and the later of the two and what each
 * way out would lead to (each tried, then rolled back):
 *   push_earlier  the earlier stream, and those before it as far as
 *                 needed, move earlier with their contents;
 *   push_later    the later stream, and those after it, move later;
 *   join_earlier  one stream spanning both, with the earlier one's title,
 *                 category, tags and fixed message; the other is deleted
 *                 and every content stays at its time;
 *   join_later    the same, keeping the later one's.
 * The request is then made again with the creator's choices, in order;
 * a further overlap asks again. A stream holding a content that is live,
 * finished or planned together never moves this way. An untouched
 * automatic stream lying wholly inside a stream whose span is set by hand
 * (its form or a resize) is taken in without asking: it has nothing of
 * its own to lose.
 *
 * While a change runs, the contents of each stream it touched are tracked
 * by id, so a stream overlapping another for a moment still knows which
 * contents are its own.
 */
final class LivePlanner
{
    public const CHOICES = ['push_earlier', 'push_later', 'join_earlier', 'join_later'];

    private const MAX_SECONDS = PlannedStreams::MAX_DAYS * 86400;

    /** @var list<string> */
    private static array $queue = [];

    /** @var array<int, list<int>> */
    private static array $members = [];

    private static ?int $focus = null;

    /** @var array<int,string> the "of" forms of the names below (see nameOf) */
    private static array $namesOf = [];

    /** @var array<int,string> the streams' names as asked, while the ways out are tried */
    private static array $names = [];
    private static bool $trying = false;

    /** @return list<string> the choices a request carries (resolve[]=…), in order */
    public static function posted(): array
    {
        $raw = $_POST['resolve'] ?? [];
        $raw = is_array($raw) ? $raw : explode(',', (string) $raw);

        return array_values(array_filter(array_map('strval', $raw), static fn (string $c): bool => in_array($c, self::CHOICES, true)));
    }

    /**
     * Makes a change to contents or streams (the action, given the
     * connection) and keeps the streams apart.
     *
     * @param list<string> $choices how to settle each overlap met, in order
     * @param ?callable $after run last, inside the transaction (check() rolls back there)
     * @return mixed what the action returns
     * @throws LiveConflict when an overlap remains without a choice
     * @throws UserError from the action, or when no way out is allowed
     */
    public static function run(int $userId, array $choices, callable $action, ?callable $after = null): mixed
    {
        try {
            return self::attempt($userId, $choices, $action, $after);
        } catch (LiveConflict $conflict) {
            if (!self::$trying) {
                $conflict->info['options'] = self::options($userId, $choices, $action, $conflict->info);
                $conflict->info['choices'] = $choices;
                unset($conflict->info['window']);
            }

            throw $conflict;
        }
    }

    /**
     * Tries a change and rolls it back.
     *
     * @return ?array the conflict it would meet (as run() fills it), null when it would go through
     * @throws UserError from the action
     */
    public static function check(int $userId, array $choices, callable $action): ?array
    {
        try {
            self::run($userId, $choices, $action, static function (): never {
                throw new LivePreview([]);
            });
        } catch (LivePreview) {
            return null;
        } catch (LiveConflict $conflict) {
            return $conflict->info;
        }
    }

    /** Answers a JSON request with the conflict to choose from. */
    public static function answer(LiveConflict $conflict): never
    {
        json_response(['ok' => false, 'conflict' => $conflict->info], 409);
    }

    /**
     * After a content's start or length changed: puts it in the stream
     * holding its start, else the stream it continues (starting right as
     * that one ends), else the stream it runs into (which then starts with
     * it), else a new automatic stream; then that stream grows to hold it.
     */
    public static function fitContent(PDO $pdo, int $userId, int $contentId): void
    {
        $stmt = $pdo->prepare(
            "SELECT extract(epoch FROM s.scheduled_start)::bigint AS s,
                    extract(epoch FROM s.scheduled_start + make_interval(mins => coalesce(s.planned_minutes, u.content_minutes)))::bigint AS e
               FROM streams s JOIN users u ON u.id = s.user_id
              WHERE s.id = ? AND s.user_id = ? AND s.scheduled_start IS NOT NULL AND s.status <> 'cancelled'"
        );
        $stmt->execute([$contentId, $userId]);
        $content = $stmt->fetch();

        if ($content === false) {
            return;
        }

        self::$focus ??= $contentId;
        [$start, $end] = [(int) $content['s'], (int) $content['e']];

        $live = self::liveWhere($pdo, $userId, 'starts_at <= to_timestamp(:at) AND ends_at > to_timestamp(:at)', ['at' => $start])
            ?? self::liveWhere($pdo, $userId, 'ends_at = to_timestamp(:at)', ['at' => $start]);

        if ($live === null) {
            $live = self::liveWhere($pdo, $userId, 'starts_at > to_timestamp(:at) AND starts_at < to_timestamp(:end)', ['at' => $start, 'end' => $end]);

            if ($live !== null && $live['e'] - $start <= self::MAX_SECONDS) {
                self::track($pdo, $userId, $live);
                $pdo->prepare('UPDATE planned_streams SET starts_at = to_timestamp(?) WHERE id = ?')->execute([$start, $live['id']]);
            } else {
                $stmt = $pdo->prepare(
                    'INSERT INTO planned_streams (user_id, starts_at, ends_at, auto, fitted)
                     VALUES (?, to_timestamp(?), to_timestamp(?), true, true) RETURNING id'
                );
                $stmt->execute([$userId, $start, min($end, $live['s'] ?? $end, $start + self::MAX_SECONDS)]);
                self::$members[(int) $stmt->fetchColumn()] = [$contentId];

                return;
            }
        }

        self::owns($live['id'], [...self::track($pdo, $userId, $live), $contentId]);
        self::hold($pdo, $userId, $live['id']);
    }

    /**
     * A stream grows (its end) to hold every content it tracks, then is
     * kept apart from the others.
     *
     * @throws UserError when it would grow past PlannedStreams::MAX_DAYS
     */
    public static function hold(PDO $pdo, int $userId, int $liveId): int
    {
        $live = self::live($pdo, $userId, $liveId);
        $ids  = self::track($pdo, $userId, $live);

        $stmt = $pdo->prepare(
            'SELECT max(extract(epoch FROM s.scheduled_start + make_interval(mins => coalesce(s.planned_minutes, u.content_minutes))))::bigint
               FROM streams s JOIN users u ON u.id = s.user_id
              WHERE s.id = ANY(CAST(? AS bigint[]))'
        );
        $stmt->execute([pg_int_array($ids)]);
        $end = (int) $stmt->fetchColumn();

        if ($end <= $live['e']) {
            return $liveId;
        }

        if ($end - $live['s'] > self::MAX_SECONDS) {
            throw new UserError(sprintf(__('ui.planned_stream.error_long'), PlannedStreams::MAX_DAYS));
        }

        $pdo->prepare('UPDATE planned_streams SET ends_at = to_timestamp(?) WHERE id = ?')->execute([$end, $liveId]);

        return self::apart($pdo, $userId, $liveId);
    }

    /**
     * A stream whose span just changed (already written) is made to
     * overlap no other: each overlap is settled by the next choice, or
     * raises a LiveConflict when none is left.
     *
     * @param bool $takeAuto whether untouched automatic streams wholly inside it are taken in
     * @return int the stream's id (another one's when it was joined into it)
     */
    public static function apart(PDO $pdo, int $userId, int $liveId, bool $takeAuto = false): int
    {
        for ($round = 0; $round < 200; $round++) {
            $x = self::live($pdo, $userId, $liveId);
            self::track($pdo, $userId, $x);

            $y = self::liveWhere(
                $pdo,
                $userId,
                'id <> :me AND starts_at < to_timestamp(:end) AND ends_at > to_timestamp(:start)',
                ['me' => $liveId, 'start' => $x['s'], 'end' => $x['e']]
            );

            if ($y === null) {
                return $liveId;
            }

            if ($takeAuto && $y['auto'] && $y['s'] >= $x['s'] && $y['e'] <= $x['e']) {
                self::$members[$liveId] = array_values(array_unique([...self::$members[$liveId], ...self::track($pdo, $userId, $y)]));
                unset(self::$members[$y['id']]);
                $pdo->prepare('DELETE FROM planned_streams WHERE id = ?')->execute([$y['id']]);
                continue;
            }

            [$earlier, $later] = $x['s'] < $y['s'] ? [$x, $y] : [$y, $x];
            $choice = array_shift(self::$queue);

            if ($choice === null) {
                throw new LiveConflict(self::conflictInfo($pdo, $userId, $earlier, $later, $liveId));
            }

            match ($choice) {
                'push_earlier' => self::push($pdo, $userId, $earlier, $later['s'] - $earlier['e']),
                'push_later'   => self::push($pdo, $userId, $later, $earlier['e'] - $later['s']),
                'join_earlier' => $liveId = self::join($pdo, $userId, $earlier, $later),
                'join_later'   => $liveId = self::join($pdo, $userId, $later, $earlier),
            };
        }

        throw new RuntimeException('streams keep overlapping');
    }

    /**
     * The contents a stream holds, by id: those it tracks while a change
     * runs, else those starting inside it that no other stream tracks.
     * Starts tracking them.
     *
     * @return list<int>
     */
    public static function track(PDO $pdo, int $userId, array $live): array
    {
        if (isset(self::$members[$live['id']])) {
            return self::$members[$live['id']];
        }

        $taken = array_merge([], ...array_values(self::$members));
        $stmt  = $pdo->prepare(
            "SELECT id FROM streams
              WHERE user_id = ? AND status <> 'cancelled' AND scheduled_start >= to_timestamp(?) AND scheduled_start < to_timestamp(?)
                AND NOT (id = ANY(CAST(? AS bigint[])))
              ORDER BY scheduled_start, id"
        );
        $stmt->execute([$userId, $live['s'], $live['e'], pg_int_array($taken)]);

        return self::$members[$live['id']] = array_map('intval', $stmt->fetchAll(PDO::FETCH_COLUMN));
    }

    /** Starts tracking a stream with these contents (a stream just made, or one whose contents were just placed in it). */
    public static function owns(int $liveId, array $contentIds): void
    {
        self::$members[$liveId] = array_values(array_unique(array_map('intval', $contentIds)));

        foreach (self::$members as $id => $ids) {
            if ($id !== $liveId) {
                self::$members[$id] = array_values(array_diff($ids, self::$members[$liveId]));
            }
        }
    }

    /** Stops tracking contents of a stream that no longer start inside it (after its edges moved). */
    public static function retrack(PDO $pdo, int $userId, int $liveId): void
    {
        if (!isset(self::$members[$liveId])) {
            return;
        }

        $stmt = $pdo->prepare(
            'SELECT s.id FROM streams s JOIN planned_streams p ON p.id = ?
              WHERE s.id = ANY(CAST(? AS bigint[])) AND s.scheduled_start >= p.starts_at AND s.scheduled_start < p.ends_at'
        );
        $stmt->execute([$liveId, pg_int_array(self::$members[$liveId])]);
        self::$members[$liveId] = array_map('intval', $stmt->fetchAll(PDO::FETCH_COLUMN));
    }

    /** Lets the database place and tidy what the change left loose (streamorg_settle_lives). */
    public static function settle(PDO $pdo, int $userId): void
    {
        $pdo->prepare('SELECT streamorg_settle_lives(?)')->execute([$userId]);
    }

    /**
     * One of the user's streams, with its span as epoch seconds (s, e).
     *
     * @throws UserError when it is not theirs
     */
    public static function live(PDO $pdo, int $userId, int $id): array
    {
        return self::liveWhere($pdo, $userId, 'id = :id', ['id' => $id]) ?? throw new UserError(__('ui.message.not_found'));
    }

    /**
     * A stream's name in messages: its title in quotes, else "the stream
     * at 22/12 20:00". Within one conflict a stream keeps the name it had
     * as asked, even where a way out moves it.
     */
    public static function name(array $live): string
    {
        if (isset($live['id'], self::$names[(int) $live['id']])) {
            return self::$names[(int) $live['id']];
        }

        $title = trim((string) ($live['title'] ?? ''));

        return $title !== '' ? '“' . $title . '”' : sprintf(__('ui.live_conflict.unnamed'), fmt_datetime((string) $live['starts_at'], 'd/m H:i'));
    }

    /** Names the content a change is about, for the overlap window's message (the first one named stays). */
    public static function focus(int $contentId): void
    {
        self::$focus ??= $contentId;
    }

    /** A stream's name after "of" ("of “Night”", "of the stream at 22/12 19:00"), for the languages that join the two. */
    public static function nameOf(array $live): string
    {
        if (isset($live['id'], self::$namesOf[(int) $live['id']])) {
            return self::$namesOf[(int) $live['id']];
        }

        return trim((string) ($live['title'] ?? '')) !== ''
            ? sprintf(__('ui.live_conflict.of_named'), self::name($live))
            : sprintf(__('ui.live_conflict.of_unnamed'), fmt_datetime((string) $live['starts_at'], 'd/m H:i'));
    }

    private static function attempt(int $userId, array $choices, callable $action, ?callable $after = null): mixed
    {
        return Database::transaction(static function (PDO $pdo) use ($userId, $choices, $action, $after): mixed {
            self::$queue   = $choices;
            self::$members = [];
            self::$focus   = null;
            $pdo->prepare('SELECT pg_advisory_xact_lock(?, ?)')->execute([96, $userId]);
            $pdo->exec("SELECT set_config('streamorg.settle', 'off', true)");

            $result = $action($pdo);

            self::settle($pdo, $userId);
            self::assertApart($pdo, $userId);
            $pdo->exec("SELECT set_config('streamorg.settle', 'on', true)");

            if ($after !== null) {
                $after($pdo);
            }

            return $result;
        });
    }

    /**
     * Each way out of a conflict, tried and rolled back: the state it leads
     * to and what it does in words, or why it cannot be taken.
     *
     * @return list<array<string,mixed>>
     */
    private static function options(int $userId, array $choices, callable $action, array $info): array
    {
        self::$trying = true;
        self::$names   = array_column($info['asked'], 'name', 'id');
        self::$namesOf = array_column($info['asked'], 'of', 'id');
        $options = [];

        try {
            foreach (self::CHOICES as $choice) {
                $option = ['choice' => $choice, 'title' => self::optionTitle($choice, $info)];

                try {
                    self::attempt($userId, [...$choices, $choice], $action, static function (PDO $pdo) use ($userId, $info): never {
                        throw new LivePreview(self::snapshot($pdo, $userId, $info['window']));
                    });
                } catch (LivePreview $preview) {
                    $option += ['ok' => true, 'more' => false, 'after' => $preview->state, 'lines' => self::lines($choice, $info, $preview->state)];
                } catch (LiveConflict $next) {
                    $option += ['ok' => true, 'more' => true, 'after' => $next->info['asked'], 'lines' => self::lines($choice, $info, $next->info['asked'])];
                } catch (UserError $e) {
                    $option += ['ok' => false, 'reason' => $e->getMessage()];
                }

                if ($option['ok'] && str_starts_with($choice, 'push')) {
                    $role  = $choice === 'push_earlier' ? 'earlier' : 'later';
                    $was   = array_column($info['asked'], null, 'id')[$info[$role]['id']] ?? null;
                    $moved = array_column($option['after'], null, 'id')[$info[$role]['id']] ?? null;

                    if ($was !== null && $moved !== null && $was['start'] !== $moved['start']) {
                        $option['title'] = sprintf(__('ui.live_conflict.' . $choice . '_by'), $info[$role]['name'], self::duration(abs(strtotime($moved['start']) - strtotime($was['start']))));
                    }
                }

                $options[] = $option;
            }
        } finally {
            self::$trying = false;
            self::$names   = [];
            self::$namesOf = [];
        }

        return $options;
    }

    /**
     * Moves a stream by some seconds, and the streams beyond it in that
     * direction as far as needed to keep them apart, each with its
     * contents.
     *
     * @throws UserError when one of them holds a content that cannot move
     */
    private static function push(PDO $pdo, int $userId, array $first, int $seconds): void
    {
        self::shift($pdo, $userId, $first, $seconds);

        $earlier = $seconds < 0;
        $limit   = $earlier ? $first['s'] + $seconds : $first['e'] + $seconds;
        $stmt    = $pdo->prepare(
            'SELECT id FROM planned_streams WHERE user_id = ? AND id <> ? AND '
            . ($earlier ? 'starts_at < to_timestamp(?) ORDER BY starts_at DESC' : 'starts_at > to_timestamp(?) ORDER BY starts_at')
        );
        $stmt->execute([$userId, $first['id'], $first['s']]);

        foreach (array_map('intval', $stmt->fetchAll(PDO::FETCH_COLUMN)) as $id) {
            $next = self::live($pdo, $userId, $id);
            $gap  = $earlier ? $limit - $next['e'] : $limit - $next['s'];

            if ($earlier ? $gap >= 0 : $gap <= 0) {
                break;
            }

            self::shift($pdo, $userId, $next, $gap);
            $limit = $earlier ? $next['s'] + $gap : $next['e'] + $gap;
        }
    }

    /** @throws UserError when the stream holds a content that cannot move, or one would move into the past */
    private static function shift(PDO $pdo, int $userId, array $live, int $seconds): void
    {
        $ids  = self::track($pdo, $userId, $live);
        $stmt = $pdo->prepare(
            'SELECT title, status, collab_session_id, extract(epoch FROM scheduled_start)::bigint AS s FROM streams WHERE id = ANY(CAST(? AS bigint[]))'
        );
        $stmt->execute([pg_int_array($ids)]);
        $now = time();

        foreach ($stmt->fetchAll() as $content) {
            if ($content['status'] !== 'planned') {
                throw new UserError(sprintf(__($content['status'] === 'live' ? 'ui.live_conflict.cannot_move_live' : 'ui.live_conflict.cannot_move_done'), self::name($live), '“' . $content['title'] . '”'));
            }

            if ($content['collab_session_id'] !== null) {
                throw new UserError(sprintf(__('ui.live_conflict.cannot_move_together'), self::name($live), '“' . $content['title'] . '”'));
            }

            if ((int) $content['s'] >= $now && (int) $content['s'] + $seconds < $now) {
                throw new UserError(sprintf(__('ui.live_conflict.cannot_move_past'), self::name($live)));
            }
        }

        if ($live['s'] >= $now && $live['s'] + $seconds < $now) {
            throw new UserError(sprintf(__('ui.live_conflict.cannot_move_past'), self::name($live)));
        }

        $pdo->prepare('UPDATE planned_streams SET starts_at = starts_at + make_interval(secs => ?), ends_at = ends_at + make_interval(secs => ?) WHERE id = ?')
            ->execute([$seconds, $seconds, $live['id']]);
        $pdo->prepare('UPDATE streams SET scheduled_start = scheduled_start + make_interval(secs => ?) WHERE id = ANY(CAST(? AS bigint[]))')
            ->execute([$seconds, pg_int_array($ids)]);
    }

    /**
     * One stream spanning two: the kept one's data, the other deleted.
     *
     * @return int the kept stream's id
     * @throws UserError when it would be longer than PlannedStreams::MAX_DAYS
     */
    private static function join(PDO $pdo, int $userId, array $keep, array $drop): int
    {
        [$ks, $ke] = self::fittedSpan($pdo, $userId, $keep);
        [$ds, $de] = self::fittedSpan($pdo, $userId, $drop);
        $start = min($ks, $ds);
        $end   = max($ke, $de);

        if ($end - $start > self::MAX_SECONDS) {
            throw new UserError(sprintf(__('ui.live_conflict.cannot_join_long'), PlannedStreams::MAX_DAYS));
        }

        $ids = array_values(array_unique([...self::track($pdo, $userId, $keep), ...self::track($pdo, $userId, $drop)]));
        unset(self::$members[$drop['id']]);
        self::$members[$keep['id']] = $ids;

        $pdo->prepare('DELETE FROM planned_streams WHERE id = ?')->execute([$drop['id']]);
        $pdo->prepare(
            'UPDATE planned_streams SET starts_at = to_timestamp(?), ends_at = to_timestamp(?), auto = auto AND ?, fitted = fitted AND ? WHERE id = ?'
        )->execute([$start, $end, $drop['auto'] ? 'true' : 'false', $drop['fitted'] ? 'true' : 'false', $keep['id']]);

        return $keep['id'];
    }

    /**
     * A stream's span as epoch seconds; an automatic one's is that of its
     * contents (its stored span may not have caught up with a change yet).
     *
     * @return array{0:int, 1:int}
     */
    private static function fittedSpan(PDO $pdo, int $userId, array $live): array
    {
        if (!$live['auto']) {
            return [(int) $live['s'], (int) $live['e']];
        }

        $stmt = $pdo->prepare(
            "SELECT min(extract(epoch FROM s.scheduled_start))::bigint AS s,
                    max(extract(epoch FROM s.scheduled_start + make_interval(mins => coalesce(s.planned_minutes, u.content_minutes))))::bigint AS e
               FROM streams s JOIN users u ON u.id = s.user_id
              WHERE s.id = ANY(CAST(? AS bigint[]))"
        );
        $stmt->execute([pg_int_array(self::track($pdo, $userId, $live))]);
        $row = $stmt->fetch();

        return $row && $row['s'] !== null ? [(int) $row['s'], (int) $row['e']] : [(int) $live['s'], (int) $live['e']];
    }

    private static function liveWhere(PDO $pdo, int $userId, string $where, array $params): ?array
    {
        $stmt = $pdo->prepare(
            "SELECT id, starts_at, ends_at, extract(epoch FROM starts_at)::bigint AS s, extract(epoch FROM ends_at)::bigint AS e,
                    title, category_name, cardinality(tags) AS tag_count, pin_message, auto, fitted
               FROM planned_streams WHERE user_id = :user AND {$where} ORDER BY starts_at, id LIMIT 1"
        );
        $stmt->execute(['user' => $userId] + $params);
        $row = $stmt->fetch();

        if ($row === false) {
            return null;
        }

        return ['id' => (int) $row['id'], 's' => (int) $row['s'], 'e' => (int) $row['e'], 'auto' => (bool) $row['auto'], 'fitted' => (bool) $row['fitted']] + $row;
    }

    /** @throws RuntimeException when two streams still overlap (a bug: the exclusion constraint would refuse the commit) */
    private static function assertApart(PDO $pdo, int $userId): void
    {
        $stmt = $pdo->prepare(
            'SELECT 1 FROM planned_streams a JOIN planned_streams b ON b.user_id = a.user_id AND b.id > a.id
                AND a.starts_at < b.ends_at AND b.starts_at < a.ends_at
              WHERE a.user_id = ? LIMIT 1'
        );
        $stmt->execute([$userId]);

        if ($stmt->fetchColumn() !== false) {
            throw new RuntimeException('streams overlap after a change');
        }
    }

    /** What a conflict tells the creator, and the state it found (asked: the change as made, overlap included). */
    private static function conflictInfo(PDO $pdo, int $userId, array $earlier, array $later, int $changed): array
    {
        $window = [min($earlier['s'], $later['s']) - 2 * 86400, max($earlier['e'], $later['e']) + 2 * 86400];

        return [
            'title'   => __('ui.live_conflict.title'),
            'message' => self::message($pdo, $earlier, $later, $changed),
            'earlier' => ['id' => $earlier['id'], 'name' => self::name($earlier), 'of' => self::nameOf($earlier)],
            'later'   => ['id' => $later['id'], 'name' => self::name($later), 'of' => self::nameOf($later)],
            'changed' => $changed,
            'focus'   => self::$focus,
            'overlap' => [self::wall(max($earlier['s'], $later['s'])), self::wall(min($earlier['e'], $later['e']))],
            'asked'   => self::snapshot($pdo, $userId, $window),
            'window'  => $window,
        ];
    }

    /**
     * The conflict in a sentence, from the side of the stream that changed
     * ("Night would end at 22:45, but Late starts at 22:00"), led by the
     * content whose change caused it.
     */
    private static function message(PDO $pdo, array $earlier, array $later, int $changed): string
    {
        $text = $changed === (int) $later['id']
            ? sprintf(__('ui.live_conflict.message_later'), self::name($later), self::clock($later['s']), self::name($earlier), self::clock($earlier['e']))
            : sprintf(__('ui.live_conflict.message'), self::name($earlier), self::clock($earlier['e']), self::name($later), self::clock($later['s']));

        if (self::$focus !== null) {
            $stmt = $pdo->prepare('SELECT title FROM streams WHERE id = ?');
            $stmt->execute([self::$focus]);
            $title = $stmt->fetchColumn();

            if ($title !== false) {
                return sprintf(__('ui.live_conflict.because'), '“' . $title . '”') . ' ' . $text;
            }
        }

        return mb_strtoupper(mb_substr($text, 0, 1)) . mb_substr($text, 1);
    }

    /**
     * The streams around a conflict and their contents, as wall-clock
     * times (for the picture of each way out).
     */
    private static function snapshot(PDO $pdo, int $userId, array $window): array
    {
        $stmt = $pdo->prepare(
            "SELECT id, starts_at, ends_at, title, category_name, cardinality(tags) AS tag_count, pin_message, auto
               FROM planned_streams
              WHERE user_id = ? AND starts_at < to_timestamp(?) AND ends_at > to_timestamp(?)
              ORDER BY starts_at, id"
        );
        $stmt->execute([$userId, $window[1], $window[0]]);
        $lives = $stmt->fetchAll();

        $stmt = $pdo->prepare(
            "SELECT s.id, s.title, s.status, s.scheduled_start,
                    s.scheduled_start + make_interval(mins => coalesce(s.planned_minutes, u.content_minutes)) AS ends
               FROM streams s JOIN users u ON u.id = s.user_id
              WHERE s.user_id = ? AND s.status <> 'cancelled' AND s.scheduled_start IS NOT NULL
                AND s.scheduled_start < to_timestamp(?) AND s.scheduled_start >= to_timestamp(?) - interval '14 days'
              ORDER BY s.scheduled_start, s.id"
        );
        $stmt->execute([$userId, $window[1], $window[0]]);

        $owner = [];

        foreach (self::$members as $liveId => $ids) {
            foreach ($ids as $id) {
                $owner[$id] = $liveId;
            }
        }

        $out = [];

        foreach ($lives as $live) {
            $out[(int) $live['id']] = [
                'id'       => (int) $live['id'],
                'name'     => self::name($live),
                'of'       => self::nameOf($live),
                'own'      => $live['title'] !== null || $live['category_name'] !== null || (int) $live['tag_count'] > 0 || $live['pin_message'] !== null,
                'auto'     => (bool) $live['auto'],
                'start'    => ContentController::toWall((string) $live['starts_at']),
                'end'      => ContentController::toWall((string) $live['ends_at']),
                'contents' => [],
            ];
        }

        foreach ($stmt->fetchAll() as $content) {
            $at    = strtotime((string) $content['scheduled_start']);
            $liveId = $owner[(int) $content['id']] ?? null;

            if ($liveId === null || !isset($out[$liveId])) {
                $liveId = null;

                foreach ($lives as $live) {
                    if ($at >= strtotime((string) $live['starts_at']) && $at < strtotime((string) $live['ends_at'])
                        && ($liveId === null || !isset(self::$members[(int) $live['id']]))) {
                        $liveId = (int) $live['id'];
                    }
                }
            }

            if ($liveId !== null && isset($out[$liveId])) {
                $out[$liveId]['contents'][] = [
                    'id'     => (int) $content['id'],
                    'title'  => (string) $content['title'],
                    'status' => (string) $content['status'],
                    'start'  => ContentController::toWall((string) $content['scheduled_start']),
                    'end'    => ContentController::toWall((string) $content['ends']),
                ];
            }
        }

        foreach ($out as &$live) {
            if ($live['auto'] && $live['contents'] !== []) {
                $live['start'] = min(array_column($live['contents'], 'start'));
                $live['end']   = max(array_column($live['contents'], 'end'));
            }
        }
        unset($live);

        return array_values($out);
    }

    private static function optionTitle(string $choice, array $info): string
    {
        return match ($choice) {
            'push_earlier' => sprintf(__('ui.live_conflict.push_earlier'), $info['earlier']['name']),
            'push_later'   => sprintf(__('ui.live_conflict.push_later'), $info['later']['name']),
            'join_earlier' => sprintf(__('ui.live_conflict.join_keep'), $info['earlier']['of']),
            'join_later'   => sprintf(__('ui.live_conflict.join_keep'), $info['later']['of']),
        };
    }

    /**
     * A way out in words, from the state before and after it: which
     * streams move and by how much, or what the joined stream keeps.
     *
     * @return list<string>
     */
    private static function lines(string $choice, array $info, array $after): array
    {
        $before = array_column($info['asked'], null, 'id');
        $now    = array_column($after, null, 'id');
        $lines  = [];

        if (str_starts_with($choice, 'push')) {
            foreach ($info['asked'] as $live) {
                $moved = $now[$live['id']] ?? null;

                if ($moved === null || $moved['start'] === $live['start']) {
                    continue;
                }

                $shift = strtotime($moved['start']) - strtotime($live['start']);
                $lines[] = sprintf(
                    __($shift < 0 ? 'ui.live_conflict.moves_earlier' : 'ui.live_conflict.moves_later'),
                    $live['name'],
                    self::duration(abs($shift)),
                    self::span($moved['start'], $moved['end'])
                );
            }

            $moves = self::contentMoves($info['asked'], $after);

            if ($lines !== [] && $moves === []) {
                $lines[] = __('ui.live_conflict.contents_follow');
            }

            return array_map([self::class, 'sentence'], array_merge($lines, $moves));
        }

        [$keepId, $dropId] = $choice === 'join_earlier' ? [$info['earlier']['id'], $info['later']['id']] : [$info['later']['id'], $info['earlier']['id']];
        $kept    = $now[$keepId] ?? null;
        $dropped = $before[$dropId] ?? null;

        if ($kept !== null) {
            $was = $before[$keepId] ?? null;
            $lines[] = $was !== null && ($was['start'] !== $kept['start'] || $was['end'] !== $kept['end'])
                ? sprintf(__('ui.live_conflict.joined_span_was'), $kept['name'], self::span($kept['start'], $kept['end']), self::span($was['start'], $was['end']))
                : sprintf(__('ui.live_conflict.joined_span'), $kept['name'], self::span($kept['start'], $kept['end']));
            $lines[] = sprintf(__('ui.live_conflict.joined_keeps'), $kept['of']);
        }

        if ($dropped !== null) {
            $lines[] = sprintf(__($dropped['own'] ? 'ui.live_conflict.joined_drops' : 'ui.live_conflict.joined_drops_nothing'), $dropped['name']);
        }

        $lines[] = __('ui.live_conflict.contents_stay');

        if ($kept !== null) {
            $items = $kept['contents'];

            for ($i = 1, $n = count($items); $i < $n; $i++) {
                for ($j = 0; $j < $i; $j++) {
                    if (strtotime($items[$i]['start']) < strtotime($items[$j]['end'])) {
                        $lines[] = sprintf(
                            __('ui.live_conflict.clash'),
                            '“' . $items[$j]['title'] . '”',
                            '“' . $items[$i]['title'] . '”',
                            self::span($items[$i]['start'], min($items[$j]['end'], $items[$i]['end']))
                        );
                    }
                }
            }
        }

        return array_map([self::class, 'sentence'], $lines);
    }

    /**
     * The contents a way out moves otherwise than their stream (or whose
     * stream does not move), in words.
     *
     * @return list<string>
     */
    private static function contentMoves(array $before, array $after): array
    {
        $was = [];

        foreach ($before as $live) {
            foreach ($live['contents'] as $content) {
                $was[$content['id']] = $content;
            }
        }

        $beforeLives = array_column($before, null, 'id');
        $lines = [];

        foreach ($after as $live) {
            $old = $beforeLives[$live['id']] ?? null;
            $liveShift = $old !== null ? strtotime($live['start']) - strtotime($old['start']) : null;

            foreach ($live['contents'] as $content) {
                $prev = $was[$content['id']] ?? null;

                if ($prev === null || $prev['start'] === $content['start']) {
                    continue;
                }

                $shift = strtotime($content['start']) - strtotime($prev['start']);

                if ($shift === $liveShift) {
                    continue;
                }

                $lines[] = sprintf(
                    __($shift < 0 ? 'ui.live_conflict.moves_earlier' : 'ui.live_conflict.moves_later'),
                    '“' . $content['title'] . '”',
                    self::duration(abs($shift)),
                    self::span($content['start'], $content['end'])
                );
            }
        }

        return $lines;
    }

    /** A line of the popup with its first letter in capitals (names like "the stream at…" lead some). */
    private static function sentence(string $line): string
    {
        return mb_strtoupper(mb_substr($line, 0, 1)) . mb_substr($line, 1);
    }

    /** "22/12 18:30–21:00", or "22/12 23:00–23/12 02:00" over midnight (12/22 in English). */
    private static function span(string $startWall, string $endWall): string
    {
        $sameDay = substr($startWall, 0, 10) === substr($endWall, 0, 10);

        return self::day($startWall) . ' ' . substr($startWall, 11, 5) . '–' . ($sameDay ? '' : self::day($endWall) . ' ') . substr($endWall, 11, 5);
    }

    /** A wall-clock day as "22/12" ("12/22" in English). */
    private static function day(string $wall): string
    {
        return str_replace(['d', 'm'], [substr($wall, 8, 2), substr($wall, 5, 2)], local_date_format('d/m'));
    }

    /** A moment in a sentence: "at 23:30" today, "on 23/12 at 01:00" on another day. */
    private static function clock(int $at): string
    {
        $wall = self::wall($at);

        return substr($wall, 0, 10) === substr(self::wall(time()), 0, 10)
            ? sprintf(__('ui.live_conflict.at_time'), substr($wall, 11, 5))
            : sprintf(__('ui.live_conflict.at_day'), self::day($wall), substr($wall, 11, 5));
    }

    private static function wall(int $at): string
    {
        return (string) ContentController::toWall(date(DATE_ATOM, $at));
    }

    /** "45 min", "2 h", "1 h 30 min", "1 day 2 h 30 min". */
    private static function duration(int $seconds): string
    {
        $minutes = intdiv($seconds + 30, 60);
        $parts   = [];

        foreach ([[1440, 'ui.live_conflict.days'], [60, 'ui.live_conflict.hours'], [1, 'ui.live_conflict.minutes']] as [$size, $key]) {
            if ($minutes >= $size) {
                $count    = intdiv($minutes, $size);
                $parts[]  = sprintf(__($size === 1440 && $count === 1 ? 'ui.live_conflict.day' : $key), $count);
                $minutes %= $size;
            }
        }

        return implode(' ', $parts);
    }
}
