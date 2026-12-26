<?php
declare(strict_types=1);

/**
 * Planned streams on the content calendar (see PlannedStreams): the
 * streams of the calendar's span as FullCalendar events, the form to add
 * or change one (in a modal), and saving, moving and deleting.
 *
 * Times go both ways as wall clock in the user's time zone, as the
 * content calendar's (ContentController::toWall). Streams are keyed
 * "p" + id; an automatic one becomes the creator's own when its form is
 * saved. A change that would make two streams overlap answers with the
 * conflict to choose from (see LivePlanner) until the request comes back
 * with resolve[].
 */
final class PlannedStreamController
{
    /** GET /content/streams — the streams between FullCalendar's start and end. */
    public static function events(): void
    {
        Auth::requireLogin();

        $from = ContentController::fromWall((string) ($_GET['start'] ?? ''));
        $to   = ContentController::fromWall((string) ($_GET['end'] ?? ''));

        if ($from === null || $to === null || $to <= $from || $from->diff($to)->days > 62) {
            json_response(['ok' => false, 'error' => __('ui.message.invalid_input')], 400);
        }

        json_response(array_map([self::class, 'event'], PlannedStreams::between((int) Auth::id(), $from, $to)));
    }

    /**
     * GET /content/stream/form — the form of a stream (?id= or ?key=p…) or
     * of a new one (?start=&end=, else the weekly schedule's span on ?day=
     * when no stream takes it yet, else no times). A new or automatic
     * stream comes in with the creator's default category and tags (see
     * LiveDefaults). Their default title (else the latest stream's, else
     * the channel's) and fixed message (else the latest stream's or
     * content's) are offered to fill in with a click.
     */
    public static function form(): void
    {
        Auth::requireLogin();

        $userId = (int) Auth::id();
        $key    = (string) ($_GET['key'] ?? '');
        $id     = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT) ?: (preg_match('/^p(\d+)$/', $key, $m) ? (int) $m[1] : null);
        $stream = $id !== null ? PlannedStreams::find($userId, $id) : null;

        if ($id !== null && $stream === null) {
            json_response(['ok' => false, 'error' => __('ui.message.not_found')], 404);
        }

        if ($stream === null) {
            $start = ContentController::fromWall((string) ($_GET['start'] ?? ''));
            $end   = ContentController::fromWall((string) ($_GET['end'] ?? ''));

            if ($start === null || $end === null) {
                $day = ContentController::fromWall((string) ($_GET['day'] ?? '') . 'T00:00:00') ?? new DateTimeImmutable('today');
                [$start, $end] = PlannedStreams::suggestedSpan($userId, $day);

                if (PlannedStreams::taken($userId, $start, $end)) {
                    [$start, $end] = [null, null];
                }
            }

            $stream = [
                'key' => null, 'id' => null, 'auto' => false, 'start' => $start?->format(DATE_ATOM), 'end' => $end?->format(DATE_ATOM),
                'title' => null, 'title_template' => null, 'category_id' => null, 'category_name' => null, 'tags' => [], 'pin_message' => null,
            ];
        }

        $defaults = LiveDefaults::forUser($userId);

        if ($stream['id'] === null || $stream['auto']) {
            if ($stream['category_id'] === null) {
                [$stream['category_id'], $stream['category_name']] = $defaults['category'];
            }

            if ($stream['tags'] === []) {
                $stream['tags'] = LiveDefaults::tags($userId);
            }
        }

        $last = PlannedStreams::lastOwn($userId, $stream['id']);
        $last['title_from'] = 'last';

        if ($defaults['title'] !== null) {
            $last = ['title' => $defaults['title'], 'title_from' => 'default'] + $last;
        } elseif ($last['title'] === null && ($channelTitle = TwitchTags::channelTitle($userId)) !== '') {
            $last = ['title' => $channelTitle, 'title_from' => 'channel'] + $last;
        }

        $last['pin_from'] = $defaults['pin'] !== null ? 'default' : 'last';
        $last['pin'] = $defaults['pin'] ?? $last['pin'];

        header('Content-Type: text/html; charset=utf-8');
        echo View::partial('content/stream_form', [
            'stream'   => $stream,
            'prefixes' => ContentDefaults::prefixes($userId),
            'last'     => $last,
        ]);
    }

    /** POST /content/stream — adds a stream or changes one (JSON). */
    public static function save(): void
    {
        Auth::requireLogin();
        Csrf::verify(json: true);

        $userId   = (int) Auth::id();
        $id       = filter_input(INPUT_POST, 'id', FILTER_VALIDATE_INT) ?: null;
        $category = ContentController::postedCategory();

        if ($category === false) {
            json_response(['ok' => false, 'error' => __('ui.message.invalid_input')], 400);
        }

        try {
            $stream = PlannedStreams::fromInput($_POST, self::posted('starts_at'), self::posted('ends_at'), $category, TitleCounters::names((int) Auth::id()));
            $id = PlannedStreams::save($userId, $id, $stream, LivePlanner::posted());
        } catch (LiveConflict $c) {
            LivePlanner::answer($c);
        } catch (UserError $e) {
            json_response(['ok' => false, 'error' => $e->getMessage()], 409);
        }

        json_response(['ok' => true, 'id' => $id, 'notice' => PlannedStreams::roundedNotice()]);
    }

    /** POST /content/stream/move — moves a stream and its contents to start at another time (JSON). */
    public static function move(): void
    {
        Auth::requireLogin();
        Csrf::verify(json: true);

        $userId = (int) Auth::id();
        $key    = (string) ($_POST['key'] ?? '');
        $start  = ContentController::fromWall((string) ($_POST['start'] ?? ''));

        if ($start === null || !preg_match('/^p(\d+)$/', $key, $m)) {
            json_response(['ok' => false, 'error' => __('ui.message.invalid_input')], 400);
        }

        try {
            $id = PlannedStreams::move($userId, (int) $m[1], $start, LivePlanner::posted());
        } catch (LiveConflict $c) {
            LivePlanner::answer($c);
        } catch (UserError $e) {
            json_response(['ok' => false, 'error' => $e->getMessage()], 409);
        }

        json_response(['ok' => true, 'id' => $id]);
    }

    /** POST /content/stream/resize — a planned stream's new start and end, from dragging its edges on the calendar (JSON). */
    public static function resize(): void
    {
        Auth::requireLogin();
        Csrf::verify(json: true);

        $id    = filter_input(INPUT_POST, 'id', FILTER_VALIDATE_INT);
        $start = self::posted('start');
        $end   = self::posted('end');

        if (!$id || $start === null || $end === null) {
            json_response(['ok' => false, 'error' => __('ui.message.invalid_input')], 400);
        }

        try {
            PlannedStreams::resize((int) Auth::id(), $id, $start, $end, LivePlanner::posted());
        } catch (LiveConflict $c) {
            LivePlanner::answer($c);
        } catch (UserError $e) {
            json_response(['ok' => false, 'error' => $e->getMessage()], 409);
        }

        json_response(['ok' => true, 'notice' => PlannedStreams::roundedNotice()]);
    }

    /**
     * POST /content/stream/order — a stream's contents in a new order
     * (ids[]), keeping their places (see PlannedStreams::reorder) (JSON).
     */
    public static function order(): void
    {
        Auth::requireLogin();
        Csrf::verify(json: true);

        $id  = filter_input(INPUT_POST, 'id', FILTER_VALIDATE_INT);
        $ids = array_map('intval', (array) ($_POST['ids'] ?? []));

        if (!$id || $ids === []) {
            json_response(['ok' => false, 'error' => __('ui.message.invalid_input')], 400);
        }

        try {
            PlannedStreams::reorder((int) Auth::id(), $id, $ids, LivePlanner::posted());
        } catch (LiveConflict $c) {
            LivePlanner::answer($c);
        } catch (UserError $e) {
            json_response(['ok' => false, 'error' => $e->getMessage()], 409);
        }

        json_response(['ok' => true]);
    }

    /**
     * POST /content/stream/place — puts a content (content) into a stream
     * (id) before its content at a place (index; the end when past the
     * last), see PlannedStreams::place (JSON).
     */
    public static function place(): void
    {
        Auth::requireLogin();
        Csrf::verify(json: true);

        $id      = filter_input(INPUT_POST, 'id', FILTER_VALIDATE_INT);
        $content = filter_input(INPUT_POST, 'content', FILTER_VALIDATE_INT);
        $index   = filter_input(INPUT_POST, 'index', FILTER_VALIDATE_INT);

        if (!$id || !$content || $index === false || $index === null) {
            json_response(['ok' => false, 'error' => __('ui.message.invalid_input')], 400);
        }

        try {
            PlannedStreams::place((int) Auth::id(), $content, $id, $index, LivePlanner::posted());
        } catch (LiveConflict $c) {
            LivePlanner::answer($c);
        } catch (UserError $e) {
            json_response(['ok' => false, 'error' => $e->getMessage()], 409);
        }

        json_response(['ok' => true]);
    }

    /** POST /content/stream/delete — deletes a stream; its contents stay, in an untitled stream (JSON). */
    public static function delete(): void
    {
        Auth::requireLogin();
        Csrf::verify(json: true);

        $id = filter_input(INPUT_POST, 'id', FILTER_VALIDATE_INT);

        if (!$id) {
            json_response(['ok' => false, 'error' => __('ui.message.invalid_input')], 400);
        }

        try {
            PlannedStreams::delete((int) Auth::id(), $id);
        } catch (UserError $e) {
            json_response(['ok' => false, 'error' => $e->getMessage()], 409);
        }

        json_response(['ok' => true]);
    }

    /** POST /content/stream/twitch — sends a planned stream's own title, category and tags to the channel. */
    public static function twitch(): void
    {
        Auth::requireLogin();
        Csrf::verify(json: true);

        $id = filter_input(INPUT_POST, 'id', FILTER_VALIDATE_INT);
        $planned = $id ? PlannedStreams::find((int) Auth::id(), $id) : null;

        if ($planned === null) {
            json_response(['ok' => false, 'error' => __('ui.message.not_found')], 404);
        }

        try {
            $sent = TwitchPush::pushStream((int) Auth::id(), $planned);
        } catch (UserError $e) {
            json_response(['ok' => false, 'error' => $e->getMessage()], 400);
        }

        if ($sent === null) {
            json_response(['ok' => false, 'error' => __('ui.planned_stream.nothing_to_send')], 400);
        }

        json_response(['ok' => true, 'message' => sprintf(__('ui.message.twitch_sent'), $sent['login'])]);
    }

    /**
     * POST /content/finish — "Finish content": the live content ends now
     * and the channel goes back to its stream's title, category and tags.
     * Answers with the next content of the stream, for "Next".
     */
    public static function finish(): void
    {
        Auth::requireLogin();
        Csrf::verify(json: true);

        $userId = (int) Auth::id();
        $id = filter_input(INPUT_POST, 'id', FILTER_VALIDATE_INT);

        if (!$id) {
            json_response(['ok' => false, 'error' => __('ui.message.invalid_input')], 400);
        }

        try {
            $done = TwitchPush::finish($userId, $id);
            ChatBot::wakePins($userId);
        } catch (UserError $e) {
            json_response(['ok' => false, 'error' => $e->getMessage()], 400);
        }

        json_response([
            'ok'      => true,
            'next'    => $done['next'],
            'message' => $done['error'] !== null
                ? sprintf(__('ui.planned_stream.finished_twitch_failed'), $done['error'])
                : ($done['stream'] !== null ? sprintf(__('ui.planned_stream.finished_sent'), $done['stream']['login']) : __('ui.planned_stream.finished')),
            'warning' => $done['error'] !== null,
        ]);
    }

    /** A posted date and time ("2030-01-05T20:00", seconds optional) in the user's zone. */
    private static function posted(string $name): ?DateTimeImmutable
    {
        $wall = trim((string) ($_POST[$name] ?? ''));

        return ContentController::fromWall(strlen($wall) === 16 ? $wall . ':00' : $wall);
    }

    /**
     * A stream as a FullCalendar event: a background band in the week and
     * day views (the page draws its header and makes it draggable), a bar
     * in the month view. Automatic ones (made by the app, untouched) are
     * drawn dashed.
     *
     * @return array<string,mixed>
     */
    public static function event(array $stream): array
    {
        return [
            'id'         => 'stream-' . $stream['key'],
            'title'      => $stream['title'] ?? '',
            'start'      => ContentController::toWall($stream['start']),
            'end'        => ContentController::toWall($stream['end']),
            'classNames' => ['planned-stream', $stream['auto'] ? 'is-auto' : 'is-planned'],
            'extendedProps' => [
                'kind'     => 'stream',
                'key'      => $stream['key'],
                'auto'     => $stream['auto'],
                'category' => $stream['category_name'],
                'tags'     => $stream['tags'],
                'contents' => $stream['contents'],
                'items'    => array_map(static fn (array $i): array => ['start' => ContentController::toWall($i['start']), 'end' => ContentController::toWall($i['end'])] + $i, $stream['items'] ?? []),
            ],
        ];
    }
}
