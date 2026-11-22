<?php
declare(strict_types=1);

/**
 * Key bundles (see 064_key_bundles.sql): keys their owner grouped after
 * adding them (a game and its DLCs, the games of a pack, any platforms)
 * so they are handed out as one item. A bundled key put in a giveaway, a
 * gift or a transfer takes the whole bundle with it, and a status set on
 * one is set on all. A bundle needs at least two keys; one left alone is
 * no longer a bundle.
 */
final class KeyBundles
{
    public const TITLE_MAX = 120;

    /** Statuses a key may have to join a bundle (not handed out yet). */
    public const BUNDLEABLE = ['available', 'reserved', 'for_giveaway', 'used', 'expired', 'revoked'];

    /**
     * Groups keys into a new bundle.
     *
     * @param list<int> $keyIds
     * @return int the bundle's id
     * @throws UserError naming what is wrong
     */
    public static function create(int $userId, array $keyIds, string $title = ''): int
    {
        $keyIds = array_values(array_unique(array_filter(array_map('intval', $keyIds), static fn (int $id): bool => $id > 0)));
        $title  = self::cleanTitle($title);

        if (count($keyIds) < 2) {
            throw new UserError(__('ui.bundle.error_two'));
        }

        return Database::transaction(static function (PDO $pdo) use ($userId, $keyIds, $title): int {
            $stmt = $pdo->prepare(
                'SELECT k.id, k.status, k.bundle_id, k.transfer_item_id, g.title, ' . Giveaways::inPrizeSql('k') . ' AS in_prize, ' . Cosmetics::redeemedSql('k') . ' AS spent
                   FROM game_keys k JOIN games g ON g.id = k.game_id
                  WHERE k.user_id = ? AND k.id = ANY(CAST(? AS bigint[]))
                    FOR UPDATE OF k'
            );
            $stmt->execute([$userId, '{' . implode(',', $keyIds) . '}']);
            $keys = $stmt->fetchAll();

            if (count($keys) !== count($keyIds)) {
                throw new UserError(__('ui.message.not_found'));
            }

            foreach ($keys as $key) {
                $why = match (true) {
                    $key['bundle_id'] !== null                          => 'ui.bundle.error_in_bundle',
                    $key['in_prize']                                    => 'ui.bundle.error_in_prize',
                    $key['transfer_item_id'] !== null                   => 'ui.bundle.error_in_transfer',
                    (bool) $key['spent']                                => 'ui.bundle.error_spent',
                    !in_array($key['status'], self::BUNDLEABLE, true)   => 'ui.bundle.error_status',
                    default                                             => null,
                };

                if ($why !== null) {
                    throw new UserError(sprintf(__($why), $key['title']));
                }
            }

            $stmt = $pdo->prepare('INSERT INTO key_bundles (user_id, title) VALUES (?, ?) RETURNING id');
            $stmt->execute([$userId, $title]);
            $bundleId = (int) $stmt->fetchColumn();

            $pdo->prepare('UPDATE game_keys SET bundle_id = ?, updated_at = now() WHERE user_id = ? AND id = ANY(CAST(? AS bigint[]))')
                ->execute([$bundleId, $userId, '{' . implode(',', $keyIds) . '}']);

            return $bundleId;
        });
    }

    /** Names a bundle (blank: no name, it is called after its keys). */
    public static function rename(int $userId, int $bundleId, string $title): bool
    {
        $stmt = Database::connection()->prepare('UPDATE key_bundles SET title = ? WHERE id = ? AND user_id = ?');
        $stmt->execute([self::cleanTitle($title), $bundleId, $userId]);

        return $stmt->rowCount() > 0;
    }

    /**
     * Undoes a bundle: its keys are single keys again. Not while one of
     * them waits in a giveaway or a transfer, which took the bundle as a
     * whole.
     *
     * @throws UserError when the bundle is out in a giveaway or a transfer
     */
    public static function dissolve(int $userId, int $bundleId): bool
    {
        return Database::transaction(static function (PDO $pdo) use ($userId, $bundleId): bool {
            $stmt = $pdo->prepare(
                'SELECT count(*) FILTER (WHERE k.transfer_item_id IS NOT NULL OR ' . self::openPrizeSql('k') . ')
                   FROM game_keys k WHERE k.bundle_id = ? AND k.user_id = ?'
            );
            $stmt->execute([$bundleId, $userId]);

            if ((int) $stmt->fetchColumn() > 0) {
                throw new UserError(__('ui.bundle.error_busy'));
            }

            $stmt = $pdo->prepare('DELETE FROM key_bundles WHERE id = ? AND user_id = ?');
            $stmt->execute([$bundleId, $userId]);

            return $stmt->rowCount() > 0;
        });
    }

    /** Drops bundles of a user left with fewer than two keys (after a key was deleted). */
    public static function tidy(int $userId): void
    {
        Database::connection()->prepare(
            'DELETE FROM key_bundles b WHERE b.user_id = ? AND (SELECT count(*) FROM game_keys k WHERE k.bundle_id = b.id) < 2'
        )->execute([$userId]);
    }

    /**
     * A user's bundles, newest first, each with its keys (no codes).
     *
     * @return list<array{id:int, title:?string, label:string, created_at:string, busy:bool, keys:list<array>}>
     */
    public static function forUser(int $userId): array
    {
        $stmt = Database::connection()->prepare(
            'SELECT b.id AS bundle_id, b.title AS bundle_title, b.created_at,
                    k.id, k.status, k.content_type, k.key_type, k.transfer_item_id, ' . self::openPrizeSql('k') . ' AS in_prize,
                    g.title, gp.code AS platform_code, kp.code AS source_code
               FROM key_bundles b
               JOIN game_keys k ON k.bundle_id = b.id
               JOIN games g ON g.id = k.game_id
               JOIN game_platforms gp ON gp.id = k.game_platform_id
               JOIN key_platforms kp ON kp.id = k.key_platform_id
              WHERE b.user_id = ?
           ORDER BY b.created_at DESC, b.id DESC, k.content_type = \'dlc\', g.title, k.id'
        );
        $stmt->execute([$userId]);

        $bundles = [];

        foreach ($stmt->fetchAll() as $row) {
            $id = (int) $row['bundle_id'];
            $bundles[$id] ??= ['id' => $id, 'title' => $row['bundle_title'], 'created_at' => $row['created_at'], 'busy' => false, 'keys' => []];
            $bundles[$id]['busy'] = $bundles[$id]['busy'] || $row['in_prize'] || $row['transfer_item_id'] !== null;
            $bundles[$id]['keys'][] = $row;
        }

        return array_values(array_map(static fn (array $b): array => $b + ['label' => self::label($b['title'], $b['keys'])], $bundles));
    }

    /**
     * The other keys of a key's bundle (none when it is not bundled).
     *
     * @return list<array> rows of game_keys
     */
    public static function othersOf(PDO $pdo, int $keyId): array
    {
        $stmt = $pdo->prepare(
            'SELECT o.* FROM game_keys k JOIN game_keys o ON o.bundle_id = k.bundle_id AND o.id <> k.id
              WHERE k.id = ? AND k.bundle_id IS NOT NULL ORDER BY o.content_type = \'dlc\', o.id'
        );
        $stmt->execute([$keyId]);

        return $stmt->fetchAll();
    }

    /**
     * A bundle's name: the one it was given, else its first key's game
     * "+ N" ("Hades + 2").
     *
     * @param list<array{title:string}> $keys
     */
    public static function label(?string $title, array $keys): string
    {
        if ($title !== null && $title !== '') {
            return $title;
        }

        $first = (string) ($keys[0]['title'] ?? '');

        return count($keys) > 1 ? sprintf(__('ui.bundle.label_auto'), $first, count($keys) - 1) : $first;
    }

    /** SQL: whether a key waits in a giveaway prize not claimed yet (as main key or extra). */
    public static function openPrizeSql(string $alias): string
    {
        return "(EXISTS (SELECT 1 FROM giveaway_prizes p WHERE p.game_key_id = {$alias}.id AND p.claimed_at IS NULL)
                 OR EXISTS (SELECT 1 FROM giveaway_prize_extras x JOIN giveaway_prizes p ON p.id = x.prize_id
                             WHERE x.game_key_id = {$alias}.id AND p.claimed_at IS NULL))";
    }

    private static function cleanTitle(string $title): ?string
    {
        $title = trim((string) preg_replace('/\s+/u', ' ', $title));

        if (mb_strlen($title) > self::TITLE_MAX) {
            throw new UserError(sprintf(__('ui.bundle.error_title'), self::TITLE_MAX));
        }

        return $title === '' ? null : $title;
    }
}
