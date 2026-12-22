<?php
declare(strict_types=1);

/**
 * Collabs: the planning record for working with other streamers.
 *
 * A collab exists before any stream does — an idea, then a proposal, then
 * an agreement. Once it is settled it produces a planned stream carrying
 * the same cast, which is what plan() does. The stream keeps collab_id so
 * the two stay linked.
 */
final class CollabController
{
    private const STATUSES = ['idea', 'proposed', 'agreed', 'scheduled', 'done', 'cancelled'];
    public const ROLES     = ['host', 'co_host', 'guest', 'raid'];

    public static function index(): void
    {
        Auth::requireLogin();

        $pdo    = Database::connection();
        $userId = Auth::id();

        $filters = ['status' => (string) ($_GET['status'] ?? '')];

        $sql = "SELECT c.*, sp.code AS platform_code,
                       count(cs.streamer_id)                       AS streamer_count,
                       string_agg(st.name, ', ' ORDER BY st.name)  AS streamers,
                       (SELECT count(*) FROM streams s WHERE s.collab_id = c.id) AS stream_count
                  FROM collabs c
             LEFT JOIN streaming_platforms sp ON sp.id = c.streaming_platform_id
             LEFT JOIN collab_streamers cs    ON cs.collab_id = c.id
             LEFT JOIN streamers st           ON st.id = cs.streamer_id
                 WHERE c.user_id = :user";

        $params = ['user' => $userId];

        if (in_array($filters['status'], self::STATUSES, true)) {
            $sql .= ' AND c.status = :status';
            $params['status'] = $filters['status'];
        }

        $sql .= ' GROUP BY c.id, sp.code ORDER BY c.proposed_at NULLS LAST, c.proposed_for NULLS LAST, c.id DESC';

        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        $collabs = $stmt->fetchAll();

        $stmt = $pdo->prepare('SELECT status, count(*) AS total FROM collabs WHERE user_id = ? GROUP BY status');
        $stmt->execute([$userId]);
        $counts = array_column($stmt->fetchAll(), 'total', 'status');

        $stmt = $pdo->prepare(
            'SELECT cs.collab_id, cs.streamer_id, cs.role FROM collab_streamers cs
               JOIN collabs c ON c.id = cs.collab_id WHERE c.user_id = ?'
        );
        $stmt->execute([$userId]);

        $cast      = [];
        $castRoles = [];

        foreach ($stmt->fetchAll() as $row) {
            $cast[(int) $row['collab_id']][] = (int) $row['streamer_id'];
            $castRoles[(int) $row['collab_id']][(int) $row['streamer_id']] = (string) $row['role'];
        }

        $linked = CollabSessions::linkedUsers((int) $userId, array_merge([], ...array_values($cast)));
        $onStreamOrg = [];

        foreach ($cast as $collabId => $ids) {
            $onStreamOrg[$collabId] = count(array_intersect_key($linked, array_flip($ids)));
        }

        $active = $pdo->prepare("SELECT collab_id, id FROM collab_sessions WHERE host_user_id = ? AND status IN ('draft', 'active') AND collab_id IS NOT NULL");
        $active->execute([$userId]);

        $stmt = $pdo->prepare('SELECT id, name, avatar_url FROM streamers WHERE user_id = ? ORDER BY is_favorite DESC, name');
        $stmt->execute([$userId]);
        $streamers = $stmt->fetchAll();

        View::render('collabs/index', [
            'linked'      => CollabSessions::linkedUsers((int) $userId, array_column($streamers, 'id')),
            'twitchReady' => Twitch::isConfigured(),
            'together'    => CollabSessions::forUser((int) $userId),
            'onStreamOrg' => $onStreamOrg,
            'sessions'    => array_column($active->fetchAll(), 'id', 'collab_id'),
            'collabs'   => $collabs,
            'counts'    => $counts,
            'cast'      => $cast,
            'castRoles' => $castRoles,
            'filters'   => $filters,
            'statuses'  => self::STATUSES,
            'roles'     => self::ROLES,
            'streamers' => $streamers,
            'platforms' => $pdo->query('SELECT code FROM streaming_platforms WHERE is_enabled ORDER BY sort_order')->fetchAll(PDO::FETCH_COLUMN),
        ], __('ui.nav.collabs'));
    }

    public static function store(): void
    {
        Auth::requireLogin();
        Csrf::verify();

        $title = trim((string) ($_POST['title'] ?? ''));

        if ($title === '') {
            flash('error', __('ui.message.invalid_input'));
            redirect('/collabs');
        }

        $pdo = Database::connection();
        $pdo->beginTransaction();

        try {
            $stmt = $pdo->prepare(
                'INSERT INTO collabs (user_id, title, status, streaming_platform_id,
                                      proposed_at, proposed_for, notes)
                 VALUES (?, ?, ?, ?, ?, ?, ?) RETURNING id'
            );
            $stmt->execute([
                Auth::id(),
                $title,
                in_array($_POST['status'] ?? '', self::STATUSES, true) ? $_POST['status'] : 'idea',
                self::platformId($pdo, (string) ($_POST['platform'] ?? '')),
                trim((string) ($_POST['proposed_at'] ?? '')) ?: null,
                trim((string) ($_POST['proposed_at'] ?? '')) ? substr((string) $_POST['proposed_at'], 0, 10) : null,
                trim((string) ($_POST['notes'] ?? '')) ?: null,
            ]);

            CollabCast::save($pdo, (int) $stmt->fetchColumn(), (int) Auth::id(), (array) ($_POST['streamers'] ?? []), (array) ($_POST['roles'] ?? []));
            $pdo->commit();
        } catch (Throwable $e) {
            $pdo->rollBack();
            ErrorLog::note('collab: ' . $e->getMessage());
            flash('error', __('ui.message.server_error'));
            redirect('/collabs');
        }

        flash('success', __('ui.message.saved'));
        redirect('/collabs');
    }

    /**
     * AJAX: inline edit, cast included (no streamer ticked empties it); the
     * lives still planned from the collab follow its cast and credit.
     */
    public static function update(): void
    {
        Auth::requireLogin();
        Csrf::verify(json: true);

        $id    = filter_input(INPUT_POST, 'id', FILTER_VALIDATE_INT);
        $title = trim((string) ($_POST['title'] ?? ''));

        if ($id === false || $id === null || $title === '') {
            json_response(['ok' => false, 'error' => __('ui.message.invalid_input')], 400);
        }

        $pdo = Database::connection();

        $stmt = $pdo->prepare(
            'UPDATE collabs
                SET title = :title, status = :status, streaming_platform_id = :platform,
                    proposed_at = :at, proposed_for = :for, notes = :notes
              WHERE id = :id AND user_id = :user'
        );

        $at = trim((string) ($_POST['proposed_at'] ?? '')) ?: null;

        $stmt->execute([
            'title'    => $title,
            'status'   => in_array($_POST['status'] ?? '', self::STATUSES, true) ? $_POST['status'] : 'idea',
            'platform' => self::platformId($pdo, (string) ($_POST['platform'] ?? '')),
            'at'       => $at,
            'for'      => $at !== null ? substr($at, 0, 10) : null,
            'notes'    => trim((string) ($_POST['notes'] ?? '')) ?: null,
            'id'       => $id,
            'user'     => Auth::id(),
        ]);

        if ($stmt->rowCount() === 0) {
            json_response(['ok' => false, 'error' => __('ui.message.not_found')], 404);
        }

        $followed = 0;

        if (array_key_exists('streamers', $_POST)) {
            $before = CollabCast::names($pdo, $id);
            CollabCast::save($pdo, $id, (int) Auth::id(), (array) $_POST['streamers'], (array) ($_POST['roles'] ?? []));
            $followed = CollabCast::followPlanned($pdo, $id, (int) Auth::id(), $before);
        }

        json_response(['ok' => true, 'message' => $followed > 0 ? sprintf(__('ui.message.collab_saved_lives'), $followed) : __('ui.message.saved')]);
    }

    public static function delete(): void
    {
        Auth::requireLogin();
        Csrf::verify(json: true);

        $id = filter_input(INPUT_POST, 'id', FILTER_VALIDATE_INT);

        if ($id === false || $id === null) {
            json_response(['ok' => false, 'error' => __('ui.message.not_found')], 400);
        }

        $stmt = Database::connection()->prepare('DELETE FROM collabs WHERE id = ? AND user_id = ?');
        $stmt->execute([$id, Auth::id()]);

        if ($stmt->rowCount() === 0) {
            json_response(['ok' => false, 'error' => __('ui.message.not_found')], 404);
        }

        json_response(['ok' => true, 'message' => __('ui.message.deleted')]);
    }

    /**
     * AJAX: turn a collab into a planned stream.
     *
     * The cast is copied into stream_collaborators, which is what makes the
     * stream count as a collab everywhere else in the app. A collab with
     * nobody on it is refused — that is just a stream.
     */
    public static function plan(): void
    {
        Auth::requireLogin();
        Csrf::verify(json: true);

        $id = filter_input(INPUT_POST, 'id', FILTER_VALIDATE_INT);

        if ($id === false || $id === null) {
            json_response(['ok' => false, 'error' => __('ui.message.not_found')], 400);
        }

        $pdo = Database::connection();

        $stmt = $pdo->prepare(
            'SELECT c.*, sp.code AS platform_code,
                    (SELECT count(*) FROM collab_streamers cs WHERE cs.collab_id = c.id) AS cast_size
               FROM collabs c
          LEFT JOIN streaming_platforms sp ON sp.id = c.streaming_platform_id
              WHERE c.id = ? AND c.user_id = ?'
        );
        $stmt->execute([$id, Auth::id()]);
        $collab = $stmt->fetch();

        if ($collab === false) {
            json_response(['ok' => false, 'error' => __('ui.message.not_found')], 404);
        }

        if ((int) $collab['cast_size'] === 0) {
            json_response(['ok' => false, 'error' => __('ui.message.collab_needs_streamers')], 400);
        }

        $platformId = $collab['streaming_platform_id']
            ?? self::platformId($pdo, (string) ($_POST['platform'] ?? ''))
            ?? Auth::user()['channel_platform_id']
            ?? $pdo->query("SELECT id FROM streaming_platforms WHERE code = 'twitch'")->fetchColumn();

        if (!$platformId) {
            json_response(['ok' => false, 'error' => __('ui.message.invalid_input')], 400);
        }

        $scheduled = trim((string) ($_POST['scheduled_start'] ?? '')) ?: $collab['proposed_at'];

        $pdo->beginTransaction();

        try {
            $stmt = $pdo->prepare(
                "INSERT INTO streams (user_id, streaming_platform_id, collab_id, title,
                                      status, scheduled_start, deadline)
                 VALUES (?, ?, ?, ?, 'planned', ?, ?) RETURNING id"
            );
            $stmt->execute([
                Auth::id(),
                $platformId,
                $id,
                CollabCast::retitle((string) $collab['title'], '', CollabCast::credit(ContentDefaults::collabPrefix((int) Auth::id()), CollabCast::names($pdo, $id))),
                $scheduled,
                (new DateTimeImmutable('+30 days'))->format('Y-m-d H:i:sP'),
            ]);

            $streamId = (int) $stmt->fetchColumn();

            $pdo->prepare(
                'INSERT INTO stream_collaborators (stream_id, streamer_id, role, confirmation, note)
                 SELECT ?, cs.streamer_id, cs.role, cs.confirmation, cs.note
                   FROM collab_streamers cs WHERE cs.collab_id = ?
                 ON CONFLICT DO NOTHING'
            )->execute([$streamId, $id]);

            $pdo->prepare("UPDATE collabs SET status = 'scheduled' WHERE id = ? AND status <> 'done'")
                ->execute([$id]);

            $pdo->commit();
        } catch (Throwable $e) {
            $pdo->rollBack();
            ErrorLog::note('collab plan: ' . $e->getMessage());
            json_response(['ok' => false, 'error' => __('ui.message.server_error')], 500);
        }

        json_response([
            'ok'        => true,
            'stream_id' => $streamId,
            'message'   => __('ui.message.collab_planned'),
        ]);
    }

    /** POST /collabs/together — starts planning a collab with the StreamOrg users in its cast. */
    public static function together(): void
    {
        Auth::requireLogin();
        Csrf::verify();

        try {
            $sessionId = CollabSessions::invite((int) Auth::id(), filter_input(INPUT_POST, 'id', FILTER_VALIDATE_INT) ?: 0);
        } catch (UserError $e) {
            flash('error', $e->getMessage());
            redirect('/collabs');
        }

        redirect(CollabSessions::LINK . $sessionId);
    }

    /** POST /collabs/session/send — the host sends a draft plan's invitations, with its time and a first message. */
    public static function sendInvites(): void
    {
        Auth::requireLogin();
        Csrf::verify();

        $id    = filter_input(INPUT_POST, 'id', FILTER_VALIDATE_INT) ?: 0;
        $raw   = trim((string) ($_POST['start'] ?? ''));
        $start = $raw === '' ? null : (DateTimeImmutable::createFromFormat('Y-m-d\TH:i', $raw, new DateTimeZone(date_default_timezone_get())) ?: null);

        try {
            CollabSessions::sendInvites((int) Auth::id(), $id, $start, (int) ($_POST['minutes'] ?? 0), (string) ($_POST['message'] ?? ''));
        } catch (UserError $e) {
            flash('error', $e->getMessage());
            redirect(CollabSessions::LINK . $id);
        }

        flash('success', __('ui.message.together_invites_sent'));
        redirect(CollabSessions::LINK . $id);
    }

    /** GET /collabs/session?id= — a joint plan, as one of its participants sees it. */
    public static function session(): void
    {
        Auth::requireLogin();

        try {
            $session = CollabSessions::show((int) Auth::id(), filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT) ?: 0);
        } catch (UserError $e) {
            flash('error', $e->getMessage());
            redirect('/collabs');
        }

        Notifications::markReadFor((int) Auth::id(), CollabSessions::LINK . (int) $session['id']);
        View::render('collabs/session', ['session' => $session, 'userId' => (int) Auth::id()], $session['title']);
    }

    /** GET /collabs/session/messages?id=…&after=… — the plan's chat, newer than a message. */
    public static function messages(): void
    {
        Auth::requireLogin();

        try {
            $rows = CollabSessions::messages(
                (int) Auth::id(),
                filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT) ?: 0,
                filter_input(INPUT_GET, 'after', FILTER_VALIDATE_INT) ?: 0
            );
        } catch (UserError $e) {
            json_response(['ok' => false, 'error' => $e->getMessage()], 403);
        }

        json_response(['ok' => true, 'items' => array_map([self::class, 'chatItem'], $rows)]);
    }

    /** POST /collabs/session/message — write in the plan's chat. */
    public static function message(): void
    {
        Auth::requireLogin();
        Csrf::verify(json: true);

        try {
            CollabSessions::postMessage((int) Auth::id(), filter_input(INPUT_POST, 'id', FILTER_VALIDATE_INT) ?: 0, (string) ($_POST['body'] ?? ''));
        } catch (UserError $e) {
            json_response(['ok' => false, 'error' => $e->getMessage()], 400);
        }

        json_response(['ok' => true]);
    }

    /**
     * One chat message for the page: who wrote it (with their picture or
     * initials), when, and the text.
     *
     * @return array<string, mixed>
     */
    public static function chatItem(array $row): array
    {
        $user = ['id' => $row['uid'], 'username' => $row['username'], 'display_name' => $row['display_name'],
                 'avatar_path' => $row['avatar_path'], 'avatar_updated_at' => $row['avatar_updated_at']];
        $at   = (new DateTimeImmutable((string) $row['created_at']))->setTimezone(new DateTimeZone(date_default_timezone_get()));

        return [
            'id'     => (int) $row['id'],
            'mine'   => (int) $row['user_id'] === (int) Auth::id(),
            'name'   => $row['name'],
            'avatar' => View::partial('partials/avatar', ['avatarUser' => $user, 'avatarSize' => 'sm']),
            'at'     => $at->format($at->format('Y-m-d') === (new DateTimeImmutable('today'))->format('Y-m-d') ? 'H:i' : local_date_format('d/m H:i')),
            'body'   => $row['body'],
        ];
    }

    /** POST /collabs/session/respond — accept or decline an invitation. */
    public static function respond(): void
    {
        self::sessionAction(static fn (int $user, int $id) => CollabSessions::respond($user, $id, ($_POST['accept'] ?? '') === '1'),
            ($_POST['accept'] ?? '') === '1' ? 'ui.message.together_joined' : 'ui.message.together_declined_done');
    }

    /** POST /collabs/session/propose — put another time on the table. */
    public static function propose(): void
    {
        $raw     = trim((string) ($_POST['start'] ?? ''));
        $start   = $raw === '' ? null : (DateTimeImmutable::createFromFormat('Y-m-d\TH:i', $raw, new DateTimeZone(date_default_timezone_get())) ?: null);
        $minutes = ContentDefaults::minutesFromInput((string) ($_POST['minutes'] ?? '')) ?? 0;

        self::sessionAction(static function (int $user, int $id) use ($start, $minutes, $raw): string {
            if ($raw !== '' && $start === null) {
                throw new UserError(__('ui.message.invalid_input'));
            }

            return CollabSessions::propose($user, $id, $start, $minutes) ? 'ui.message.together_time_set' : 'ui.message.together_time_proposed';
        });
    }

    /**
     * GET /collabs/session/busy?id=…&start=…&minutes=… — who in the plan
     * has other content at that time (only that they are busy), as the
     * line the time forms show (JSON).
     */
    public static function busy(): void
    {
        Auth::requireLogin();

        $raw     = trim((string) ($_GET['start'] ?? ''));
        $start   = $raw === '' ? null : (DateTimeImmutable::createFromFormat('Y-m-d\TH:i', $raw, new DateTimeZone(date_default_timezone_get())) ?: null);
        $minutes = ContentDefaults::minutesFromInput((string) ($_GET['minutes'] ?? '')) ?? ContentDefaults::minutes((int) Auth::id());

        try {
            $names = CollabSessions::busy((int) Auth::id(), filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT) ?: 0, $start, $minutes);
        } catch (UserError $e) {
            json_response(['ok' => false, 'error' => $e->getMessage()], 404);
        }

        json_response([
            'ok'   => true,
            'busy' => $names !== [],
            'text' => $start === null ? '' : ($names !== [] ? sprintf(__('ui.message.together_busy'), implode(', ', $names)) : __('ui.label.together_busy_none')),
        ]);
    }

    /** POST /collabs/session/answer — agree to, or turn down, the proposed time. */
    public static function answer(): void
    {
        self::sessionAction(static fn (int $user, int $id) => CollabSessions::answerProposal($user, $id, ($_POST['agree'] ?? '') === '1'),
            ($_POST['agree'] ?? '') === '1' ? 'ui.message.together_agreed_done' : 'ui.message.together_rejected_done');
    }

    /** POST /collabs/session/leave — leave the plan (the host cancels it). */
    public static function leave(): void
    {
        self::sessionAction(static fn (int $user, int $id) => CollabSessions::leave($user, $id), 'ui.message.together_left_done', '/collabs');
    }

    /** Runs one step on a joint plan and goes back to it with what happened. */
    private static function sessionAction(callable $step, ?string $message = null, ?string $back = null): void
    {
        Auth::requireLogin();
        Csrf::verify();

        $id = filter_input(INPUT_POST, 'id', FILTER_VALIDATE_INT) ?: 0;

        try {
            $result = $step((int) Auth::id(), $id);
            flash('success', __(is_string($result) ? $result : (string) $message));
        } catch (UserError $e) {
            flash('error', $e->getMessage());
        }

        redirect($back ?? CollabSessions::LINK . $id);
    }

    private static function platformId(PDO $pdo, string $code): ?int
    {
        $code = trim($code);

        if ($code === '') {
            return null;
        }

        $stmt = $pdo->prepare('SELECT id FROM streaming_platforms WHERE code = ? AND is_enabled');
        $stmt->execute([$code]);
        $id = $stmt->fetchColumn();

        return $id === false ? null : (int) $id;
    }
}
