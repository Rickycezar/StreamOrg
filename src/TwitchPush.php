<?php
declare(strict_types=1);

/**
 * Turns a planned stream into a channel update for Twitch.
 *
 * Title: the content title as written, whitespace collapsed to one line.
 * Category: the Twitch category of the stream's first game. A game still
 *   on the Just Chatting stand-in is looked up once more, an exact title
 *   match being remembered on the (shared) game; a category the user
 *   picked by hand is remembered for that user only. No game leaves it as
 *   it is.
 * Tags: only sponsor hashtags — a #Tag in the title that names a key site
 *   marked "tag in content titles". The channel's other tags are kept (or,
 *   when the content's planned stream has tags, those are the base); any
 *   earlier sponsor tag is replaced, so sponsors do not pile up over time.
 *
 * plan() only reads; push() applies the same plan. A planned stream goes
 * to Twitch the same way (streamPlan(), pushStream()): its own title,
 * category and tags, the channel's for whatever it leaves out, without
 * any content's sponsor tags. finish() ends a live content and hands the
 * channel back to its stream.
 */
final class TwitchPush
{
    /**
     * @return array<string,mixed> everything the confirmation screen shows
     * @throws UserError with a user-facing message
     */
    public static function plan(int $userId, int $streamId, ?string $pickedCategory = null): array
    {
        $stream = self::stream($userId, $streamId);

        if ($stream['platform_code'] !== 'twitch') {
            throw new UserError(__('ui.message.twitch_not_twitch'));
        }

        $connection = TwitchUser::connection($userId);

        if ($connection === null) {
            throw new UserError(__('ui.message.twitch_not_connected'));
        }

        $channel = TwitchUser::channel($userId);

        if ($channel === null) {
            throw new UserError(self::failure());
        }

        $title = trim((string) preg_replace('/\s+/u', ' ', (string) $stream['title']));

        $category = ['state' => 'keep', 'id' => null, 'name' => $channel['game_name'], 'candidates' => [], 'save' => false];

        if ($stream['stream_category_id'] !== null && $pickedCategory !== 'keep') {
            $category = ['state' => 'set', 'id' => $stream['stream_category_id'], 'name' => $stream['stream_category_name'], 'candidates' => [], 'save' => false];
        } elseif ($stream['game_id'] !== null && $pickedCategory !== 'keep') {
            if ($pickedCategory !== null && $pickedCategory !== '') {
                $picked = TwitchUser::category($userId, $pickedCategory);

                if ($picked === null) {
                    throw new UserError(__('ui.message.invalid_input'));
                }

                $category = ['state' => 'set', 'id' => $picked['id'], 'name' => $picked['name'], 'candidates' => [], 'save' => 'user'];
            } elseif ($stream['user_category_id'] !== null) {
                $category = ['state' => 'set', 'id' => $stream['user_category_id'], 'name' => $stream['user_category_name'], 'candidates' => [], 'save' => false];
            } elseif ($stream['twitch_category_source'] !== TwitchCategories::DEFAULT_SOURCE) {
                $category = ['state' => 'set', 'id' => $stream['twitch_category_id'], 'name' => $stream['twitch_category_name'], 'candidates' => [], 'save' => false];
            } else {
                $found = TwitchUser::findCategory($userId, (string) $stream['game_title']);

                $category = $found['exact'] !== null
                    ? ['state' => 'set', 'id' => $found['exact']['id'], 'name' => $found['exact']['name'], 'candidates' => [], 'save' => 'game']
                    : ['state' => 'set', 'id' => $stream['twitch_category_id'], 'name' => $stream['twitch_category_name'], 'candidates' => [], 'save' => false];
            }
        }

        $sponsorKeys = self::sponsorKeys();
        $sponsorTags = [];

        preg_match_all('/(?<!\S)#([\p{L}\p{N}_]+)/u', $title, $m);

        foreach ($m[1] as $hashtag) {
            if (isset($sponsorKeys[self::normalise($hashtag)])) {
                $tag = mb_substr((string) preg_replace('/[^\p{L}\p{N}]/u', '', $hashtag), 0, TwitchUser::TAG_MAX);

                if ($tag !== '') {
                    $sponsorTags[mb_strtolower($tag)] = $tag;
                }
            }
        }

        $kept = [];
        $planned = $stream['scheduled_start'] !== null ? PlannedStreams::holding($userId, (string) $stream['scheduled_start']) : null;
        $base = $planned !== null && $planned['tags'] !== [] ? $planned['tags'] : $channel['tags'];

        foreach ($base as $tag) {
            if (!isset($sponsorKeys[self::normalise($tag)]) && !isset($sponsorTags[mb_strtolower($tag)])) {
                $kept[] = $tag;
            }
        }

        $result  = array_slice(array_merge(array_values($sponsorTags), $kept), 0, TwitchUser::TAGS_MAX);
        $lowered = static fn (array $tags): array => array_map('mb_strtolower', $tags);

        return [
            'stream_id'     => $streamId,
            'game_id'       => $stream['game_id'] === null ? null : (int) $stream['game_id'],
            'game_title'    => $stream['game_title'],
            'login'         => $connection['twitch_login'],
            'title'         => $title,
            'title_length'  => mb_strlen($title),
            'title_max'     => TwitchUser::TITLE_MAX,
            'too_long'      => mb_strlen($title) > TwitchUser::TITLE_MAX,
            'current_title' => $channel['title'],
            'current_category' => $channel['game_name'],
            'category'      => $category,
            'tags'          => [
                'current' => $channel['tags'],
                'result'  => $result,
                'added'   => array_values(array_filter($result, static fn ($t) => !in_array(mb_strtolower($t), $lowered($channel['tags']), true))),
                'removed' => array_values(array_filter($channel['tags'], static fn ($t) => !in_array(mb_strtolower($t), $lowered($result), true))),
            ],
        ];
    }

    /**
     * Applies the plan to the channel. Planned content becomes live, with
     * its actual start set to now unless it already had one: sending the
     * title is what a streamer does as they go on air.
     *
     * @throws UserError with a user-facing message
     */
    public static function push(int $userId, int $streamId, ?string $pickedCategory): array
    {
        $plan = self::plan($userId, $streamId, $pickedCategory);

        if ($plan['too_long']) {
            throw new UserError(sprintf(__('ui.message.twitch_title_too_long'), $plan['title_length'], $plan['title_max']));
        }

        if ($plan['category']['state'] === 'choose') {
            throw new UserError(__('ui.message.twitch_pick_category'));
        }

        $categoryId = $plan['category']['state'] === 'set' ? (string) $plan['category']['id'] : null;
        $tags       = $plan['tags']['result'] === $plan['tags']['current'] ? null : $plan['tags']['result'];

        if (!TwitchUser::updateChannel($userId, $plan['title'], $categoryId, $tags)) {
            throw new UserError(self::failure());
        }

        $pdo = Database::connection();

        if ($plan['category']['save'] === 'game' && $plan['game_id'] !== null) {
            TwitchCategories::store($pdo, $plan['game_id'], ['id' => $plan['category']['id'], 'name' => $plan['category']['name']], 'twitch');
        } elseif ($plan['category']['save'] === 'user' && $plan['game_id'] !== null) {
            $pdo->prepare(
                'INSERT INTO user_twitch_categories (user_id, game_id, category_id, category_name)
                 VALUES (?, ?, ?, ?)
                 ON CONFLICT (user_id, game_id) DO UPDATE
                    SET category_id = EXCLUDED.category_id, category_name = EXCLUDED.category_name, updated_at = now()'
            )->execute([$userId, $plan['game_id'], $plan['category']['id'], $plan['category']['name']]);
        }

        $stmt = $pdo->prepare(
            "UPDATE streams
                SET twitch_pushed_at = now(),
                    actual_start = CASE WHEN status = 'planned' THEN coalesce(actual_start, now()) ELSE actual_start END,
                    status = CASE WHEN status = 'planned' THEN 'live' ELSE status END
              WHERE id = ? AND user_id = ?
          RETURNING status"
        );
        $stmt->execute([$streamId, $userId]);

        return $plan + ['status' => (string) $stmt->fetchColumn()];
    }

    /**
     * What sending a planned stream to Twitch would change: its title
     * (rendered), category and tags, each kept as the channel has it when
     * the stream leaves it out; the channel's sponsor tags are dropped
     * either way, since they belong to the content that was on stage.
     * Null when the stream has nothing of its own to send.
     *
     * @return ?array{login:string, title:string, category_id:?string, category_name:?string, tags:list<string>, current_title:?string, current_category:?string}
     * @throws UserError with a user-facing message
     */
    public static function streamPlan(int $userId, array $planned): ?array
    {
        if ($planned['title'] === null && $planned['category_id'] === null && $planned['tags'] === []) {
            return null;
        }

        $connection = TwitchUser::connection($userId);

        if ($connection === null) {
            throw new UserError(__('ui.message.twitch_not_connected'));
        }

        $channel = TwitchUser::channel($userId);

        if ($channel === null) {
            throw new UserError(self::failure());
        }

        $sponsorKeys = self::sponsorKeys();
        $tags = $planned['tags'] !== []
            ? $planned['tags']
            : array_values(array_filter($channel['tags'], static fn (string $tag): bool => !isset($sponsorKeys[self::normalise($tag)])));

        return [
            'login'            => (string) $connection['twitch_login'],
            'title'            => trim((string) preg_replace('/\s+/u', ' ', (string) ($planned['title'] ?? $channel['title']))),
            'category_id'      => $planned['category_id'],
            'category_name'    => $planned['category_name'] ?? $channel['game_name'],
            'tags'             => array_slice($tags, 0, TwitchUser::TAGS_MAX),
            'current_tags'     => $channel['tags'],
            'current_title'    => $channel['title'],
            'current_category' => $channel['game_name'],
        ];
    }

    /**
     * Sends a planned stream's title, category and tags to the channel.
     *
     * @return ?array the plan sent, or null when the stream has nothing of its own
     * @throws UserError with a user-facing message
     */
    public static function pushStream(int $userId, array $planned): ?array
    {
        $plan = self::streamPlan($userId, $planned);

        if ($plan === null) {
            return null;
        }

        if (mb_strlen($plan['title']) > TwitchUser::TITLE_MAX) {
            throw new UserError(sprintf(__('ui.message.twitch_title_too_long'), mb_strlen($plan['title']), TwitchUser::TITLE_MAX));
        }

        $tags = $plan['tags'] === $plan['current_tags'] ? null : $plan['tags'];

        if (!TwitchUser::updateChannel($userId, $plan['title'], $plan['category_id'], $tags)) {
            throw new UserError(self::failure());
        }

        return $plan;
    }

    /**
     * Gives the channel its planned stream's title and tags back after a
     * content ended because the category changed. The category stays as
     * the streamer just set it, and nothing is sent when the channel no
     * longer shows the content's title: they already wrote another.
     *
     * @return bool whether something was sent
     * @throws UserError with a user-facing message
     */
    public static function handBack(int $userId, array $planned, string $contentTitle): bool
    {
        $planned['category_id'] = null;
        $plan  = self::streamPlan($userId, $planned);
        $plain = static fn (string $title): string => trim((string) preg_replace('/\s+/u', ' ', $title));

        if ($plan === null || $plain((string) $plan['current_title']) !== $plain($contentTitle)) {
            return false;
        }

        return self::pushStream($userId, $planned) !== null;
    }

    /**
     * Ends a live content now ("Finish content") and hands the channel
     * back to the planned stream it is in, when that stream has a title,
     * category or tags of its own. The content stays finished even when
     * Twitch refuses; the error is returned for the page to show.
     *
     * @return array{stream: ?array, error: ?string, next: ?int}
     * @throws UserError when the content is not live
     */
    public static function finish(int $userId, int $streamId): array
    {
        $stmt = Database::connection()->prepare(
            "UPDATE streams SET status = 'done', ended_at = greatest(now(), coalesce(actual_start, now())), updated_at = now()
              WHERE id = ? AND user_id = ? AND status = 'live'
          RETURNING scheduled_start"
        );
        $stmt->execute([$streamId, $userId]);
        $start = $stmt->fetchColumn();

        if ($start === false) {
            throw new UserError(__('ui.planned_stream.error_not_live'));
        }

        LiveTracker::trimOverrun($streamId);

        $planned = $start !== null ? PlannedStreams::holding($userId, (string) $start) : null;
        $sent = null;
        $error = null;

        if ($planned !== null) {
            try {
                $sent = self::pushStream($userId, $planned);
            } catch (UserError $e) {
                $error = $e->getMessage();
            }
        }

        return ['stream' => $sent, 'error' => $error, 'next' => PlannedStreams::nextContent($userId, $streamId)];
    }

    /** @return array<string,mixed> */
    private static function stream(int $userId, int $streamId): array
    {
        $stmt = Database::connection()->prepare(
            'SELECT s.id, s.title, s.scheduled_start, sp.code AS platform_code,
                    s.category_id AS stream_category_id, s.category_name AS stream_category_name,
                    g.id AS game_id, g.title AS game_title,
                    g.twitch_category_id, g.twitch_category_name, g.twitch_category_source,
                    uc.category_id AS user_category_id, uc.category_name AS user_category_name
               FROM streams s
               JOIN streaming_platforms sp ON sp.id = s.streaming_platform_id
          LEFT JOIN LATERAL (
                  SELECT g.* FROM stream_games sg JOIN games g ON g.id = sg.game_id
                   WHERE sg.stream_id = s.id
                ORDER BY sg.play_order, g.id LIMIT 1
              ) g ON true
          LEFT JOIN user_twitch_categories uc ON uc.user_id = s.user_id AND uc.game_id = g.id
              WHERE s.id = ? AND s.user_id = ?'
        );
        $stmt->execute([$streamId, $userId]);
        $row = $stmt->fetch();

        if ($row === false) {
            throw new UserError(__('ui.message.not_found'));
        }

        return $row;
    }

    /**
     * Normalised names of every creditable key site, by code and by its
     * label in each locale, so #Keymailer matches however it is spelled.
     *
     * @return array<string,true>
     */
    /** Whether a tag names a sponsor (those come from the content's title, never from the stream). */
    public static function isSponsorTag(string $tag): bool
    {
        static $keys = null;
        $keys ??= self::sponsorKeys();

        return isset($keys[self::normalise($tag)]);
    }

    private static function sponsorKeys(): array
    {
        $codes = Database::connection()
            ->query('SELECT code FROM key_platforms WHERE tags_content')
            ->fetchAll(PDO::FETCH_COLUMN);

        $keys = [];

        foreach ($codes as $code) {
            $keys[self::normalise((string) $code)] = true;
            $keys[self::normalise(code_label('key_platform', (string) $code))] = true;
        }

        unset($keys['']);

        return $keys;
    }

    /** "Press Engine", "#PressEngine", "press_engine" -> "pressengine" */
    private static function normalise(string $value): string
    {
        $ascii = iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $value);

        return strtolower((string) preg_replace('/[^A-Za-z0-9]/', '', $ascii === false ? $value : $ascii));
    }

    /** Turns TwitchUser's last error into something the user can act on. */
    private static function failure(): string
    {
        $error = TwitchUser::lastError();

        if ($error !== null && !in_array($error, ['not_connected', 'reconnect'], true)) {
            ErrorLog::note('Twitch: ' . $error);
        }

        return match ($error) {
            'not_connected' => __('ui.message.twitch_not_connected'),
            'reconnect'     => __('ui.message.twitch_reconnect'),
            null            => __('ui.message.provider_error'),
            default         => __('ui.message.twitch_failed'),
        };
    }
}
