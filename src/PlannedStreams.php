<?php
declare(strict_types=1);

/**
 * Streams (see 098_planned_streams.sql): spans of time a creator plans to
 * be live, which group the contents starting inside them. Every dated
 * content has one: where a content lands outside every stream, an
 * automatic one is made around it (untitled, shown dashed, following its
 * contents and deleted once empty) until its form is saved. Two never
 * overlap: LivePlanner keeps them apart and asks the creator when a
 * change would make them meet. A stream can carry its own title (with
 * counters, as content titles), Twitch category, tags and fixed message:
 * what the channel shows while no content is on stage.
 *
 * Moving a stream moves its contents along; one holding a live, finished
 * or collab content stays put (those move on their own).
 */
final class PlannedStreams
{
    public const MAX_DAYS = 14;
    public const TITLE_MAX = 140;
    public const TAGS_MAX = 10;
    public const TAG_MAX = 25;

    public const PIN_MAX = 500;

    /** The usual length of a new stream, when the weekly schedule gives no end. */
    public const DEFAULT_MINUTES = 240;

    private static ?string $rounded = null;

    private const COLUMNS = 'id, starts_at, ends_at, title, title_template, category_id, category_name, array_to_json(tags) AS tags, pin_message, auto';

    /**
     * The streams touching a span, earliest first, each with its
     * contents (ids, and items: id, title, status, together, start, end)
     * by start.
     *
     * @return list<array{key:string, id:int, auto:bool, start:string, end:string, title:?string, title_template:?string,
     *                    category_id:?string, category_name:?string, tags:list<string>, pin_message:?string,
     *                    contents:list<int>, items:list<array>}>
     */
    public static function between(int $userId, DateTimeInterface $from, DateTimeInterface $to): array
    {
        $pdo  = Database::connection();
        $stmt = $pdo->prepare(
            'SELECT ' . self::COLUMNS . '
               FROM planned_streams
              WHERE user_id = ? AND starts_at < ? AND ends_at > ?
              ORDER BY starts_at'
        );
        $stmt->execute([$userId, $to->format(DATE_ATOM), $from->format(DATE_ATOM)]);

        $streams = [];

        foreach ($stmt->fetchAll() as $row) {
            $streams[(int) $row['id']] = self::shape($row) + ['contents' => [], 'items' => []];
        }

        if ($streams === []) {
            return [];
        }

        $stmt = $pdo->prepare(
            "SELECT ps.id AS plan_id, s.id, s.scheduled_start, s.title, s.status, s.collab_session_id IS NOT NULL AS together,
                    s.scheduled_start + make_interval(mins => coalesce(s.planned_minutes, u.content_minutes)) AS ends
               FROM planned_streams ps
               JOIN streams s ON s.user_id = ps.user_id AND s.scheduled_start >= ps.starts_at AND s.scheduled_start < ps.ends_at
               JOIN users u ON u.id = s.user_id
              WHERE ps.id = ANY(CAST(? AS bigint[])) AND s.status <> 'cancelled'
              ORDER BY s.scheduled_start, s.id"
        );
        $stmt->execute([pg_int_array(array_keys($streams))]);

        foreach ($stmt->fetchAll() as $row) {
            $plan = (int) $row['plan_id'];
            $streams[$plan]['contents'][] = (int) $row['id'];
            $streams[$plan]['items'][]    = [
                'id' => (int) $row['id'], 'title' => (string) $row['title'], 'status' => (string) $row['status'],
                'together' => (bool) $row['together'], 'start' => (string) $row['scheduled_start'], 'end' => (string) $row['ends'],
            ];
        }

        return array_values($streams);
    }

    /**
     * The title and fixed message of the stream the creator wrote last that
     * has either (other than one), for the form's "fill in" buttons; without
     * one, the latest fixed message of a content.
     *
     * @return array{title:?string, pin:?string}
     */
    public static function lastOwn(int $userId, ?int $except): array
    {
        $stmt = Database::connection()->prepare(
            "SELECT (SELECT coalesce(title_template, title) FROM planned_streams
                      WHERE user_id = :u AND id <> :x AND coalesce(title_template, title, '') <> '' ORDER BY updated_at DESC, id DESC LIMIT 1) AS title,
                    coalesce(
                        (SELECT pin_message FROM planned_streams
                          WHERE user_id = :u AND id <> :x AND coalesce(pin_message, '') <> '' ORDER BY updated_at DESC, id DESC LIMIT 1),
                        (SELECT pin_message FROM streams
                          WHERE user_id = :u AND coalesce(pin_message, '') <> '' ORDER BY coalesce(scheduled_start, created_at) DESC LIMIT 1)
                    ) AS pin"
        );
        $stmt->execute(['u' => $userId, 'x' => $except ?? 0]);
        $row = $stmt->fetch() ?: [];

        return ['title' => $row['title'] ?? null, 'pin' => $row['pin'] ?? null];
    }

    /** @return ?array one of the user's planned streams, as between() shapes it (without contents) */
    public static function find(int $userId, int $id): ?array
    {
        $stmt = Database::connection()->prepare('SELECT ' . self::COLUMNS . ' FROM planned_streams WHERE id = ? AND user_id = ?');
        $stmt->execute([$id, $userId]);
        $row = $stmt->fetch();

        return $row === false ? null : self::shape($row);
    }

    /** The planned stream whose span holds a moment (a content's start), if any. */
    public static function holding(int $userId, string $at): ?array
    {
        $stmt = Database::connection()->prepare(
            'SELECT ' . self::COLUMNS . ' FROM planned_streams
              WHERE user_id = ? AND starts_at <= CAST(? AS timestamptz) AND ends_at > CAST(? AS timestamptz) LIMIT 1'
        );
        $stmt->execute([$userId, $at, $at]);
        $row = $stmt->fetch();

        return $row === false ? null : self::shape($row);
    }

    /**
     * The planned stream on air at a moment, for a live that began at
     * $since: the last one started that is not over, or was not when the
     * live began (it runs late), else the one starting within half an
     * hour (it began early). The chat bot picks it the same way
     * (pinStreams in bot/src/store.js).
     */
    public static function onAir(int $userId, DateTimeImmutable $at, DateTimeImmutable $since): ?array
    {
        $stmt = Database::connection()->prepare(
            'SELECT ' . self::COLUMNS . " FROM planned_streams
              WHERE user_id = :user AND starts_at <= CAST(:at AS timestamptz) + interval '30 minutes'
                AND ends_at > least(CAST(:at AS timestamptz), CAST(:since AS timestamptz))
           ORDER BY starts_at <= CAST(:at AS timestamptz) DESC, abs(extract(epoch FROM starts_at - CAST(:at AS timestamptz)))
              LIMIT 1"
        );
        $stmt->execute(['user' => $userId, 'at' => $at->format(DATE_ATOM), 'since' => $since->format(DATE_ATOM)]);
        $row = $stmt->fetch();

        return $row === false ? null : self::shape($row);
    }

    /** The next content still to go on stage after a content, in the same stream, by start. */
    public static function nextContent(int $userId, int $contentId): ?int
    {
        $stmt = Database::connection()->prepare(
            "SELECT n.id
               FROM streams c
               JOIN planned_streams ps ON ps.user_id = c.user_id AND c.scheduled_start >= ps.starts_at AND c.scheduled_start < ps.ends_at
               JOIN streams n ON n.user_id = c.user_id AND n.status = 'planned'
                AND n.scheduled_start >= ps.starts_at AND n.scheduled_start < ps.ends_at
                AND (n.scheduled_start, n.id) > (c.scheduled_start, c.id)
              WHERE c.id = ? AND c.user_id = ?
              ORDER BY n.scheduled_start, n.id LIMIT 1"
        );
        $stmt->execute([$contentId, $userId]);
        $next = $stmt->fetchColumn();

        return $next === false ? null : (int) $next;
    }

    /**
     * Reads a stream form: its span, title (prefixes and counters as in
     * content titles), category, tags (Twitch's rules: letters and digits,
     * up to 25 each, 10 at most) and fixed message.
     *
     * @param array{0:?string, 1:?string} $category [id, name], checked by the caller
     * @return array{start:DateTimeImmutable, end:DateTimeImmutable, title:?string, category:array{0:?string, 1:?string}, tags:list<string>, pin:?string}
     * @throws UserError naming what is wrong
     */
    public static function fromInput(array $input, ?DateTimeImmutable $start, ?DateTimeImmutable $end, array $category, array $counters = []): array
    {
        if ($start === null || $end === null || $end <= $start) {
            throw new UserError(__('ui.planned_stream.error_times'));
        }

        if ($end > $start->modify('+' . self::MAX_DAYS . ' days')) {
            throw new UserError(sprintf(__('ui.planned_stream.error_long'), self::MAX_DAYS));
        }

        $title = trim((string) preg_replace('/\s+/u', ' ', (string) ($input['title'] ?? '')));

        if (TitleCounters::reservedLength($title, $counters) > self::TITLE_MAX) {
            throw new UserError(sprintf(__('ui.planned_stream.error_title'), self::TITLE_MAX, TitleCounters::RESERVED));
        }

        $tags = [];

        foreach (preg_split('/,/u', (string) ($input['tags'] ?? '')) ?: [] as $tag) {
            $tag = ltrim(trim($tag), '#');

            if ($tag === '') {
                continue;
            }

            if (!preg_match('/^[\p{L}\p{N}]{1,' . self::TAG_MAX . '}$/u', $tag)) {
                throw new UserError(sprintf(__('ui.planned_stream.error_tag'), $tag, self::TAG_MAX));
            }

            $tags[mb_strtolower($tag)] = $tag;
        }

        if (count($tags) > self::TAGS_MAX) {
            throw new UserError(sprintf(__('ui.planned_stream.error_tags'), self::TAGS_MAX));
        }

        $pin = trim((string) preg_replace('/\s+/u', ' ', (string) ($input['pin_message'] ?? '')));

        return [
            'start'    => $start,
            'end'      => $end,
            'title'    => $title === '' ? null : $title,
            'category' => $category,
            'tags'     => array_values($tags),
            'pin'      => ($input['pin_on'] ?? '') === '1' && $pin !== '' ? mb_substr($pin, 0, self::PIN_MAX) : null,
        ];
    }

    /**
     * Adds a stream or changes one; it becomes the creator's own (no longer
     * automatic). Changing its span never moves its contents: those left
     * outside get streams of their own, and an edge never cuts through a
     * content (see rounded()).
     *
     * @param array{start:DateTimeImmutable, end:DateTimeImmutable, title:?string, category:array{0:?string, 1:?string}, tags:list<string>, pin:?string} $stream
     * @param list<string> $choices how to settle overlaps (see LivePlanner)
     * @return int its id (another stream's, when it was joined into that one)
     * @throws LiveConflict when it would overlap another stream
     * @throws UserError when it is not the user's
     */
    public static function save(int $userId, ?int $id, array $stream, array $choices = []): int
    {
        return (int) LivePlanner::run($userId, $choices, static function (PDO $pdo) use ($userId, $id, $stream): int {
            if ($id !== null) {
                LivePlanner::track($pdo, $userId, LivePlanner::live($pdo, $userId, $id));
            }

            [$start, $end] = self::rounded($pdo, $userId, $id, $stream['start'], $stream['end']);

            $data = [
                'user'     => $userId,
                'start'    => $start->format(DATE_ATOM),
                'end'      => $end->format(DATE_ATOM),
                'title'    => $stream['title'],
                'template' => $stream['title'] === null ? null : TitleCounters::templateFor($userId, $stream['title']),
                'cat_id'   => $stream['category'][0],
                'cat_name' => $stream['category'][1],
                'tags'     => pg_text_array($stream['tags']),
                'pin'      => $stream['pin'],
            ];

            if ($id === null) {
                $stmt = $pdo->prepare(
                    'INSERT INTO planned_streams (user_id, starts_at, ends_at, title, title_template, category_id, category_name, tags, pin_message)
                     VALUES (:user, :start, :end, :title, :template, :cat_id, :cat_name, CAST(:tags AS text[]), :pin) RETURNING id'
                );
                $stmt->execute($data);
                $id = (int) $stmt->fetchColumn();
                LivePlanner::owns($id, []);
            } else {
                $pdo->prepare(
                    'UPDATE planned_streams
                        SET starts_at = :start, ends_at = :end, title = :title, title_template = :template, category_id = :cat_id,
                            category_name = :cat_name, tags = CAST(:tags AS text[]), pin_message = :pin, auto = false, fitted = false
                      WHERE id = :id AND user_id = :user'
                )->execute($data + ['id' => $id]);
                LivePlanner::retrack($pdo, $userId, $id);
            }

            return LivePlanner::apart($pdo, $userId, $id, true);
        });
    }

    /**
     * Moves a stream to start at another time, keeping its length, and its
     * contents along with it by the same amount.
     *
     * @param list<string> $choices how to settle overlaps (see LivePlanner)
     * @return int its id (another stream's, when it was joined into that one)
     * @throws LiveConflict when it would overlap another stream
     * @throws UserError when it holds a content that cannot move with it (live, finished, or in a collab)
     */
    public static function move(int $userId, int $id, DateTimeImmutable $start, array $choices = []): int
    {
        return (int) LivePlanner::run($userId, $choices, static function (PDO $pdo) use ($userId, $id, $start): int {
            $live  = LivePlanner::live($pdo, $userId, $id);
            $shift = $start->getTimestamp() - $live['s'];

            if ($shift === 0) {
                return $id;
            }

            $ids  = LivePlanner::track($pdo, $userId, $live);
            $stmt = $pdo->prepare(
                "SELECT count(*) FILTER (WHERE status <> 'planned') AS fixed, count(*) FILTER (WHERE collab_session_id IS NOT NULL) AS collab
                   FROM streams WHERE id = ANY(CAST(? AS bigint[]))"
            );
            $stmt->execute([pg_int_array($ids)]);
            $held = $stmt->fetch();

            if ((int) $held['fixed'] > 0) {
                throw new UserError(__('ui.planned_stream.error_move_started'));
            }

            if ((int) $held['collab'] > 0) {
                throw new UserError(__('ui.planned_stream.error_move_collab'));
            }

            $pdo->prepare('UPDATE planned_streams SET starts_at = starts_at + make_interval(secs => ?), ends_at = ends_at + make_interval(secs => ?) WHERE id = ?')
                ->execute([$shift, $shift, $id]);
            $pdo->prepare('UPDATE streams SET scheduled_start = scheduled_start + make_interval(secs => ?) WHERE id = ANY(CAST(? AS bigint[]))')
                ->execute([$shift, pg_int_array($ids)]);

            return LivePlanner::apart($pdo, $userId, $id);
        });
    }

    /**
     * Changes when a stream starts and ends, its contents staying where
     * they are: those left outside get streams of their own. An edge never
     * cuts a content (see rounded()). Its span no longer follows its
     * contents afterwards.
     *
     * @param list<string> $choices how to settle overlaps (see LivePlanner)
     * @throws LiveConflict when it would overlap another stream
     * @throws UserError on a wrong or too long span
     */
    public static function resize(int $userId, int $id, DateTimeImmutable $start, DateTimeImmutable $end, array $choices = []): int
    {
        if ($end <= $start) {
            throw new UserError(__('ui.planned_stream.error_times'));
        }

        if ($end > $start->modify('+' . self::MAX_DAYS . ' days')) {
            throw new UserError(sprintf(__('ui.planned_stream.error_long'), self::MAX_DAYS));
        }

        return (int) LivePlanner::run($userId, $choices, static function (PDO $pdo) use ($userId, $id, $start, $end): int {
            $live = LivePlanner::live($pdo, $userId, $id);
            LivePlanner::track($pdo, $userId, $live);
            [$start, $end] = self::rounded($pdo, $userId, $id, $start, $end);

            if (self::$rounded !== null && $start->getTimestamp() === (int) $live['s'] && $end->getTimestamp() === (int) $live['e']) {
                self::$rounded = sprintf(__('ui.planned_stream.rounded_same'), fmt_datetime($start->format(DATE_ATOM), 'd/m H:i'), fmt_datetime($end->format(DATE_ATOM), 'd/m H:i'));
            }

            $pdo->prepare('UPDATE planned_streams SET starts_at = ?, ends_at = ?, fitted = false WHERE id = ? AND user_id = ?')
                ->execute([$start->format(DATE_ATOM), $end->format(DATE_ATOM), $id, $userId]);
            LivePlanner::retrack($pdo, $userId, $id);

            return LivePlanner::apart($pdo, $userId, $id, true);
        });
    }

    /**
     * Deletes a stream. Its contents stay where they are, in an untitled
     * automatic stream of their own (this one, emptied of its data).
     */
    public static function delete(int $userId, int $id): void
    {
        LivePlanner::run($userId, [], static function (PDO $pdo) use ($userId, $id): void {
            $live = LivePlanner::live($pdo, $userId, $id);

            if (LivePlanner::track($pdo, $userId, $live) === []) {
                $pdo->prepare('DELETE FROM planned_streams WHERE id = ?')->execute([$id]);
                return;
            }

            $pdo->prepare(
                "UPDATE planned_streams
                    SET auto = true, fitted = true, title = NULL, title_template = NULL, category_id = NULL, category_name = NULL,
                        tags = '{}', pin_message = NULL, notification_text = NULL
                  WHERE id = ?"
            )->execute([$id]);
        });
    }

    /**
     * Puts a stream's contents in another order. They take the places of
     * the old order: the first starts where the first did, each keeps its
     * own length, and the gap after each place stays (contents that
     * overlapped come one after the other). Contents that cannot
     * move (live, finished, planned together) keep their places, so only
     * those after the last of them change order.
     *
     * @param list<int> $order every content of the stream, by id, in the new order
     * @throws UserError when the list is not the stream's contents, or moves one that cannot move
     */
    public static function reorder(int $userId, int $id, array $order, array $choices = []): void
    {
        LivePlanner::run($userId, $choices, static function (PDO $pdo) use ($userId, $id, $order): void {
            $items = self::itemsOf($pdo, $userId, LivePlanner::live($pdo, $userId, $id));
            $order = array_map('intval', $order);

            if (count($order) !== count($items) || array_diff(array_column($items, 'id'), $order) !== []) {
                throw new UserError(__('ui.planned_stream.error_changed'));
            }

            $byId  = array_column($items, null, 'id');
            $fixed = self::lastFixed($items);

            for ($i = 0; $i <= $fixed; $i++) {
                if ($order[$i] !== $items[$i]['id']) {
                    throw new UserError(__('ui.planned_stream.error_reorder_fixed'));
                }
            }

            $at = $items[0]['s'] ?? 0;

            foreach ($order as $i => $contentId) {
                $item = $byId[$contentId];

                if ($item['s'] !== $at) {
                    $pdo->prepare('UPDATE streams SET scheduled_start = to_timestamp(?) WHERE id = ?')->execute([$at, $contentId]);
                }

                $gap = isset($items[$i + 1]) ? max(0, $items[$i + 1]['s'] - max(array_column(array_slice($items, 0, $i + 1), 'e'))) : 0;
                $at += ($item['e'] - $item['s']) + $gap;
            }

            LivePlanner::owns($id, $order);
            LivePlanner::hold($pdo, $userId, $id);
        });
    }

    /**
     * Puts a content into a stream at a place among its contents: at the
     * start of the first one it goes before, or where the ones before it
     * end (the stream's start when empty), and never before now. The contents after it move
     * later as far as needed for it to fit, keeping their gaps; the stream
     * grows to hold them. It cannot go before a content that cannot move.
     *
     * @throws LiveConflict when the stream would grow into another
     * @throws UserError when the content cannot move, or the place is before a fixed content
     */
    public static function place(int $userId, int $contentId, int $id, int $index, array $choices = []): void
    {
        LivePlanner::run($userId, $choices, static function (PDO $pdo) use ($userId, $contentId, $id, $index): void {
            $stmt = $pdo->prepare(
                "SELECT s.status, s.collab_session_id, coalesce(s.planned_minutes, u.content_minutes) * 60 AS length
                   FROM streams s JOIN users u ON u.id = s.user_id WHERE s.id = ? AND s.user_id = ?"
            );
            $stmt->execute([$contentId, $userId]);
            $content = $stmt->fetch();

            if ($content === false || $content['status'] !== 'planned' || $content['collab_session_id'] !== null) {
                throw new UserError(__('ui.message.planner_not_movable'));
            }

            LivePlanner::focus($contentId);
            $live  = LivePlanner::live($pdo, $userId, $id);
            $items = array_values(array_filter(self::itemsOf($pdo, $userId, $live), static fn (array $i): bool => $i['id'] !== $contentId));
            $index = max(0, min($index, count($items)));

            if ($index <= self::lastFixed($items)) {
                throw new UserError(__('ui.planned_stream.error_place_fixed'));
            }

            $start = match (true) {
                $items === []  => $live['s'],
                $index === 0   => $items[0]['s'],
                default        => max(array_column(array_slice($items, 0, $index), 'e')),
            };
            $start = max($start, (int) ceil(time() / 300) * 300);
            $end  = $start + (int) $content['length'];
            $push = isset($items[$index]) ? max(0, $end - $items[$index]['s']) : 0;

            if ($push > 0) {
                $pdo->prepare('UPDATE streams SET scheduled_start = scheduled_start + make_interval(secs => ?) WHERE id = ANY(CAST(? AS bigint[]))')
                    ->execute([$push, pg_int_array(array_column(array_slice($items, $index), 'id'))]);
            }

            $pdo->prepare('UPDATE streams SET scheduled_start = to_timestamp(?) WHERE id = ?')->execute([$start, $contentId]);

            $ids = array_column($items, 'id');
            array_splice($ids, $index, 0, [$contentId]);
            LivePlanner::owns($id, $ids);
            LivePlanner::hold($pdo, $userId, $id);
        });
    }

    /**
     * A stream's contents in order, with their spans (epoch seconds) and
     * whether each can move.
     *
     * @return list<array{id:int, s:int, e:int, fixed:bool}>
     */
    private static function itemsOf(PDO $pdo, int $userId, array $live): array
    {
        $stmt = $pdo->prepare(
            "SELECT s.id, extract(epoch FROM s.scheduled_start)::bigint AS s,
                    extract(epoch FROM s.scheduled_start + make_interval(mins => coalesce(s.planned_minutes, u.content_minutes)))::bigint AS e,
                    s.status <> 'planned' OR s.collab_session_id IS NOT NULL AS fixed
               FROM streams s JOIN users u ON u.id = s.user_id
              WHERE s.id = ANY(CAST(? AS bigint[]))
              ORDER BY s.scheduled_start, s.id"
        );
        $stmt->execute([pg_int_array(LivePlanner::track($pdo, $userId, $live))]);

        return array_map(static fn (array $r): array => ['id' => (int) $r['id'], 's' => (int) $r['s'], 'e' => (int) $r['e'], 'fixed' => (bool) $r['fixed']], $stmt->fetchAll());
    }

    /** The place of the last content that cannot move (-1 when none). */
    private static function lastFixed(array $items): int
    {
        $last = -1;

        foreach ($items as $i => $item) {
            if ($item['fixed']) {
                $last = $i;
            }
        }

        return $last;
    }

    /**
     * A new stream's span on a day, from the weekly schedule: its start and
     * end that weekday, else the usual start and DEFAULT_MINUTES.
     *
     * @return array{0:DateTimeImmutable, 1:DateTimeImmutable}
     */
    /** Whether another stream already takes part of a span. */
    public static function taken(int $userId, DateTimeImmutable $start, DateTimeImmutable $end, ?int $except = null): bool
    {
        $stmt = Database::connection()->prepare(
            'SELECT 1 FROM planned_streams WHERE user_id = ? AND id <> coalesce(?, 0) AND starts_at < ? AND ends_at > ? LIMIT 1'
        );
        $stmt->execute([$userId, $except, $end->format(DATE_ATOM), $start->format(DATE_ATOM)]);

        return $stmt->fetchColumn() !== false;
    }

    public static function suggestedSpan(int $userId, DateTimeImmutable $day): array
    {
        $schedule = StreamSchedule::forUser($userId);
        $start    = new DateTimeImmutable($day->format('Y-m-d') . ' ' . StreamSchedule::startOn($schedule, $day), $day->getTimezone());
        $endTime  = $schedule[(int) $day->format('N')]['end'] ?? null;
        $end      = $endTime !== null ? new DateTimeImmutable($day->format('Y-m-d') . ' ' . $endTime, $day->getTimezone()) : null;

        if ($end === null || $end <= $start) {
            $end = $end !== null ? $end->modify('+1 day') : $start->modify('+' . self::DEFAULT_MINUTES . ' minutes');
        }

        return [$start, $end];
    }

    /** @throws UserError naming the stream it would overlap */
    private static function checkFree(PDO $pdo, int $userId, ?int $id, DateTimeImmutable $start, DateTimeImmutable $end): void
    {
        $stmt = $pdo->prepare(
            'SELECT starts_at FROM planned_streams
              WHERE user_id = ? AND id <> coalesce(?, 0) AND starts_at < ? AND ends_at > ?
              ORDER BY starts_at LIMIT 1'
        );
        $stmt->execute([$userId, $id, $end->format(DATE_ATOM), $start->format(DATE_ATOM)]);
        $other = $stmt->fetchColumn();

        if ($other !== false) {
            throw new UserError(sprintf(__('ui.planned_stream.error_overlap'), fmt_datetime((string) $other)));
        }
    }

    /**
     * A stream's span with each edge that would cut through a content moved
     * to that content's nearer end, so that it is wholly inside or wholly
     * outside; to the farther one when the nearer would make the span empty
     * or run into another stream. A content of another planned stream is
     * left to the overlap question instead. What changed is kept for
     * roundedNotice().
     *
     * @return array{0:DateTimeImmutable, 1:DateTimeImmutable}
     */
    private static function rounded(PDO $pdo, int $userId, ?int $id, DateTimeImmutable $start, DateTimeImmutable $end): array
    {
        $asked = [$start, $end];
        self::$rounded = null;
        $stmt = $pdo->prepare(
            "SELECT s.scheduled_start AS starts, s.scheduled_start + make_interval(mins => coalesce(s.planned_minutes, :minutes)) AS ends
               FROM streams s
              WHERE s.user_id = :user AND s.status <> 'cancelled' AND s.scheduled_start < :at
                AND s.scheduled_start + make_interval(mins => coalesce(s.planned_minutes, :minutes)) > :at
                AND NOT EXISTS (
                    SELECT 1 FROM planned_streams p
                     WHERE p.user_id = s.user_id AND p.id <> coalesce(CAST(:id AS bigint), 0) AND NOT p.auto
                       AND p.starts_at <= s.scheduled_start AND p.ends_at > s.scheduled_start
                )
              ORDER BY s.scheduled_start LIMIT 1"
        );
        $free = static function (DateTimeImmutable $from, DateTimeImmutable $to) use ($pdo, $userId, $id): bool {
            try {
                self::checkFree($pdo, $userId, $id, $from, $to);
                return $from < $to;
            } catch (UserError) {
                return false;
            }
        };
        $cut = static function (DateTimeImmutable $at) use ($stmt, $userId, $id): ?array {
            $stmt->execute(['minutes' => ContentDefaults::minutes($userId), 'user' => $userId, 'id' => $id, 'at' => $at->format(DATE_ATOM)]);
            $row = $stmt->fetch();

            return $row === false ? null : [new DateTimeImmutable($row['starts']), new DateTimeImmutable($row['ends'])];
        };
        $nearer = static function (DateTimeImmutable $at, array $content): array {
            return $at->getTimestamp() - $content[0]->getTimestamp() <= $content[1]->getTimestamp() - $at->getTimestamp()
                ? [$content[0], $content[1]] : [$content[1], $content[0]];
        };

        if (($content = $cut($start)) !== null) {
            foreach ($nearer($start, $content) as $option) {
                if ($free($option, $end)) {
                    $start = $option;
                    break;
                }
            }
        }

        if (($content = $cut($end)) !== null) {
            foreach ($nearer($end, $content) as $option) {
                if ($free($start, $option)) {
                    $end = $option;
                    break;
                }
            }
        }

        if ($start != $asked[0] || $end != $asked[1]) {
            self::$rounded = sprintf(__('ui.planned_stream.rounded'), fmt_datetime($start->format(DATE_ATOM), 'd/m H:i'), fmt_datetime($end->format(DATE_ATOM), 'd/m H:i'));
        }

        return [$start, $end];
    }

    /** What the last save or resize changed in the asked span, to tell the creator (null when nothing). */
    public static function roundedNotice(): ?string
    {
        return self::$rounded;
    }

    private static function shape(array $row): array
    {
        return [
            'key'            => 'p' . $row['id'],
            'id'             => (int) $row['id'],
            'auto'           => (bool) ($row['auto'] ?? false),
            'start'          => (string) $row['starts_at'],
            'end'            => (string) $row['ends_at'],
            'title'          => $row['title'] !== null ? (string) $row['title'] : null,
            'title_template' => $row['title_template'] !== null ? (string) $row['title_template'] : null,
            'category_id'    => $row['category_id'] !== null ? (string) $row['category_id'] : null,
            'category_name'  => $row['category_name'] !== null ? (string) $row['category_name'] : null,
            'tags'           => array_map('strval', json_decode((string) ($row['tags'] ?? '[]'), true) ?: []),
            'pin_message'    => $row['pin_message'] !== null ? (string) $row['pin_message'] : null,
        ];
    }
}
