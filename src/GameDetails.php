<?php
declare(strict_types=1);

/**
 * What a streamer needs to present the games of a content on stream:
 * synopsis, developers, publishers, release date and, for Steam games,
 * the latest official news post (see 099_game_details.sql) and the price
 * now, asked of Steam only when the streamer wants it.
 */
final class GameDetails
{
    /** How old a game's news may be before opening its details reads it again. */
    private const NEWS_HOURS = 12;

    /** Reads a Steam game's latest news post and keeps it; a failure leaves the old one, noted in the error log. */
    public static function refreshNews(PDO $pdo, int $gameId, string $appId): void
    {
        try {
            $news = SteamProvider::news($appId);
        } catch (Throwable $e) {
            ErrorLog::note("news for game #{$gameId}: " . $e->getMessage());
            return;
        }

        $pdo->prepare('UPDATE games SET news = CAST(? AS jsonb), news_checked_at = now() WHERE id = ?')
            ->execute([$news === null ? null : json_encode($news, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), $gameId]);
    }

    /**
     * The games of one of the user's contents, in play order, each with
     * its details; Steam ones get their news read first when it is old.
     *
     * @return ?list<array<string,mixed>> null when the content is not the user's
     */
    public static function forContent(int $userId, int $contentId): ?array
    {
        $pdo  = Database::connection();
        $own  = $pdo->prepare('SELECT 1 FROM streams WHERE id = ? AND user_id = ?');
        $own->execute([$contentId, $userId]);

        if ($own->fetchColumn() === false) {
            return null;
        }

        $stale = $pdo->prepare(
            "SELECT g.id, g.source_ref FROM stream_games sg JOIN games g ON g.id = sg.game_id
              WHERE sg.stream_id = ? AND g.source_provider = 'steam' AND g.source_ref IS NOT NULL
                AND (g.news_checked_at IS NULL OR g.news_checked_at < now() - make_interval(hours => ?))"
        );
        $stale->execute([$contentId, self::NEWS_HOURS]);

        foreach ($stale->fetchAll() as $game) {
            self::refreshNews($pdo, (int) $game['id'], (string) $game['source_ref']);
        }

        $stmt = $pdo->prepare(
            "SELECT g.id, g.title, g.description, g.release_date, g.release_precision, g.release_raw, g.store_url,
                    g.source_provider, g.source_ref, g.news,
                    array_to_json(g.developers) AS developers, array_to_json(g.publishers) AS publishers,
                    d.name AS developer, p.name AS publisher
               FROM stream_games sg
               JOIN games g ON g.id = sg.game_id
          LEFT JOIN developers d ON d.id = g.developer_id
          LEFT JOIN publishers p ON p.id = g.publisher_id
              WHERE sg.stream_id = ?
           ORDER BY sg.play_order"
        );
        $stmt->execute([$contentId]);
        $games = $stmt->fetchAll();
        $art   = GameImages::artFor($pdo, array_column($games, 'id'));

        return array_map(static function (array $game) use ($art): array {
            $picture = $art[(int) $game['id']] ?? null;

            return [
                'id'           => (int) $game['id'],
                'title'        => (string) $game['title'],
                'synopsis'     => $game['description'] !== null && trim((string) $game['description']) !== '' ? (string) $game['description'] : null,
                'release_date' => $game['release_date'],
                'precision'    => (string) $game['release_precision'],
                'release_raw'  => $game['release_raw'],
                'developers'   => self::names((string) $game['developers'], $game['developer']),
                'publishers'   => self::names((string) $game['publishers'], $game['publisher']),
                'news'         => $game['news'] !== null ? json_decode((string) $game['news'], true) : null,
                'steam'        => $game['source_provider'] === 'steam' && $game['source_ref'] !== null,
                'store_url'    => $game['store_url'],
                'art'          => $picture ? GameImages::publicUrl($picture['path'], $picture['updated_at']) : null,
            ];
        }, $games);
    }

    /**
     * A Steam game's price now in the store of the user's language's
     * country, keeping the developers and publishers that came with it.
     *
     * @return array{price:?string, regular:?string, discount:int, free:bool}
     * @throws UserError when it is not a Steam game or Steam does not answer
     */
    public static function price(int $gameId): array
    {
        $pdo  = Database::connection();
        $stmt = $pdo->prepare("SELECT source_ref FROM games WHERE id = ? AND source_provider = 'steam' AND source_ref IS NOT NULL");
        $stmt->execute([$gameId]);
        $appId = $stmt->fetchColumn();

        if ($appId === false) {
            throw new UserError(__('ui.message.not_found'));
        }

        try {
            $now = SteamProvider::price((string) $appId, self::country());
        } catch (Throwable $e) {
            ErrorLog::note("price for game #{$gameId}: " . $e->getMessage());
            throw new UserError(__('ui.game_info.price_failed'));
        }

        if ($now === null) {
            throw new UserError(__('ui.game_info.price_none'));
        }

        if ($now['developers'] !== [] || $now['publishers'] !== []) {
            $pdo->prepare(
                'UPDATE games SET developers = CASE WHEN cardinality(CAST(:d AS text[])) > 0 THEN CAST(:d2 AS text[]) ELSE developers END,
                                  publishers = CASE WHEN cardinality(CAST(:p AS text[])) > 0 THEN CAST(:p2 AS text[]) ELSE publishers END
                  WHERE id = :id'
            )->execute([
                'd' => pg_text_array($now['developers']), 'd2' => pg_text_array($now['developers']),
                'p' => pg_text_array($now['publishers']), 'p2' => pg_text_array($now['publishers']), 'id' => $gameId,
            ]);
        }

        return ['price' => $now['price'], 'regular' => $now['regular'], 'discount' => $now['discount'], 'free' => $now['free']];
    }

    /** The Steam store country for the user's language: Brazil for Portuguese, else the United States. */
    private static function country(): string
    {
        return str_starts_with(Lang::locale(), 'pt') ? 'BR' : 'US';
    }

    /**
     * A games.developers / publishers list (as JSON), or the one company
     * the game links to when the list was never filled.
     *
     * @return list<string>
     */
    private static function names(string $json, ?string $linked): array
    {
        $names = array_values(array_filter(array_map('strval', (array) (json_decode($json, true) ?: [])), static fn (string $n): bool => $n !== ''));

        return $names !== [] ? $names : ($linked !== null && $linked !== '' ? [$linked] : []);
    }
}
