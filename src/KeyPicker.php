<?php
declare(strict_types=1);

/**
 * The keys a picker offers (views/partials/key_pick.php), the same way
 * wherever keys are chosen: giveaway prizes, transfers to another
 * creator and new bundles. No codes, only what helps to find a key:
 * game (with its picture), platform, source, type, content, status,
 * redeem-by date, whether it is still sealed, whether it is a StreamOrg
 * look (shown on a tab of their own) and the bundle it belongs to. A bundle is offered as
 * one item for prizes and transfers (only when every key of it can go),
 * and its keys not at all for a new bundle.
 */
final class KeyPicker
{
    public const PURPOSES = ['prize', 'transfer', 'bundle'];

    /**
     * @param 'prize'|'transfer'|'bundle' $purpose
     * @return list<array<string, mixed>>
     */
    public static function rows(int $userId, string $purpose): array
    {
        $where = match ($purpose) {
            'prize'    => "k.status IN ('available', 'for_giveaway') AND NOT k.is_placeholder AND k.transfer_item_id IS NULL AND NOT " . Giveaways::inPrizeSql('k'),
            'transfer' => "k.status IN ('available', 'for_giveaway') AND NOT k.is_placeholder AND k.transfer_item_id IS NULL AND NOT " . Giveaways::inPrizeSql('k'),
            'bundle'   => "k.bundle_id IS NULL AND k.status IN ('" . implode("', '", KeyBundles::BUNDLEABLE) . "') AND k.transfer_item_id IS NULL AND NOT " . Giveaways::inPrizeSql('k'),
        };

        $stmt = Database::connection()->prepare(
            "SELECT k.id, k.status, k.key_type, k.content_type, k.expires_at, k.code_seen, k.bundle_id, k.cosmetic_code_id,
                    g.id AS game_id, g.title, gp.code AS platform_code, kp.code AS source_code,
                    b.title AS bundle_title, t.path AS thumb_path, t.updated_at AS thumb_version,
                    (SELECT count(*) FROM game_keys bk WHERE bk.bundle_id = k.bundle_id) AS bundle_size
               FROM game_keys k
               JOIN games g ON g.id = k.game_id
               JOIN game_platforms gp ON gp.id = k.game_platform_id
               JOIN key_platforms kp ON kp.id = k.key_platform_id
          LEFT JOIN key_bundles b ON b.id = k.bundle_id
          LEFT JOIN game_images t ON t.game_id = g.id AND t.kind = 'thumb'
              WHERE k.user_id = ? AND {$where} AND NOT " . Cosmetics::redeemedSql('k') . "
           ORDER BY g.title, k.content_type = 'dlc', gp.code, k.id"
        );
        $stmt->execute([$userId]);
        $rows = $stmt->fetchAll();

        if ($purpose === 'bundle') {
            return array_map([self::class, 'shape'], $rows);
        }

        $bundles = [];

        foreach ($rows as $row) {
            if ($row['bundle_id'] !== null) {
                $bundles[(int) $row['bundle_id']][] = $row;
            }
        }

        $out = [];

        foreach ($rows as $row) {
            if ($row['bundle_id'] === null) {
                $out[] = self::shape($row);
                continue;
            }

            $members = $bundles[(int) $row['bundle_id']] ?? [];

            if ($members === [] || (int) $members[0]['id'] !== (int) $row['id'] || count($members) < (int) $row['bundle_size']) {
                continue;
            }

            usort($members, static fn (array $a, array $b): int => [$a['content_type'] === 'dlc', $a['id']] <=> [$b['content_type'] === 'dlc', $b['id']]);
            $out[] = self::shape($members[0]) + [
                'bundle' => [
                    'label' => KeyBundles::label($row['bundle_title'], $members),
                    'keys'  => array_map([self::class, 'shape'], $members),
                ],
            ];
        }

        return $out;
    }

    /** One key as the picker shows it. */
    private static function shape(array $row): array
    {
        return [
            'id'           => (int) $row['id'],
            'game_id'      => (int) $row['game_id'],
            'title'        => (string) $row['title'],
            'platform'     => (string) $row['platform_code'],
            'source'       => (string) $row['source_code'],
            'key_type'     => (string) $row['key_type'],
            'content_type' => (string) $row['content_type'],
            'status'       => (string) $row['status'],
            'expires_at'   => $row['expires_at'],
            'sealed'       => !$row['code_seen'],
            'look'         => $row['cosmetic_code_id'] !== null,
            'thumb'        => $row['thumb_path'] !== null ? GameImages::publicUrl((string) $row['thumb_path'], (string) $row['thumb_version']) : null,
        ];
    }
}
