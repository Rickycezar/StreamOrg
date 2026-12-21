<?php
declare(strict_types=1);

/**
 * Planned streams (see 096_planned_streams.sql): spans of time a creator
 * plans to be live, which group the contents starting inside them. Two
 * never overlap. A stream can carry its own title (with counters, as
 * content titles), Twitch category, tags and fixed message: what the
 * channel shows while no content is on stage.
 *
 * Contents keep their own times, so a content belongs to the stream whose
 * span holds its start. Dated contents outside every planned stream make
 * one automatic, untitled stream per day in the creator's time zone,
 * never stored until it is changed (made real: see materialize).
 *
 * Moving a stream moves its planned contents along; one with a live,
 * finished or collab content stays put (those move on their own).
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

    /**
     * The streams touching a span, planned and automatic, earliest first,
     * each with the ids of its contents (by start).
     *
     * @return list<array{key:string, id:?int, auto:bool, start:string, end:string, title:?string, title_template:?string,
     *                    category_id:?string, category_name:?string, tags:list<string>, pin_message:?string, contents:list<int>}>
     */
    public static function between(int $userId, DateTimeInterface $from, DateTimeInterface $to): array
    {
        $pdo  = Database::connection();
        $zone = self::zone($userId);

        $stmt = $pdo->prepare(
            'SELECT id, starts_at, ends_at, title, title_template, category_id, category_name, array_to_json(tags) AS tags, pin_message
               FROM planned_streams
              WHERE user_id = ? AND starts_at < ? AND ends_at > ?
              ORDER BY starts_at'
        );
        $stmt->execute([$userId, $to->format(DATE_ATOM), $from->format(DATE_ATOM)]);

        $streams = [];

        foreach ($stmt->fetchAll() as $row) {
            $streams['p' . $row['id']] = self::shape($row) + ['contents' => []];
        }

        $stmt = $pdo->prepare(
            "SELECT s.id, s.scheduled_start,
                    s.scheduled_start + make_interval(mins => coalesce(s.planned_minutes, :minutes)) AS ends,
                    to_char(s.scheduled_start AT TIME ZONE :zone, 'YYYY-MM-DD') AS day,
                    (SELECT ps.id FROM planned_streams ps
                      WHERE ps.user_id = s.user_id AND s.scheduled_start >= ps.starts_at AND s.scheduled_start < ps.ends_at
                      ORDER BY ps.starts_at LIMIT 1) AS plan_id
               FROM streams s
              WHERE s.user_id = :user AND s.status <> 'cancelled' AND s.scheduled_start IS NOT NULL
                AND s.scheduled_start < CAST(:to AS timestamptz) AND s.scheduled_start >= CAST(:from AS timestamptz) - interval '1 day' * :days
              ORDER BY s.scheduled_start, s.id"
        );
        $stmt->execute([
            'user'    => $userId,
            'zone'    => $zone,
            'minutes' => ContentDefaults::minutes($userId),
            'from'    => $from->format(DATE_ATOM),
            'to'      => $to->format(DATE_ATOM),
            'days'    => self::MAX_DAYS,
        ]);

        foreach ($stmt->fetchAll() as $row) {
            if ($row['plan_id'] !== null) {
                if (isset($streams['p' . $row['plan_id']])) {
                    $streams['p' . $row['plan_id']]['contents'][] = (int) $row['id'];
                }
                continue;
            }

            $key = 'd' . $row['day'];

            if (!isset($streams[$key])) {
                $streams[$key] = [
                    'key' => $key, 'id' => null, 'auto' => true, 'start' => $row['scheduled_start'], 'end' => $row['ends'],
                    'title' => null, 'title_template' => null, 'category_id' => null, 'category_name' => null,
                    'tags' => [], 'pin_message' => null, 'contents' => [],
                ];
            }

            $streams[$key]['contents'][] = (int) $row['id'];

            if (strtotime((string) $row['ends']) > strtotime($streams[$key]['end'])) {
                $streams[$key]['end'] = $row['ends'];
            }
        }

        $streams = array_values(array_filter(
            $streams,
            static fn (array $s): bool => strtotime($s['end']) > $from->getTimestamp() && strtotime($s['start']) < $to->getTimestamp()
        ));
        usort($streams, static fn (array $a, array $b): int => strtotime($a['start']) <=> strtotime($b['start']));

        return $streams;
    }

    /** @return ?array one of the user's planned streams, as between() shapes it (without contents) */
    public static function find(int $userId, int $id): ?array
    {
        $stmt = Database::connection()->prepare(
            'SELECT id, starts_at, ends_at, title, title_template, category_id, category_name, array_to_json(tags) AS tags, pin_message
               FROM planned_streams WHERE id = ? AND user_id = ?'
        );
        $stmt->execute([$id, $userId]);
        $row = $stmt->fetch();

        return $row === false ? null : self::shape($row);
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
    public static function fromInput(array $input, ?DateTimeImmutable $start, ?DateTimeImmutable $end, array $category): array
    {
        if ($start === null || $end === null || $end <= $start) {
            throw new UserError(__('ui.planned_stream.error_times'));
        }

        if ($end > $start->modify('+' . self::MAX_DAYS . ' days')) {
            throw new UserError(sprintf(__('ui.planned_stream.error_long'), self::MAX_DAYS));
        }

        $title = trim((string) preg_replace('/\s+/u', ' ', (string) ($input['title'] ?? '')));

        if (mb_strlen($title) > self::TITLE_MAX) {
            throw new UserError(sprintf(__('ui.planned_stream.error_title'), self::TITLE_MAX));
        }

        $tags = [];

        foreach (preg_split('/[\s,]+/u', (string) ($input['tags'] ?? '')) ?: [] as $tag) {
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
     * Adds a stream or changes one. Changing its span here never moves its
     * contents (see move): contents left outside go back to their day's
     * automatic stream, and contents now inside join it.
     *
     * @param array{start:DateTimeImmutable, end:DateTimeImmutable, title:?string, category:array{0:?string, 1:?string}, tags:list<string>, pin:?string} $stream
     * @return int its id
     * @throws UserError when it would overlap another stream, or is not the user's
     */
    public static function save(int $userId, ?int $id, array $stream): int
    {
        return (int) Database::transaction(static function (PDO $pdo) use ($userId, $id, $stream): int {
            self::lock($pdo, $userId);
            self::checkFree($pdo, $userId, $id, $stream['start'], $stream['end']);

            $data = [
                'user'     => $userId,
                'start'    => $stream['start']->format(DATE_ATOM),
                'end'      => $stream['end']->format(DATE_ATOM),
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
            } else {
                $stmt = $pdo->prepare(
                    'UPDATE planned_streams
                        SET starts_at = :start, ends_at = :end, title = :title, title_template = :template, category_id = :cat_id,
                            category_name = :cat_name, tags = CAST(:tags AS text[]), pin_message = :pin
                      WHERE id = :id AND user_id = :user'
                );
                $stmt->execute($data + ['id' => $id]);

                if ($stmt->rowCount() === 0) {
                    throw new UserError(__('ui.message.not_found'));
                }
            }

            return $id;
        });
    }

    /**
     * Moves a stream to start at another time, keeping its length, and its
     * planned contents along with it by the same amount.
     *
     * @throws UserError when it would overlap another stream, or holds a
     *                   content that cannot move with it (live, finished, or in a collab)
     */
    public static function move(int $userId, int $id, DateTimeImmutable $start): void
    {
        Database::transaction(static function (PDO $pdo) use ($userId, $id, $start): void {
            self::lock($pdo, $userId);

            $stream = self::find($userId, $id);

            if ($stream === null) {
                throw new UserError(__('ui.message.not_found'));
            }

            $oldStart = new DateTimeImmutable($stream['start']);
            $shift    = $start->getTimestamp() - $oldStart->getTimestamp();
            $end      = (new DateTimeImmutable($stream['end']))->modify(sprintf('%+d seconds', $shift));

            if ($shift === 0) {
                return;
            }

            $stmt = $pdo->prepare(
                "SELECT count(*) FILTER (WHERE status NOT IN ('planned', 'cancelled')) AS fixed,
                        count(*) FILTER (WHERE collab_session_id IS NOT NULL AND status = 'planned') AS collab
                   FROM streams
                  WHERE user_id = ? AND scheduled_start >= ? AND scheduled_start < ?"
            );
            $stmt->execute([$userId, $stream['start'], $stream['end']]);
            $held = $stmt->fetch();

            if ((int) $held['fixed'] > 0) {
                throw new UserError(__('ui.planned_stream.error_move_started'));
            }

            if ((int) $held['collab'] > 0) {
                throw new UserError(__('ui.planned_stream.error_move_collab'));
            }

            self::checkFree($pdo, $userId, $id, $start, $end);

            $pdo->prepare(
                "UPDATE streams SET scheduled_start = scheduled_start + make_interval(secs => :shift)
                  WHERE user_id = :user AND status = 'planned' AND scheduled_start >= :from AND scheduled_start < :to"
            )->execute(['shift' => $shift, 'user' => $userId, 'from' => $stream['start'], 'to' => $stream['end']]);

            $pdo->prepare('UPDATE planned_streams SET starts_at = ?, ends_at = ? WHERE id = ? AND user_id = ?')
                ->execute([$start->format(DATE_ATOM), $end->format(DATE_ATOM), $id, $userId]);
        });
    }

    /**
     * Makes a day's automatic stream a planned one, spanning its contents
     * (from the first start to the last end), untitled.
     *
     * @return int the new stream's id
     * @throws UserError when that day has no automatic stream
     */
    public static function materialize(int $userId, string $day): int
    {
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $day)) {
            throw new UserError(__('ui.message.invalid_input'));
        }

        $zone = new DateTimeZone(self::zone($userId));
        $from = new DateTimeImmutable($day . ' 00:00', $zone);
        $auto = array_values(array_filter(
            self::between($userId, $from, $from->modify('+1 day')),
            static fn (array $s): bool => $s['key'] === 'd' . $day
        ));

        if ($auto === []) {
            throw new UserError(__('ui.message.not_found'));
        }

        return self::save($userId, null, [
            'start'    => new DateTimeImmutable($auto[0]['start']),
            'end'      => new DateTimeImmutable($auto[0]['end']),
            'title'    => null,
            'category' => [null, null],
            'tags'     => [],
            'pin'      => null,
        ]);
    }

    /** Deletes a stream; its contents stay, back in their day's automatic stream. */
    public static function delete(int $userId, int $id): void
    {
        Database::connection()->prepare('DELETE FROM planned_streams WHERE id = ? AND user_id = ?')->execute([$id, $userId]);
    }

    /**
     * A new stream's span on a day, from the weekly schedule: its start and
     * end that weekday, else the usual start and DEFAULT_MINUTES.
     *
     * @return array{0:DateTimeImmutable, 1:DateTimeImmutable}
     */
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

    /** One stream at a time per creator: saving and moving check the others under this lock. */
    private static function lock(PDO $pdo, int $userId): void
    {
        $pdo->prepare('SELECT pg_advisory_xact_lock(?, ?)')->execute([96, $userId]);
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

    /** The creator's time zone, as the database knows it. */
    private static function zone(int $userId): string
    {
        $stmt = Database::connection()->prepare("SELECT coalesce((SELECT name FROM pg_timezone_names WHERE name = u.timezone LIMIT 1), 'UTC') FROM users u WHERE u.id = ?");
        $stmt->execute([$userId]);

        return (string) ($stmt->fetchColumn() ?: 'UTC');
    }

    private static function shape(array $row): array
    {
        return [
            'key'            => 'p' . $row['id'],
            'id'             => (int) $row['id'],
            'auto'           => false,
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
