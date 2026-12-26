<?php
declare(strict_types=1);

/**
 * Planned content: the streams and videos you intend to make.
 *
 * A piece of content may cover a game or not (a chat-only stream), and a
 * covered game may or may not have a key attached — stream_games.game_key_id
 * is nullable, so "I plan to play this but have no key yet" is a first-class
 * state rather than a missing row.
 */
final class ContentController
{
    private const STATUSES = ['planned', 'live', 'done', 'cancelled'];

    /** A content_key_warnings row that is a date conflict of any kind (the Date conflicts tile). */
    private const CONFLICT_SQL = '(breaks_embargo OR expires_before_use OR misses_deadline OR overdue OR impossible_window)';

    /** Statuses of history: such contents are in the Archived tab and can be neither edited nor moved, only reopened. */
    public const ARCHIVED = ['done', 'cancelled'];

    /** Twitch refuses longer stream titles. */
    public const TWITCH_TITLE_MAX = 140;

    /**
     * Content with what the planner shows about it: games, the first game's
     * thumbnail, and the same warnings as the list (no key, before the
     * embargo, key expiring first). Callers add conditions, then GROUP BY.
     */
    private static function plannerSql(): string
    {
        return "SELECT s.id, s.title, s.status, s.scheduled_start, s.deadline, s.collab_session_id, sp.code AS platform_code,
                    coalesce(s.planned_minutes, (SELECT u.content_minutes FROM users u WHERE u.id = s.user_id)) AS minutes,
                    string_agg(g.title, ', ' ORDER BY sg.play_order) AS games,
                    (array_agg(t.path ORDER BY sg.play_order) FILTER (WHERE t.path IS NOT NULL))[1] AS thumb_path,
                    (array_agg(t.updated_at ORDER BY sg.play_order) FILTER (WHERE t.path IS NOT NULL))[1] AS thumb_version,
                    (array_agg(art.path ORDER BY sg.play_order) FILTER (WHERE art.path IS NOT NULL))[1] AS art_path,
                    (array_agg(art.updated_at ORDER BY sg.play_order) FILTER (WHERE art.path IS NOT NULL))[1] AS art_version,
                    count(sg.game_id) FILTER (WHERE sg.game_key_id IS NULL) AS unkeyed,
                    max(emb.lifts_at)                                       AS embargo_until,
                    bool_or(s.scheduled_start IS NOT NULL
                            AND emb.lifts_at IS NOT NULL
                            AND s.scheduled_start < emb.lifts_at)           AS breaks_embargo,
                    bool_or(s.scheduled_start IS NOT NULL
                            AND k.expires_at IS NOT NULL
                            AND k.status = 'available'
                            AND k.expires_at < s.scheduled_start)           AS expires_before_use
               FROM streams s
               JOIN streaming_platforms sp ON sp.id = s.streaming_platform_id
          LEFT JOIN stream_games sg        ON sg.stream_id = s.id
          LEFT JOIN games g                ON g.id = sg.game_id
          LEFT JOIN game_images t          ON t.game_id = g.id AND t.kind = 'thumb'
          " . GameImages::artJoin('g.id') . "
          LEFT JOIN game_keys k            ON k.id = sg.game_key_id
          LEFT JOIN game_embargoes emb     ON emb.game_id = sg.game_id AND emb.user_id = s.user_id
                                          AND (emb.game_platform_id IS NULL
                                               OR k.game_platform_id IS NULL
                                               OR emb.game_platform_id = k.game_platform_id)
              WHERE s.user_id = :user";
    }

    public static function index(): void
    {
        Auth::requireLogin();

        $pdo    = Database::connection();
        $userId = Auth::id();

        $filters = [
            'status'   => filter_values('status', self::STATUSES),
            'platform' => filter_values('platform'),
            'dated'    => (string) ($_GET['dated'] ?? ''),
            'q'        => trim((string) ($_GET['q'] ?? '')),
            'show'     => in_array($_GET['show'] ?? '', ['conflicts', 'week'], true) ? (string) $_GET['show'] : '',
        ];

        $stmt = $pdo->prepare('SELECT status, count(*) AS total FROM streams WHERE user_id = ? GROUP BY status');
        $stmt->execute([$userId]);
        $counts = array_column($stmt->fetchAll(), 'total', 'status');

        $stmt = $pdo->prepare(
            "SELECT count(*) FROM streams
              WHERE user_id = ? AND status = 'planned'
                AND scheduled_start BETWEEN now() AND now() + interval '7 days'"
        );
        $stmt->execute([$userId]);
        $thisWeek = (int) $stmt->fetchColumn();

        $stmt = $pdo->prepare(
            'SELECT count(DISTINCT stream_id) FILTER (WHERE breaks_embargo)     AS embargo,
                    count(DISTINCT stream_id) FILTER (WHERE expires_before_use) AS expiring,
                    count(DISTINCT stream_id) FILTER (WHERE misses_deadline)    AS late,
                    count(DISTINCT stream_id) FILTER (WHERE overdue)            AS overdue,
                    count(DISTINCT stream_id) FILTER (WHERE impossible_window)  AS impossible,
                    count(DISTINCT stream_id) FILTER (WHERE ' . self::CONFLICT_SQL . ') AS total
               FROM content_key_warnings WHERE user_id = ?'
        );
        $stmt->execute([$userId]);
        $warnings = $stmt->fetch() ?: [];
        $warningTotal = (int) ($warnings['total'] ?? 0);
        unset($warnings['total']);

        $stmt = $pdo->prepare(
            "SELECT count(*) FROM streams
              WHERE user_id = ? AND status = 'planned' AND scheduled_start IS NULL"
        );
        $stmt->execute([$userId]);
        $undated = (int) $stmt->fetchColumn();

        $stmt = $pdo->prepare(
            'SELECT count(DISTINCT game_id) FROM game_embargoes
              WHERE user_id = ? AND lifts_at > now()'
        );
        $stmt->execute([$userId]);
        $embargoed = (int) $stmt->fetchColumn();

        $stmt = $pdo->prepare(self::plannerSql() . "
                AND s.status = 'planned' AND s.scheduled_start IS NULL
           GROUP BY s.id, sp.code
           ORDER BY s.deadline NULLS LAST, s.created_at");
        $stmt->execute(['user' => $userId]);
        $backlog = $stmt->fetchAll();

        $sql = "SELECT s.id, s.title, s.title_template, s.collab_session_id, s.status, s.scheduled_start, s.deadline, s.ended_at, s.vod_url, s.notes, s.pin_message, s.planned_minutes,
                       s.category_id, s.category_name, s.created_at,
                       sp.code AS platform_code,
                       count(sg.game_id)                                     AS game_count,
                       count(sg.game_key_id)                                 AS keyed_count,
                       (array_agg(sg.game_id ORDER BY sg.play_order))[1]     AS game_id,
                       (array_agg(sg.game_key_id ORDER BY sg.play_order))[1] AS game_key_id,
                       (array_agg(g.title ORDER BY sg.play_order))[1]        AS game_title,
                       max(emb.lifts_at)                                     AS embargo_until,
                       min(k.expires_at)                                     AS expires_at,
                       bool_or(s.scheduled_start IS NOT NULL
                               AND emb.lifts_at IS NOT NULL
                               AND s.scheduled_start < emb.lifts_at)         AS breaks_embargo,
                       bool_or(emb.lifts_at IS NOT NULL AND s.deadline IS NOT NULL
                               AND emb.lifts_at > s.deadline)                AS impossible_window,
                       (s.scheduled_start IS NOT NULL AND s.deadline IS NOT NULL
                        AND s.scheduled_start > s.deadline)                  AS misses_deadline,
                       (s.scheduled_start IS NULL AND s.deadline IS NOT NULL
                        AND s.deadline < now())                              AS overdue,
                       string_agg(DISTINCT g.title, ', ')                    AS games,
                       EXISTS (SELECT 1 FROM stream_collaborators c WHERE c.stream_id = s.id) AS is_collab
                  FROM streams s
                  JOIN streaming_platforms sp ON sp.id = s.streaming_platform_id
             LEFT JOIN stream_games sg        ON sg.stream_id = s.id
             LEFT JOIN games g                ON g.id = sg.game_id
             LEFT JOIN game_keys k            ON k.id = sg.game_key_id
             LEFT JOIN game_embargoes emb     ON emb.game_id = sg.game_id AND emb.user_id = s.user_id
                                             AND (emb.game_platform_id IS NULL
                                                  OR k.game_platform_id IS NULL
                                                  OR emb.game_platform_id = k.game_platform_id)
                 WHERE s.user_id = :user";

        $params  = ['user' => $userId];
        $listSql = '';

        if ($filters['status'] !== []) {
            $listSql .= ' AND s.status = ANY(CAST(:status AS text[]))';
            $params['status'] = pg_text_array($filters['status']);
        }

        if ($filters['platform'] !== []) {
            $listSql .= ' AND sp.code = ANY(CAST(:platform AS text[]))';
            $params['platform'] = pg_text_array($filters['platform']);
        }

        if ($filters['q'] !== '') {
            $listSql .= ' AND (s.title ILIKE :q OR g.title ILIKE :q)';
            $params['q'] = '%' . $filters['q'] . '%';
        }

        if ($filters['show'] === 'conflicts') {
            $listSql .= ' AND s.id IN (SELECT stream_id FROM content_key_warnings w WHERE w.user_id = :user AND ' . self::CONFLICT_SQL . ')';
        } elseif ($filters['show'] === 'week') {
            $listSql .= " AND s.status = 'planned' AND s.scheduled_start BETWEEN now() AND now() + interval '7 days'";
        }

        if ($filters['dated'] === 'undated') {
            $listSql .= ' AND s.scheduled_start IS NULL';
        } elseif ($filters['dated'] === 'dated') {
            $listSql .= ' AND s.scheduled_start IS NOT NULL';
        }

        if ($listSql !== '') {
            $sql .= " AND (s.status IN ('" . implode("', '", self::ARCHIVED) . "') OR (TRUE" . $listSql . '))';
        }

        $sql .= ' GROUP BY s.id, sp.code';

        $sql .= ' ORDER BY s.scheduled_start ASC NULLS FIRST, s.deadline ASC NULLS LAST, s.id DESC';

        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        $content = $stmt->fetchAll();

        $stmt = $pdo->prepare(
            "SELECT k.id, k.game_id, k.key_type, k.status, k.expires_at,
                    gp.code AS platform_code, kp.code AS source_code
               FROM game_keys k
               JOIN game_platforms gp ON gp.id = k.game_platform_id
               JOIN key_platforms kp  ON kp.id = k.key_platform_id
              WHERE k.user_id = ?
                AND k.status IN ('available', 'reserved', 'for_giveaway', 'used')
           ORDER BY CASE k.status
                        WHEN 'available'    THEN 1
                        WHEN 'reserved'     THEN 2
                        WHEN 'for_giveaway' THEN 3
                        ELSE 4
                    END, gp.code"
        );
        $stmt->execute([$userId]);
        $keys = $stmt->fetchAll();

        $stmt = $pdo->prepare(
            'SELECT game_id, max(lifts_at) AS lifts_at FROM game_embargoes WHERE user_id = ? GROUP BY game_id'
        );
        $stmt->execute([$userId]);
        $embargoByGame = array_column($stmt->fetchAll(), 'lifts_at', 'game_id');

        $stmt = $pdo->prepare(
            "SELECT c.id, c.title, c.proposed_at, sp.code AS platform_code,
                    string_agg(st.name, '|' ORDER BY st.name) AS cast_names
               FROM collabs c
          LEFT JOIN streaming_platforms sp ON sp.id = c.streaming_platform_id
               JOIN collab_streamers cs    ON cs.collab_id = c.id
               JOIN streamers st           ON st.id = cs.streamer_id
              WHERE c.user_id = ? AND c.status <> 'cancelled'
           GROUP BY c.id, sp.code
           ORDER BY c.title"
        );
        $stmt->execute([$userId]);
        $collabs = $stmt->fetchAll();

        $sponsors = $pdo->query(
            'SELECT code, uses_game_tag FROM key_platforms WHERE tags_content ORDER BY sort_order'
        )->fetchAll();

        View::render('content/index', [
            'counts'      => $counts,
            'thisWeek'    => $thisWeek,
            'warnings'      => $warnings,
            'warningTotal'  => $warningTotal,
            'undated'       => $undated,
            'embargoed'     => $embargoed,
            'defaultDeadline' => (new DateTimeImmutable('+30 days'))->format('Y-m-d\\TH:i'),
            'defaultEmbargo'  => (new DateTimeImmutable('today'))->format('Y-m-d\\TH:i'),
            'embargoByGame' => $embargoByGame,
            'backlog'     => $backlog,
            'schedule'    => StreamSchedule::forUser((int) $userId),
            'contentMinutes' => ContentDefaults::minutes((int) $userId),
            'prefixes'    => ContentDefaults::prefixes((int) $userId),
            'timeline'    => TitleCounters::timeline((int) $userId),
            'collabPrefix' => ContentDefaults::collabPrefix((int) $userId),
            'twitchSchedule' => TwitchSchedule::status((int) $userId),
            'twitchCategories' => Twitch::isConfigured(),
            'content'     => $content,
            'contentArt'  => GameImages::artFor($pdo, array_column($content, 'game_id')),
            'filters'     => $filters,
            'statuses'    => self::STATUSES,
            'keyStatuses' => KeysController::STATUSES,
            'platforms'   => $pdo->query('SELECT code FROM streaming_platforms WHERE is_enabled ORDER BY sort_order')->fetchAll(PDO::FETCH_COLUMN),
            'collabs'     => $collabs,
            'preselect'   => filter_input(INPUT_GET, 'collab', FILTER_VALIDATE_INT) ?: null,
            'keys'        => $keys,
            'keySources'  => $pdo->query('SELECT code FROM key_platforms ORDER BY sort_order')->fetchAll(PDO::FETCH_COLUMN),
            'tagSources'  => array_column($sponsors, 'code'),
            'sponsors'    => $sponsors,
            'titleOrder'  => ContentDefaults::titleOrder((int) $userId),
            'gamePlatforms' => $pdo->query('SELECT code FROM game_platforms ORDER BY sort_order')->fetchAll(PDO::FETCH_COLUMN),
            'twitchLogin' => TwitchUser::connection((int) Auth::id())['twitch_login'] ?? null,
        ], __('ui.nav.content'));
    }

    public static function store(): void
    {
        Auth::requireLogin();
        Csrf::verify();

        $title    = self::oneLine((string) ($_POST['title'] ?? ''));
        $platform = trim((string) ($_POST['platform'] ?? ''));
        $template = TitleCounters::templateFor((int) Auth::id(), $title);

        if ($title === '' || $platform === '') {
            flash('error', __('ui.message.invalid_input'));
            redirect('/content');
        }

        $pdo = Database::connection();

        $stmt = $pdo->prepare('SELECT id FROM streaming_platforms WHERE code = ? AND is_enabled');
        $stmt->execute([$platform]);
        $platformId = $stmt->fetchColumn();

        if ($platformId === false) {
            flash('error', __('ui.message.invalid_input'));
            redirect('/content');
        }

        $status    = in_array($_POST['status'] ?? '', self::STATUSES, true) ? $_POST['status'] : 'planned';
        $scheduled = trim((string) ($_POST['scheduled_start'] ?? ''));
        $gameId    = filter_input(INPUT_POST, 'game_id', FILTER_VALIDATE_INT) ?: null;
        $keyId     = filter_input(INPUT_POST, 'game_key_id', FILTER_VALIDATE_INT) ?: null;

        $deadline = trim((string) ($_POST['deadline'] ?? ''));

        if ($deadline === '') {
            $deadline = (new DateTimeImmutable('+30 days'))->format('Y-m-d H:i:sP');
        }

        $category = self::postedCategory();

        if ($category === false) {
            flash('error', __('ui.message.invalid_input'));
            redirect('/content');
        }

        $userId = (int) Auth::id();
        $write  = static function (PDO $pdo) use ($userId, $platformId, $title, $template, $status, $scheduled, $deadline, $category, $gameId, $keyId, $platform): int {
            $stmt = $pdo->prepare(
                'INSERT INTO streams (user_id, streaming_platform_id, title, title_template, status,
                                      scheduled_start, deadline, notes, category_id, category_name, planned_minutes, pin_message)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?) RETURNING id'
            );
            $stmt->execute([
                $userId,
                $platformId,
                $title,
                $template,
                $status,
                $scheduled !== '' ? $scheduled : null,
                $deadline,
                trim((string) ($_POST['notes'] ?? '')) ?: null,
                $category[0],
                $category[1],
                ContentDefaults::minutesFromInput((string) ($_POST['planned_minutes'] ?? '')),
                self::postedPinMessage(),
            ]);

            $streamId = (int) $stmt->fetchColumn();

            self::assertTitleFits($pdo, $streamId, $platform);

            $collabId = filter_input(INPUT_POST, 'collab_id', FILTER_VALIDATE_INT);

            if ($collabId) {
                $check = $pdo->prepare('SELECT 1 FROM collabs WHERE id = ? AND user_id = ?');
                $check->execute([$collabId, $userId]);

                if ($check->fetchColumn() !== false) {
                    $pdo->prepare('UPDATE streams SET collab_id = ? WHERE id = ?')
                        ->execute([$collabId, $streamId]);

                    $pdo->prepare(
                        'INSERT INTO stream_collaborators (stream_id, streamer_id, role, confirmation, note)
                         SELECT ?, cs.streamer_id, cs.role, cs.confirmation, cs.note
                           FROM collab_streamers cs WHERE cs.collab_id = ?
                         ON CONFLICT DO NOTHING'
                    )->execute([$streamId, $collabId]);

                    $pdo->prepare("UPDATE collabs SET status = 'scheduled' WHERE id = ? AND status <> 'done'")
                        ->execute([$collabId]);
                }
            }

            if ($gameId !== null) {
                if ($keyId !== null) {
                    $check = $pdo->prepare('SELECT 1 FROM game_keys WHERE id = ? AND user_id = ? AND game_id = ?');
                    $check->execute([$keyId, $userId, $gameId]);

                    if ($check->fetchColumn() === false) {
                        $keyId = null;
                    }
                }

                $pdo->prepare(
                    'INSERT INTO stream_games (stream_id, game_id, game_key_id, play_order)
                     VALUES (?, ?, ?, 1) ON CONFLICT DO NOTHING'
                )->execute([$streamId, $gameId, $keyId]);

                $pdo->prepare(
                    "INSERT INTO game_coverage (user_id, game_id, status)
                     VALUES (?, ?, 'scheduled')
                     ON CONFLICT (user_id, game_id) DO UPDATE
                        SET status = 'scheduled'
                      WHERE game_coverage.status IN ('wishlist', 'key_requested', 'key_received')"
                )->execute([$userId, $gameId]);

                if (array_key_exists('embargo_until', $_POST)) {
                    self::writeEmbargo($pdo, $gameId, (string) $_POST['embargo_until']);
                }
            }

            LivePlanner::fitContent($pdo, $userId, $streamId);

            return $streamId;
        };

        if (($_POST['live_check'] ?? '') === '1') {
            try {
                $conflict = LivePlanner::check($userId, LivePlanner::posted(), $write);
            } catch (UserError) {
                $conflict = null;
            }

            json_response(['ok' => $conflict === null] + ($conflict !== null ? ['conflict' => $conflict] : []));
        }

        try {
            LivePlanner::run($userId, LivePlanner::posted(), $write);
        } catch (LiveConflict) {
            flash('error', __('ui.live_conflict.title'));
            redirect('/content');
        } catch (UserError $e) {
            flash('error', $e->getMessage());
            redirect('/content');
        } catch (Throwable $e) {
            ErrorLog::note('content: ' . $e->getMessage());
            flash('error', __('ui.message.server_error'));
            redirect('/content');
        }

        flash('success', __('ui.message.saved'));
        redirect('/content');
    }

    /**
     * Twitch refuses titles over 140 characters: checks the finished title
     * (prefixes included) inside the saving transaction, each counter in it
     * counted as TitleCounters::RESERVED characters so it keeps fitting as
     * the numbers grow.
     *
     * @throws UserError
     */
    private static function assertTitleFits(PDO $pdo, int $streamId, string $platform): void
    {
        if ($platform !== 'twitch') {
            return;
        }

        $stmt = $pdo->prepare('SELECT title, title_template, user_id FROM streams WHERE id = ?');
        $stmt->execute([$streamId]);
        $row    = $stmt->fetch();
        $length = $row && $row['title_template'] !== null
            ? TitleCounters::reservedLength((string) $row['title_template'], TitleCounters::names((int) $row['user_id']))
            : mb_strlen((string) ($row['title'] ?? ''));

        if ($length > self::TWITCH_TITLE_MAX) {
            throw new UserError(sprintf(__('ui.message.title_too_long_counters'), $length, TitleCounters::RESERVED, self::TWITCH_TITLE_MAX));
        }
    }

    /** Collapses newlines and runs of whitespace into single spaces. */
    /**
     * The Twitch category chosen in a content form: [id, name], [null, null]
     * for none, or false when the id is not a Twitch category.
     *
     * @return array{0:?string, 1:?string}|false
     */
    public static function postedCategory(): array|false
    {
        $id = trim((string) ($_POST['category_id'] ?? ''));

        if ($id === '') {
            return [null, null];
        }

        $category = Twitch::category($id);

        return $category === null ? false : [$category['id'], $category['name']];
    }

    private static function oneLine(string $value): string
    {
        return trim((string) preg_replace('/\s+/u', ' ', $value));
    }

    /** AJAX: move content to another status. */
    public static function updateStatus(): void
    {
        Auth::requireLogin();
        Csrf::verify(json: true);

        $id     = filter_input(INPUT_POST, 'id', FILTER_VALIDATE_INT);
        $status = (string) ($_POST['status'] ?? '');

        if ($id === false || $id === null || !in_array($status, self::STATUSES, true)) {
            json_response(['ok' => false, 'error' => __('ui.message.invalid_input')], 400);
        }

        $pdo = Database::connection();

        if (in_array(self::statusOf($id), self::ARCHIVED, true)) {
            json_response(['ok' => false, 'error' => __('ui.message.content_archived')], 409);
        }

        $stmt = $pdo->prepare('UPDATE streams SET status = ? WHERE id = ? AND user_id = ?');
        $stmt->execute([$status, $id, Auth::id()]);

        if ($stmt->rowCount() === 0) {
            json_response(['ok' => false, 'error' => __('ui.message.not_found')], 404);
        }

        if ($status === 'done') {
            $pdo->prepare(
                "UPDATE game_coverage c SET status = 'streamed'
                   FROM stream_games sg
                  WHERE sg.stream_id = ? AND sg.game_id = c.game_id
                    AND c.user_id = ? AND c.status <> 'covered'"
            )->execute([$id, Auth::id()]);
        }

        json_response([
            'ok'     => true,
            'status' => $status,
            'label'  => code_label('stream_status', $status),
        ]);
    }

    /**
     * AJAX: everything about one piece of content, for the detail modal.
     * Returns data rather than markup so the client builds DOM via
     * textContent and nothing user-supplied is ever parsed as HTML.
     */
    public static function show(): void
    {
        Auth::requireLogin();

        $id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);

        if ($id === false || $id === null) {
            json_response(['ok' => false, 'error' => __('ui.message.not_found')], 400);
        }

        $pdo = Database::connection();

        $stmt = $pdo->prepare(
            'SELECT s.*, sp.code AS platform_code, c.title AS collab_title
               FROM streams s
               JOIN streaming_platforms sp ON sp.id = s.streaming_platform_id
          LEFT JOIN collabs c              ON c.id = s.collab_id
              WHERE s.id = ? AND s.user_id = ?'
        );
        $stmt->execute([$id, Auth::id()]);
        $content = $stmt->fetch();

        if ($content === false) {
            json_response(['ok' => false, 'error' => __('ui.message.not_found')], 404);
        }

        $stmt = $pdo->prepare(
            "SELECT g.id, g.title, g.release_date, sg.play_order, sg.note,
                    k.id AS key_id, k.key_type, k.content_type, k.status AS key_status,
                    k.expires_at, gp.code AS key_platform_code, kp.code AS key_source_code,
                    emb.lifts_at AS embargo_until, emb.kind AS embargo_kind,
                    emb.label AS embargo_label, cov.status AS coverage_status
               FROM stream_games sg
               JOIN games g               ON g.id = sg.game_id
          LEFT JOIN game_keys k           ON k.id = sg.game_key_id
          LEFT JOIN game_platforms gp     ON gp.id = k.game_platform_id
          LEFT JOIN key_platforms kp      ON kp.id = k.key_platform_id
          LEFT JOIN game_coverage cov     ON cov.game_id = g.id AND cov.user_id = :user2
          LEFT JOIN LATERAL (
                  SELECT e.lifts_at, e.kind, e.label FROM game_embargoes e
                   WHERE e.game_id = g.id AND e.user_id = :user3
                     AND (e.game_platform_id IS NULL
                          OR k.game_platform_id IS NULL
                          OR e.game_platform_id = k.game_platform_id)
                ORDER BY e.lifts_at DESC LIMIT 1
              ) emb ON true
              WHERE sg.stream_id = :stream
           ORDER BY sg.play_order"
        );
        $stmt->execute(['user2' => Auth::id(), 'user3' => Auth::id(), 'stream' => $id]);
        $games = $stmt->fetchAll();

        $stmt = $pdo->prepare(
            'SELECT st.name, sc.role, sc.confirmation
               FROM stream_collaborators sc
               JOIN streamers st ON st.id = sc.streamer_id
              WHERE sc.stream_id = ?'
        );
        $stmt->execute([$id]);
        $collaborators = $stmt->fetchAll();

        $stmt = $pdo->prepare(
            'SELECT game_title, breaks_embargo, expires_before_use,
                    misses_deadline, overdue, impossible_window
               FROM content_key_warnings WHERE stream_id = ? AND user_id = ?'
        );
        $stmt->execute([$id, Auth::id()]);

        $problems = [];

        foreach ($stmt->fetchAll() as $row) {
            foreach (['breaks_embargo', 'expires_before_use', 'misses_deadline', 'overdue', 'impossible_window'] as $flag) {
                if ($row[$flag]) {
                    $problems[$flag] = __('ui.message.' . $flag);
                }
            }
        }

        json_response([
            'ok'      => true,
            'content' => [
                'id'        => (int) $content['id'],
                'title'     => $content['title'],
                'status'    => $content['status'],
                'status_label'   => code_label('stream_status', $content['status']),
                'platform_label' => code_label('streaming_platform', $content['platform_code']),
                'scheduled' => $content['scheduled_start'] ? fmt_datetime($content['scheduled_start']) : null,
                'deadline'  => $content['deadline'] ? fmt_datetime($content['deadline']) : null,
                'started'   => $content['actual_start'] ? fmt_datetime($content['actual_start']) : null,
                'ended'     => $content['ended_at'] ? fmt_datetime($content['ended_at']) : null,
                'vod_url'   => safe_url($content['vod_url']),
                'notes'     => $content['notes'],
                'collab'    => $content['collab_title'],
                'peak'      => $content['peak_viewers'],
                'avg'       => $content['avg_viewers'],
                'created'   => fmt_datetime($content['created_at']),
                'updated'   => fmt_datetime($content['updated_at']),
            ],
            'images' => (object) ($games === [] ? [] : GameImages::urls($pdo, (int) $games[0]['id'])),
            'games' => array_map(static fn (array $g): array => [
                'title'        => $g['title'],
                'images'       => (object) GameImages::urls($pdo, (int) $g['id']),
                'release_date' => $g['release_date'] ? fmt_date($g['release_date']) : null,
                'note'         => $g['note'],
                'coverage'     => $g['coverage_status'] ? code_label('coverage_status', $g['coverage_status']) : null,
                'embargo'      => $g['embargo_until']
                    ? fmt_datetime($g['embargo_until'])
                        . ' (' . code_label('embargo_kind', $g['embargo_kind'])
                        . ($g['embargo_label'] ? ' — ' . $g['embargo_label'] : '') . ')'
                    : null,
                'key'          => $g['key_id'] === null ? null : [
                    'type'      => code_label('key_type', $g['key_type']),
                    'content'   => code_label('content_type', $g['content_type']),
                    'status'    => code_label('key_status', $g['key_status']),
                    'platform'  => code_label('game_platform', $g['key_platform_code']),
                    'source'    => code_label('key_platform', $g['key_source_code']),
                    'expires'   => $g['expires_at'] ? fmt_date($g['expires_at']) : null,
                ],
            ], $games),
            'collaborators' => array_map(static fn (array $c): array => [
                'name'         => $c['name'],
                'role'         => code_label('collab_role', $c['role']),
                'confirmation' => code_label('confirmation', $c['confirmation']),
            ], $collaborators),
            'problems' => array_values($problems),
        ]);
    }

    /**
     * Writes the game's all-platform release embargo.
     *
     * Blank means no restriction, stored as today rather than deleting the
     * row, so a game always carries an explicit answer. Marked manual so a
     * later API refresh will not overwrite a date set by hand.
     */
    /**
     * The embargo date typed in a content form, for one game: it changes
     * the game's most recent embargo (the one the forms and lists show),
     * or adds a release embargo when the game has none. Left empty,
     * nothing changes.
     */
    private static function writeEmbargo(PDO $pdo, int $gameId, string $value): void
    {
        $lifts = trim($value);

        if ($lifts === '') {
            return;
        }

        $stmt = $pdo->prepare('SELECT id FROM game_embargoes WHERE user_id = ? AND game_id = ? ORDER BY lifts_at DESC, id DESC LIMIT 1');
        $stmt->execute([Auth::id(), $gameId]);
        $latest = $stmt->fetchColumn();

        if ($latest !== false) {
            $pdo->prepare("UPDATE game_embargoes SET lifts_at = ?, source = 'manual' WHERE id = ?")->execute([$lifts, $latest]);
            return;
        }

        $pdo->prepare(
            "INSERT INTO game_embargoes (user_id, game_id, kind, lifts_at, source)
             VALUES (?, ?, 'release', ?, 'manual')"
        )->execute([Auth::id(), $gameId, $lifts]);
    }

    /**
     * Sets the game a piece of content covers (and the key for it), or
     * none: the link is replaced, and no key changes status — a key only
     * changes when its owner says so. A key must be theirs and for that
     * game, or it is left out.
     */
    private static function setGame(PDO $pdo, int $streamId, ?int $gameId, ?int $keyId): void
    {
        $pdo->prepare('DELETE FROM stream_games WHERE stream_id = ?')->execute([$streamId]);

        if ($gameId === null) {
            return;
        }

        $check = $pdo->prepare('SELECT 1 FROM games WHERE id = ?');
        $check->execute([$gameId]);

        if ($check->fetchColumn() === false) {
            throw new UserError(__('ui.message.invalid_input'));
        }

        if ($keyId !== null) {
            $check = $pdo->prepare('SELECT 1 FROM game_keys WHERE id = ? AND user_id = ? AND game_id = ?');
            $check->execute([$keyId, Auth::id(), $gameId]);

            if ($check->fetchColumn() === false) {
                $keyId = null;
            }
        }

        $pdo->prepare('INSERT INTO stream_games (stream_id, game_id, game_key_id, play_order) VALUES (?, ?, ?, 1)')
            ->execute([$streamId, $gameId, $keyId]);

        $pdo->prepare(
            "INSERT INTO game_coverage (user_id, game_id, status)
             VALUES (?, ?, 'scheduled')
             ON CONFLICT (user_id, game_id) DO UPDATE
                SET status = 'scheduled'
              WHERE game_coverage.status IN ('wishlist', 'key_requested', 'key_received')"
        )->execute([Auth::id(), $gameId]);
    }

    /** AJAX: inline edit of one piece of content. */
    public static function update(): void
    {
        Auth::requireLogin();
        Csrf::verify(json: true);

        $id = filter_input(INPUT_POST, 'id', FILTER_VALIDATE_INT);

        if ($id === false || $id === null) {
            json_response(['ok' => false, 'error' => __('ui.message.not_found')], 400);
        }

        if (in_array(self::statusOf($id), self::ARCHIVED, true)) {
            json_response(['ok' => false, 'error' => __('ui.message.content_archived')], 409);
        }

        $title = self::oneLine((string) ($_POST['title'] ?? ''));

        if ($title === '') {
            json_response(['ok' => false, 'error' => __('ui.message.invalid_input')], 400);
        }

        $pdo = Database::connection();

        $stmt = $pdo->prepare('SELECT id FROM streaming_platforms WHERE code = ? AND is_enabled');
        $stmt->execute([(string) ($_POST['platform'] ?? '')]);
        $platformId = $stmt->fetchColumn();

        if ($platformId === false) {
            json_response(['ok' => false, 'error' => __('ui.message.invalid_input')], 400);
        }

        $status    = in_array($_POST['status'] ?? '', self::STATUSES, true) ? $_POST['status'] : 'planned';
        $scheduled = trim((string) ($_POST['scheduled_start'] ?? '')) ?: null;
        $deadline  = trim((string) ($_POST['deadline'] ?? '')) ?: null;
        $minutes   = ContentDefaults::minutesFromInput((string) ($_POST['planned_minutes'] ?? ''));

        $template = TitleCounters::templateFor((int) Auth::id(), $title);
        $notice   = null;

        $writer = static fn (?string $scheduled, ?int $minutes): Closure => static function (PDO $pdo) use (
            $id, $template, $title, $platformId, $status, $scheduled, $deadline, $minutes
        ): void {
            $stmt = $pdo->prepare(
                'UPDATE streams
                    SET title = :title, streaming_platform_id = :platform, status = :status,
                        scheduled_start = :scheduled, deadline = :deadline,
                        planned_minutes = coalesce(:minutes, planned_minutes),
                        vod_url = :vod, notes = :notes, title_template = :template,
                        pin_message = CASE WHEN :pin_sent THEN :pin ELSE pin_message END
                  WHERE id = :id AND user_id = :user'
            );
            $stmt->execute([
                'template'  => $template,
                'title'     => $title,
                'platform'  => $platformId,
                'status'    => $status,
                'scheduled' => $scheduled,
                'deadline'  => $deadline,
                'minutes'   => $minutes,
                'vod'       => safe_url($_POST['vod_url'] ?? null),
                'notes'     => trim((string) ($_POST['notes'] ?? '')) ?: null,
                'pin_sent'  => array_key_exists('pin_message', $_POST) ? 'true' : 'false',
                'pin'       => self::postedPinMessage(),
                'id'        => $id,
                'user'      => Auth::id(),
            ]);

            if ($stmt->rowCount() === 0) {
                throw new UserError(__('ui.message.not_found'));
            }

            self::assertTitleFits($pdo, $id, (string) ($_POST['platform'] ?? ''));
            LivePlanner::fitContent($pdo, (int) Auth::id(), $id);
        };

        $current = $pdo->prepare(
            'SELECT s.scheduled_start, coalesce(s.planned_minutes, u.content_minutes) AS minutes, s.collab_session_id
               FROM streams s JOIN users u ON u.id = s.user_id WHERE s.id = ? AND s.user_id = ?'
        );
        $current->execute([$id, Auth::id()]);
        $before = $current->fetch();

        if ($before !== false && $before['collab_session_id'] !== null) {
            $was = $before['scheduled_start'] !== null ? (new DateTimeImmutable($before['scheduled_start']))->getTimestamp() : null;
            $now = $scheduled !== null ? (new DateTimeImmutable($scheduled))->getTimestamp() : null;

            $longer = $minutes !== null && $minutes !== (int) $before['minutes'];

            if ($was !== $now || $longer) {
                try {
                    if (($conflict = LivePlanner::check((int) Auth::id(), LivePlanner::posted(), $writer($scheduled, $minutes))) !== null) {
                        json_response(['ok' => false, 'conflict' => $conflict], 409);
                    }

                    $notice = CollabSessions::guardTimeChange((int) Auth::id(), $id, $scheduled !== null ? new DateTimeImmutable($scheduled) : null, $minutes);
                } catch (UserError $e) {
                    json_response(['ok' => false, 'error' => $e->getMessage()], 409);
                }

                if ($notice !== null) {
                    $scheduled = $before['scheduled_start'];
                    $minutes   = null;
                }
            }
        }

        try {
            LivePlanner::run((int) Auth::id(), LivePlanner::posted(), $writer($scheduled, $minutes));
        } catch (LiveConflict $c) {
            LivePlanner::answer($c);
        } catch (UserError $e) {
            json_response(['ok' => false, 'error' => $e->getMessage()], 400);
        }


        if (array_key_exists('category_id', $_POST)) {
            $category = self::postedCategory();

            if ($category === false) {
                json_response(['ok' => false, 'error' => __('ui.message.invalid_input')], 400);
            }

            $pdo->prepare('UPDATE streams SET category_id = ?, category_name = ? WHERE id = ? AND user_id = ?')
                ->execute([$category[0], $category[1], $id, Auth::id()]);
        }

        if (array_key_exists('game_id', $_POST)) {
            try {
                self::setGame(
                    $pdo,
                    $id,
                    filter_input(INPUT_POST, 'game_id', FILTER_VALIDATE_INT) ?: null,
                    filter_input(INPUT_POST, 'game_key_id', FILTER_VALIDATE_INT) ?: null
                );
            } catch (UserError $e) {
                json_response(['ok' => false, 'error' => $e->getMessage()], 400);
            }
        }

        if (array_key_exists('embargo_until', $_POST)) {
            $rawEmbargo = (string) $_POST['embargo_until'];

            $games = $pdo->prepare(
                'SELECT sg.game_id FROM stream_games sg
                   JOIN streams s ON s.id = sg.stream_id
                  WHERE sg.stream_id = ? AND s.user_id = ?'
            );
            $games->execute([$id, Auth::id()]);

            foreach ($games->fetchAll(PDO::FETCH_COLUMN) as $gameId) {
                self::writeEmbargo($pdo, (int) $gameId, $rawEmbargo);
            }
        }

        json_response(['ok' => true, 'message' => $notice !== null ? __('ui.message.saved') . ' ' . $notice : __('ui.message.saved')]);
    }

    /**
     * AJAX: delete one piece of content.
     *
     * The games and collaborators attached to it cascade away with it;
     * the keys themselves do not, they simply become unattached. Title
     * numbers after it move down on their own (streamorg_renumber_titles).
     * Content planned together with others leaves that joint plan first
     * (the host's cancels it), so the others are told.
     */
    public static function delete(): void
    {
        Auth::requireLogin();
        Csrf::verify(json: true);

        $id = filter_input(INPUT_POST, 'id', FILTER_VALIDATE_INT);

        if ($id === false || $id === null) {
            json_response(['ok' => false, 'error' => __('ui.message.not_found')], 400);
        }

        $linked = Database::connection()->prepare('SELECT collab_session_id FROM streams WHERE id = ? AND user_id = ?');
        $linked->execute([$id, Auth::id()]);
        $sessionId = $linked->fetchColumn();

        if ($sessionId) {
            try {
                CollabSessions::leave((int) Auth::id(), (int) $sessionId);
            } catch (UserError) {
            }
        }

        $deleted = Database::transaction(static function (PDO $pdo) use ($id): bool {
            $own = $pdo->prepare('SELECT 1 FROM streams WHERE id = ? AND user_id = ? FOR UPDATE');
            $own->execute([$id, Auth::id()]);

            if ($own->fetchColumn() === false) {
                return false;
            }

            $pdo->prepare('DELETE FROM streams WHERE id = ? AND user_id = ?')->execute([$id, Auth::id()]);

            return true;
        });

        if (!$deleted) {
            json_response(['ok' => false, 'error' => __('ui.message.not_found')], 404);
        }

        json_response(['ok' => true, 'message' => __('ui.message.deleted')]);
    }

    /**
     * AJAX: what "Send to Twitch" would change, for the confirmation step.
     * Reads the channel but changes nothing.
     */
    public static function twitchPreview(): void
    {
        Auth::requireLogin();

        $id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);

        if (!$id) {
            json_response(['ok' => false, 'error' => __('ui.message.not_found')], 400);
        }

        try {
            $plan = TwitchPush::plan((int) Auth::id(), $id, (string) ($_GET['category'] ?? '') ?: null);
        } catch (UserError $e) {
            json_response(['ok' => false, 'error' => $e->getMessage()], 400);
        } catch (Throwable $e) {
            ErrorLog::note('Twitch preview: ' . $e->getMessage());
            json_response(['ok' => false, 'error' => __('ui.message.server_error')], 500);
        }

        json_response(['ok' => true, 'plan' => $plan]);
    }

    /** AJAX: sends the stream's title, category and sponsor tags to Twitch. */
    public static function twitchPush(): void
    {
        Auth::requireLogin();
        Csrf::verify(json: true);

        $id = filter_input(INPUT_POST, 'id', FILTER_VALIDATE_INT);

        if (!$id) {
            json_response(['ok' => false, 'error' => __('ui.message.not_found')], 400);
        }

        try {
            $plan = TwitchPush::push((int) Auth::id(), $id, (string) ($_POST['category'] ?? '') ?: null);
            ChatBot::wakePins((int) Auth::id());
        } catch (UserError $e) {
            json_response(['ok' => false, 'error' => $e->getMessage()], 400);
        } catch (Throwable $e) {
            ErrorLog::note('Twitch push: ' . $e->getMessage());
            json_response(['ok' => false, 'error' => __('ui.message.server_error')], 500);
        }

        json_response([
            'ok'      => true,
            'status'  => $plan['status'],
            'message' => sprintf(__('ui.message.twitch_sent'), $plan['login'])
                . ($plan['status'] === 'live' ? ' ' . __('ui.message.twitch_marked_live') : ''),
        ]);
    }

    /** AJAX: sends the planned content to the Twitch channel schedule. */
    public static function twitchSchedule(): void
    {
        Auth::requireLogin();
        Csrf::verify(json: true);

        $userId = (int) Auth::id();

        try {
            $result = TwitchSchedule::send($userId);
        } catch (UserError $e) {
            json_response(['ok' => false, 'error' => $e->getMessage()], 400);
        }

        $done = $result['created'] + $result['updated'] + $result['removed'] + $result['unchanged'];

        if ($result['failed'] > 0 && $done === 0) {
            json_response(['ok' => false, 'error' => sprintf(__('ui.message.twitch_schedule_failed'), (string) $result['error'])], 502);
        }

        json_response([
            'ok'      => true,
            'message' => sprintf(__('ui.message.twitch_schedule_sent'), $result['created'], $result['updated'], $result['removed'])
                . ($result['failed'] > 0 ? ' ' . sprintf(__('ui.message.twitch_schedule_some_failed'), $result['failed'], (string) $result['error']) : ''),
            'status'  => TwitchSchedule::describe(TwitchSchedule::status($userId)),
        ]);
    }

    /**
     * The calendar works in "wall-clock" time: dates go to the browser as
     * local times in the user's profile time zone, with no offset, and come
     * back the same way. The browser's own zone never enters into it, so
     * 20:00 means 20:00 for the user wherever their computer thinks it is.
     */
    public static function toWall(?string $timestamp): ?string
    {
        return $timestamp === null ? null
            : (new DateTimeImmutable($timestamp))
                ->setTimezone(new DateTimeZone(date_default_timezone_get()))
                ->format('Y-m-d\TH:i:s');
    }

    /** "2026-10-05T20:00:00" in the user's zone -> a timestamp, or null when malformed. */
    public static function fromWall(string $wall): ?DateTimeImmutable
    {
        $date = DateTimeImmutable::createFromFormat(
            '!Y-m-d\TH:i:s',
            substr($wall, 0, 19),
            new DateTimeZone(date_default_timezone_get())
        );

        return $date === false ? null : $date;
    }

    /**
     * One planner item, shaped as a FullCalendar event (and reused for the
     * backlog). Only planned content can be moved or resized; its length is
     * its own, or the user's usual content length. Content without a key
     * says so when hovered; only a broken embargo or a key expiring first
     * marks it in red.
     *
     * @return array<string,mixed>
     */
    public static function plannerItem(array $row): array
    {
        $warnings = array_values(array_filter([
            $row['breaks_embargo']        ? __('ui.label.before_embargo') : null,
            $row['expires_before_use']    ? __('ui.label.expires_first') : null,
        ]));

        $start = self::toWall($row['scheduled_start']);

        return [
            'id'         => (string) $row['id'],
            'title'      => $row['title'],
            'start'      => $start,
            'end'        => $start === null ? null
                : (new DateTimeImmutable($start))->modify('+' . (int) $row['minutes'] . ' minutes')->format('Y-m-d\TH:i:s'),
            'editable'   => $row['status'] === 'planned',
            'classNames' => array_merge(
                ['status-' . $row['status']],
                $row['breaks_embargo'] || $row['expires_before_use'] ? ['has-warning'] : [],
                $row['collab_session_id'] ? ['is-together'] : []
            ),
            'extendedProps' => [
                'status'      => $row['status'],
                'together'    => $row['collab_session_id'] ? (int) $row['collab_session_id'] : null,
                'minutes'     => (int) $row['minutes'],
                'statusLabel' => code_label('stream_status', $row['status']),
                'games'       => $row['games'],
                'thumb'       => $row['thumb_path'] !== null
                    ? GameImages::publicUrl($row['thumb_path'], (string) $row['thumb_version'])
                    : null,
                'art'         => $row['art_path'] !== null
                    ? GameImages::publicUrl($row['art_path'], (string) $row['art_version'])
                    : ($row['games'] !== null ? url('/assets/game-missing.svg') : null),
                'deadline'    => $row['deadline'] ? fmt_date($row['deadline']) : null,
                'deadlineShort' => $row['deadline'] ? fmt_datetime($row['deadline'], 'd/m') : null,
                'warnings'    => $warnings,
            ],
        ];
    }

    /** GET: the user's dated content between FullCalendar's start and end. */
    public static function calendar(): void
    {
        Auth::requireLogin();

        $from = self::fromWall((string) ($_GET['start'] ?? ''));
        $to   = self::fromWall((string) ($_GET['end'] ?? ''));

        if ($from === null || $to === null || $to <= $from || $from->diff($to)->days > 62) {
            json_response(['ok' => false, 'error' => __('ui.message.invalid_input')], 400);
        }

        $stmt = Database::connection()->prepare(self::plannerSql() . "
                AND s.scheduled_start >= :from AND s.scheduled_start < :to
           GROUP BY s.id, sp.code
           ORDER BY s.scheduled_start");
        $stmt->execute([
            'user' => Auth::id(),
            'from' => $from->format(DATE_ATOM),
            'to'   => $to->format(DATE_ATOM),
        ]);

        json_response(array_map([self::class, 'plannerItem'], $stmt->fetchAll()));
    }

    /**
     * POST: sets or clears one item's date and time, from a drop on the
     * calendar or a drag back to the backlog, and with "minutes" its length
     * (a resize). Only planned content moves: what is live, done or
     * cancelled already happened (or will not).
     */
    public static function schedule(): void
    {
        Auth::requireLogin();
        Csrf::verify(json: true);

        $id      = filter_input(INPUT_POST, 'id', FILTER_VALIDATE_INT);
        $wall    = trim((string) ($_POST['start'] ?? ''));
        $when    = $wall === '' ? null : self::fromWall($wall);
        $rawLen  = trim((string) ($_POST['minutes'] ?? ''));
        $minutes = $rawLen === '' ? null : ContentDefaults::minutesFromInput($rawLen);

        if (!$id || ($wall !== '' && $when === null) || ($rawLen !== '' && $minutes === null)) {
            json_response(['ok' => false, 'error' => __('ui.message.invalid_input')], 400);
        }

        self::moveTo($id, $when, $minutes);
    }

    /** A content of the user's status, or null when it is not theirs. */
    private static function statusOf(int $id): ?string
    {
        $stmt = Database::connection()->prepare('SELECT status FROM streams WHERE id = ? AND user_id = ?');
        $stmt->execute([$id, Auth::id()]);
        $status = $stmt->fetchColumn();

        return $status === false ? null : (string) $status;
    }

    /**
     * POST /content/reopen — brings an archived content back: a cancelled
     * one is planned again; a finished one stays history, and a new,
     * undated planned copy of it (same title, platform, games, category,
     * length, notes and fixed message) is made instead.
     */
    public static function reopen(): void
    {
        Auth::requireLogin();
        Csrf::verify(json: true);

        $id     = filter_input(INPUT_POST, 'id', FILTER_VALIDATE_INT) ?: 0;
        $status = self::statusOf($id);
        $pdo    = Database::connection();

        if ($status === 'cancelled') {
            $pdo->prepare("UPDATE streams SET status = 'planned' WHERE id = ? AND user_id = ? AND status = 'cancelled'")->execute([$id, Auth::id()]);
            flash('success', __('ui.message.content_reopened'));
            json_response(['ok' => true]);
        }

        if ($status !== 'done') {
            json_response(['ok' => false, 'error' => __('ui.message.not_found')], 404);
        }

        Database::transaction(static function (PDO $pdo) use ($id): void {
            $stmt = $pdo->prepare(
                "INSERT INTO streams (user_id, streaming_platform_id, title, title_template, status, notes, planned_minutes, category_id, category_name, pin_message)
                 SELECT user_id, streaming_platform_id, title, title_template, 'planned', notes, planned_minutes, category_id, category_name, pin_message
                   FROM streams WHERE id = ? AND user_id = ?
                 RETURNING id"
            );
            $stmt->execute([$id, Auth::id()]);
            $copy = (int) $stmt->fetchColumn();

            $pdo->prepare('INSERT INTO stream_games (stream_id, game_id, play_order, note) SELECT ?, game_id, play_order, note FROM stream_games WHERE stream_id = ?')
                ->execute([$copy, $id]);
        });

        flash('success', __('ui.message.content_copied'));
        json_response(['ok' => true]);
    }

    /** GET /content/game-info?id=… — the details of a content's games, to present them on stream (an HTML partial for the modal). */
    public static function gameInfo(): void
    {
        Auth::requireLogin();

        $games = GameDetails::forContent((int) Auth::id(), filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT) ?: 0);

        if ($games === null) {
            json_response(['ok' => false, 'error' => __('ui.message.not_found')], 404);
        }

        header('Content-Type: text/html; charset=utf-8');
        echo View::partial('content/game_info', ['games' => $games]);
    }

    /** POST /content/game-price — a Steam game's price now, asked of Steam on demand (JSON). */
    public static function gamePrice(): void
    {
        Auth::requireLogin();
        Csrf::verify(json: true);

        try {
            $price = GameDetails::price(filter_input(INPUT_POST, 'game', FILTER_VALIDATE_INT) ?: 0);
        } catch (UserError $e) {
            json_response(['ok' => false, 'error' => $e->getMessage()], 409);
        }

        $text = $price['free'] && $price['price'] === null ? __('ui.game_info.free') : ($price['price'] ?? __('ui.game_info.price_none'));

        json_response([
            'ok'       => true,
            'text'     => $text,
            'regular'  => $price['regular'],
            'discount' => $price['discount'],
            'checked'  => sprintf(__('ui.game_info.checked_at'), (new DateTimeImmutable())->setTimezone(new DateTimeZone(date_default_timezone_get()))->format('H:i')),
        ]);
    }

    /**
     * GET /content/today-slot?minutes=…&id=… — where content of that
     * length would go today (the form's "Today" button), leaving out the
     * content being edited.
     */
    public static function todaySlot(): void
    {
        Auth::requireLogin();

        $minutes = ContentDefaults::minutesFromInput((string) ($_GET['minutes'] ?? '')) ?? ContentDefaults::minutes((int) Auth::id());
        $skip    = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT) ?: null;
        $when    = TodaySlot::find(Database::connection(), (int) Auth::id(), $minutes, $skip);

        if ($when === null) {
            json_response(['ok' => false, 'error' => __('ui.message.today_full')], 409);
        }

        json_response(['ok' => true, 'start' => $when->format('Y-m-d\TH:i')]);
    }

    /**
     * Sets (or clears) a planned item's start and answers with it as a
     * planner item; it joins the stream it lands in, which grows to hold
     * it (see LivePlanner::fitContent; an overlap answers conflict: …
     * until POST resolve[] says what to do). A content planned together
     * with others first asks (confirm: true) unless POST confirm=1; then
     * the change goes to them as a proposal (proposed: true) and the item
     * stays where it was.
     */
    private static function moveTo(int $id, ?DateTimeImmutable $when, ?int $minutes): never
    {
        $userId = (int) Auth::id();
        $pdo    = Database::connection();
        $status = $pdo->prepare('SELECT status, collab_session_id FROM streams WHERE id = ? AND user_id = ?');
        $status->execute([$id, $userId]);
        $row = $status->fetch();

        if ($row === false || $row['status'] !== 'planned') {
            json_response(['ok' => false, 'error' => __('ui.message.planner_not_movable')], 409);
        }

        $write = static function (PDO $pdo) use ($id, $when, $minutes, $userId): void {
            $stmt = $pdo->prepare(
                "UPDATE streams SET scheduled_start = ?, planned_minutes = coalesce(?, planned_minutes)
                  WHERE id = ? AND user_id = ? AND status = 'planned'"
            );
            $stmt->execute([$when?->format(DATE_ATOM), $minutes, $id, $userId]);

            if ($stmt->rowCount() === 0) {
                throw new UserError(__('ui.message.planner_not_movable'));
            }

            LivePlanner::fitContent($pdo, $userId, $id);
        };

        if (($_POST['confirm'] ?? '') !== '1') {
            $question = CollabSessions::confirmTimeChange($userId, $id, $when, $minutes);

            if ($question !== null) {
                json_response(['ok' => false, 'confirm' => true, 'title' => __('ui.message.together_move_title'), 'error' => $question], 409);
            }
        }

        try {
            if ($row['collab_session_id'] !== null && ($conflict = LivePlanner::check($userId, LivePlanner::posted(), $write)) !== null) {
                json_response(['ok' => false, 'conflict' => $conflict], 409);
            }

            $proposed = CollabSessions::guardTimeChange($userId, $id, $when, $minutes);
        } catch (UserError $e) {
            json_response(['ok' => false, 'error' => $e->getMessage()], 409);
        }

        if ($proposed !== null) {
            json_response(['ok' => false, 'proposed' => true, 'error' => $proposed], 409);
        }

        try {
            LivePlanner::run($userId, LivePlanner::posted(), $write);
        } catch (LiveConflict $c) {
            LivePlanner::answer($c);
        } catch (UserError $e) {
            json_response(['ok' => false, 'error' => $e->getMessage()], 409);
        }

        $stmt = $pdo->prepare(self::plannerSql() . ' AND s.id = :id GROUP BY s.id, sp.code');
        $stmt->execute(['user' => Auth::id(), 'id' => $id]);

        json_response([
            'ok'    => true,
            'item'  => self::plannerItem($stmt->fetch()),
            'label' => $when === null ? null : fmt_datetime($when->format(DATE_ATOM)),
        ]);
    }

    /**
     * The message to pin in chat while the content is live, as posted:
     * one line (Twitch posts a single line), at most 500 characters; none
     * when its checkbox is off (the text is dropped with it).
     */
    private static function postedPinMessage(): ?string
    {
        if (($_POST['pin_on'] ?? '') !== '1') {
            return null;
        }

        $text = trim((string) preg_replace('/\s+/u', ' ', (string) ($_POST['pin_message'] ?? '')));

        return $text === '' ? null : mb_substr($text, 0, 500);
    }
}
