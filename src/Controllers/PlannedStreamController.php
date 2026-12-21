<?php
declare(strict_types=1);

/**
 * Planned streams on the content calendar (see PlannedStreams): the
 * streams of the calendar's span as FullCalendar events, the form to add
 * or change one (in a modal), and saving, moving and deleting.
 *
 * Times go both ways as wall clock in the user's time zone, as the
 * content calendar's (ContentController::toWall). A day's automatic
 * stream ("d" + its date) is made a planned one when it is saved or
 * moved.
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
     * GET /content/stream/form — the form of a planned stream (?id=), a
     * day's automatic one (?key=d2030-01-05) or a new one (?start=&end=,
     * else the weekly schedule's span on ?day=).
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

            if (preg_match('/^d(\d{4}-\d{2}-\d{2})$/', $key, $m)) {
                $day  = new DateTimeImmutable($m[1] . ' 00:00');
                $auto = array_values(array_filter(
                    PlannedStreams::between($userId, $day, $day->modify('+1 day')),
                    static fn (array $s): bool => $s['key'] === $key
                ));
                [$start, $end] = $auto !== [] ? [new DateTimeImmutable($auto[0]['start']), new DateTimeImmutable($auto[0]['end'])] : [$start, $end];
            }

            if ($start === null || $end === null) {
                $day = ContentController::fromWall((string) ($_GET['day'] ?? '') . 'T00:00:00') ?? new DateTimeImmutable('today');
                [$start, $end] = PlannedStreams::suggestedSpan($userId, $day);
            }

            $stream = [
                'key' => $key !== '' ? $key : null, 'id' => null, 'auto' => $key !== '', 'start' => $start->format(DATE_ATOM), 'end' => $end->format(DATE_ATOM),
                'title' => null, 'title_template' => null, 'category_id' => null, 'category_name' => null, 'tags' => [], 'pin_message' => null,
            ];
        }

        header('Content-Type: text/html; charset=utf-8');
        echo View::partial('content/stream_form', [
            'stream'   => $stream,
            'prefixes' => ContentDefaults::prefixes($userId),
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
            $stream = PlannedStreams::fromInput($_POST, self::posted('starts_at'), self::posted('ends_at'), $category);
            $id = PlannedStreams::save($userId, $id, $stream);
        } catch (UserError $e) {
            json_response(['ok' => false, 'error' => $e->getMessage()], 409);
        }

        json_response(['ok' => true, 'id' => $id]);
    }

    /** POST /content/stream/move — moves a stream and its contents to start at another time (JSON). */
    public static function move(): void
    {
        Auth::requireLogin();
        Csrf::verify(json: true);

        $userId = (int) Auth::id();
        $key    = (string) ($_POST['key'] ?? '');
        $start  = ContentController::fromWall((string) ($_POST['start'] ?? ''));

        if ($start === null || !preg_match('/^(p(\d+)|d(\d{4}-\d{2}-\d{2}))$/', $key, $m)) {
            json_response(['ok' => false, 'error' => __('ui.message.invalid_input')], 400);
        }

        try {
            $id = ($m[2] ?? '') !== '' ? (int) $m[2] : PlannedStreams::materialize($userId, $m[3]);
            PlannedStreams::move($userId, $id, $start);
        } catch (UserError $e) {
            json_response(['ok' => false, 'error' => $e->getMessage()], 409);
        }

        json_response(['ok' => true, 'id' => $id]);
    }

    /** POST /content/stream/delete — deletes a stream; its contents stay (JSON). */
    public static function delete(): void
    {
        Auth::requireLogin();
        Csrf::verify(json: true);

        $id = filter_input(INPUT_POST, 'id', FILTER_VALIDATE_INT);

        if (!$id) {
            json_response(['ok' => false, 'error' => __('ui.message.invalid_input')], 400);
        }

        PlannedStreams::delete((int) Auth::id(), $id);
        json_response(['ok' => true]);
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
     * in the month view. Automatic streams carry no id.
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
            ],
        ];
    }
}
