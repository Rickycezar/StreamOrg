<?php
declare(strict_types=1);

/**
 * The Twitch accounts the viewer statistics leave out: chat bots and the
 * like, kept by administrators (Administration → Ignored accounts). They
 * still chat and are still recorded; every statistic just skips them, so
 * a change counts for the past too. See 082_auto_shoutouts_stats_ignored.sql.
 */
final class StatsIgnored
{
    /** @var ?list<string> */
    private static ?array $logins = null;

    /** @return list<array{login: string, note: ?string, created_at: string, created_by_name: ?string}> the list, by login */
    public static function all(): array
    {
        return Database::connection()->query(
            'SELECT i.login, i.note, i.created_at, u.username AS created_by_name
               FROM stats_ignored_accounts i LEFT JOIN users u ON u.id = i.created_by ORDER BY i.login'
        )->fetchAll();
    }

    /** @return list<string> the logins, lower case */
    public static function logins(): array
    {
        return self::$logins ??= array_map('strval', Database::connection()->query('SELECT login FROM stats_ignored_accounts')->fetchAll(PDO::FETCH_COLUMN));
    }

    /** Whether a Twitch login is left out of the statistics. */
    public static function has(string $login): bool
    {
        return in_array(strtolower($login), self::logins(), true);
    }

    /**
     * Adds logins (one per line, or separated by commas or spaces; an "@"
     * or a twitch.tv link is fine), with an optional note for all of them.
     *
     * @return int how many were new
     * @throws UserError when one is not a Twitch login
     */
    public static function add(string $text, string $note, int $userId): int
    {
        $logins = [];

        foreach (preg_split('/[\s,;]+/', strtolower($text)) ?: [] as $word) {
            $word = (string) preg_replace('#^(https?://)?(www\.)?twitch\.tv/#', '', trim($word, " \t@/"));

            if ($word === '') {
                continue;
            }

            if (!preg_match('/^[a-z0-9_]{1,25}$/', $word)) {
                throw new UserError(sprintf(__('ui.stats_ignored.error_login'), $word));
            }

            $logins[$word] = true;
        }

        if ($logins === []) {
            throw new UserError(__('ui.stats_ignored.error_empty'));
        }

        $note = mb_substr(trim($note), 0, 200);
        $stmt = Database::connection()->prepare(
            'INSERT INTO stats_ignored_accounts (login, note, created_by) VALUES (?, ?, ?) ON CONFLICT (login) DO NOTHING'
        );
        $added = 0;

        foreach (array_keys($logins) as $login) {
            $stmt->execute([$login, $note !== '' ? $note : null, $userId]);
            $added += $stmt->rowCount();
        }

        self::$logins = null;

        return $added;
    }

    /** Counts an account in the statistics again. */
    public static function remove(string $login): void
    {
        Database::connection()->prepare('DELETE FROM stats_ignored_accounts WHERE login = ?')->execute([strtolower($login)]);
        self::$logins = null;
    }
}
