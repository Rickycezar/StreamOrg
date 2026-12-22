<?php
declare(strict_types=1);

/**
 * Tags to suggest for a planned stream. Twitch tags are free text and
 * Twitch keeps no list of them, so suggestions come from three places:
 * the streamer's channel as it is now, their past streams (most used
 * first) and what the channels live in the stream's category use now
 * (counted, and kept a day in twitch_category_tags). Sponsor tags are
 * left out: those come from the content on stage. The channel is read
 * with the app's own Twitch access, never the streamer's.
 */
final class TwitchTags
{
    /** How long the tags of a category are kept before asking Twitch again. */
    private const CATEGORY_TTL = 86400;

    /** @var array<int, array{tags:list<string>, language:?string, title:string}> the channel as read in this request */
    private static array $channels = [];

    /** The tags on the streamer's Twitch channel now, sponsor tags left out ([] when not connected). */
    public static function channel(int $userId): array
    {
        return self::usable(self::read($userId)['tags']);
    }

    /** The title on the streamer's Twitch channel now ('' when not connected). */
    public static function channelTitle(int $userId): string
    {
        return trim(self::read($userId)['title']);
    }

    /** The channel's tags, language and title, read once per request. */
    private static function read(int $userId): array
    {
        if (isset(self::$channels[$userId])) {
            return self::$channels[$userId];
        }

        $stmt = Database::connection()->prepare('SELECT twitch_user_id FROM twitch_connections WHERE user_id = ?');
        $stmt->execute([$userId]);
        $broadcaster = $stmt->fetchColumn();

        $channel = $broadcaster === false ? null : Twitch::channel((string) $broadcaster);

        return self::$channels[$userId] = ['tags' => $channel['tags'] ?? [], 'language' => $channel['language'] ?? null, 'title' => (string) ($channel['title'] ?? '')];
    }

    /** The tags of the streamer's past streams, most used first. */
    public static function history(int $userId, int $limit = 40): array
    {
        $stmt = Database::connection()->prepare(
            'SELECT max(tag) AS tag FROM planned_streams, unnest(tags) AS tag
              WHERE user_id = ? GROUP BY lower(tag) ORDER BY count(*) DESC, max(starts_at) DESC LIMIT ' . $limit
        );
        $stmt->execute([$userId]);

        return self::usable($stmt->fetchAll(PDO::FETCH_COLUMN));
    }

    /**
     * The tags most used by channels live in a category now, in the
     * channel's language when known, from the day's copy when there is one.
     */
    public static function category(?string $categoryId, ?string $language = null): array
    {
        if ($categoryId === null || !ctype_digit($categoryId)) {
            return [];
        }

        $key = $categoryId . ($language !== null ? ':' . $language : '');

        $pdo  = Database::connection();
        $stmt = $pdo->prepare('SELECT array_to_json(tags) AS tags, extract(epoch FROM now() - checked_at) AS age FROM twitch_category_tags WHERE category_id = ?');
        $stmt->execute([$key]);
        $row = $stmt->fetch();

        if ($row !== false && (int) $row['age'] < self::CATEGORY_TTL) {
            return self::usable((json_decode((string) $row['tags'], true) ?: []));
        }

        $counted = Twitch::categoryTags($categoryId, $language);

        if ($counted === null) {
            return $row !== false ? self::usable((json_decode((string) $row['tags'], true) ?: [])) : [];
        }

        $tags = array_slice(array_keys($counted), 0, 40);
        $pdo->prepare(
            'INSERT INTO twitch_category_tags (category_id, tags, checked_at) VALUES (?, ?, now())
             ON CONFLICT (category_id) DO UPDATE SET tags = EXCLUDED.tags, checked_at = now()'
        )->execute([$key, pg_text_array($tags)]);

        return self::usable($tags);
    }

    /**
     * Suggestions for the picker: each tag once, channel first, then past
     * streams, then the category; with a search, only the tags that
     * contain it (those starting with it first).
     *
     * @return list<array{id:string, name:string, source:string}>
     */
    public static function suggest(int $userId, ?string $categoryId, string $query = '', int $limit = 30): array
    {
        $seen = [];
        $out  = [];
        $want = mb_strtolower(trim($query));

        foreach (['channel' => self::channel($userId), 'history' => self::history($userId), 'category' => self::category($categoryId, self::read($userId)['language'])] as $source => $tags) {
            foreach ($tags as $tag) {
                $key = mb_strtolower($tag);

                if (isset($seen[$key]) || ($want !== '' && !str_contains($key, $want))) {
                    continue;
                }

                $seen[$key] = true;
                $out[] = ['id' => $tag, 'name' => $tag, 'source' => $source, 'starts' => $want !== '' && str_starts_with($key, $want)];
            }
        }

        if ($want !== '') {
            usort($out, static fn (array $a, array $b): int => $b['starts'] <=> $a['starts']);
        }

        return array_map(static fn (array $t): array => ['id' => $t['id'], 'name' => $t['name'], 'source' => $t['source']], array_slice($out, 0, $limit));
    }

    /** Tags Twitch takes (letters and digits, up to 25), sponsor tags left out. */
    private static function usable(array $tags): array
    {
        return array_values(array_filter(
            array_map('strval', $tags),
            static fn (string $tag): bool => preg_match('/^[\p{L}\p{N}]{1,' . PlannedStreams::TAG_MAX . '}$/u', $tag) === 1 && !TwitchPush::isSponsorTag($tag)
        ));
    }
}
