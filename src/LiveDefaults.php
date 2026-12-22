<?php
declare(strict_types=1);

/**
 * What a new stream starts with, set in Profile → Defaults: its Twitch
 * category (Just Chatting unless changed; none allowed), its tags (none
 * set: the channel's tags at the time, sponsor tags left out) and a
 * title and fixed message the stream form offers to fill in with a
 * click. Its times come from the weekly schedule (StreamSchedule).
 */
final class LiveDefaults
{
    /**
     * @return array{category:array{0:?string, 1:?string}, tags:list<string>, title:?string, pin:?string}
     */
    public static function forUser(int $userId): array
    {
        $stmt = Database::connection()->prepare(
            'SELECT live_category_id, live_category_name, array_to_json(live_tags) AS tags, live_title, live_pin FROM users WHERE id = ?'
        );
        $stmt->execute([$userId]);
        $row = $stmt->fetch() ?: [];

        return [
            'category' => [$row['live_category_id'] ?? null, $row['live_category_name'] ?? null],
            'tags'     => array_map('strval', json_decode((string) ($row['tags'] ?? '[]'), true) ?: []),
            'title'    => ($row['live_title'] ?? '') !== '' ? (string) $row['live_title'] : null,
            'pin'      => ($row['live_pin'] ?? '') !== '' ? (string) $row['live_pin'] : null,
        ];
    }

    /** The tags a new stream starts with: the ones set, else the channel's. */
    public static function tags(int $userId): array
    {
        $set = self::forUser($userId)['tags'];

        return array_slice($set !== [] ? $set : TwitchTags::channel($userId), 0, PlannedStreams::TAGS_MAX);
    }

    /**
     * Reads the defaults form with the stream form's own rules (title with
     * counters, Twitch's tag rules, the fixed message's length).
     *
     * @param array{0:?string, 1:?string} $category [id, name], checked by the caller
     * @return array{category:array{0:?string, 1:?string}, tags:list<string>, title:?string, pin:?string}
     * @throws UserError naming what is wrong
     */
    public static function fromInput(array $input, array $category, array $counters): array
    {
        $now    = new DateTimeImmutable();
        $stream = PlannedStreams::fromInput($input + ['pin_on' => '1'], $now, $now->modify('+1 hour'), $category, $counters);

        return ['category' => $category, 'tags' => $stream['tags'], 'title' => $stream['title'], 'pin' => $stream['pin']];
    }

    public static function save(int $userId, array $defaults): void
    {
        Database::connection()->prepare(
            'UPDATE users SET live_category_id = ?, live_category_name = ?, live_tags = ?, live_title = ?, live_pin = ? WHERE id = ?'
        )->execute([$defaults['category'][0], $defaults['category'][1], pg_text_array($defaults['tags']), $defaults['title'], $defaults['pin'], $userId]);
    }
}
