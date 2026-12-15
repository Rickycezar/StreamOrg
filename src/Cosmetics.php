<?php
declare(strict_types=1);

/**
 * Owning game looks (see 067_cosmetics.sql). A look is a hero, an effect,
 * a finale or a scene of a hosted game (its manifest's cosmetics). Everybody owns
 * the game's defaults and the free looks (as the game's manifest says,
 * unless an administrator decided otherwise for that look); anything
 * else a viewer owns only once given to them, by an administrator or by
 * redeeming a code. Viewers only see, choose and send to the game the
 * looks they own (GameProfiles).
 */
final class Cosmetics
{
    /** The manifest's slots and the kind of look in each. */
    public const KINDS = ['melee' => 'hero', 'ranged' => 'hero', 'effects' => 'effect', 'finales' => 'finale', 'scenes' => 'scene'];

    private const CODE_ALPHABET = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';

    public const CONDITION_MAX = 500;

    /**
     * Every look a game offers, once per kind: id => the catalog item
     * (heroes appear on both sides but are one look).
     *
     * @return array<string, array<string, array>> kind => id => item
     */
    public static function looks(string $game): array
    {
        $looks = ['hero' => [], 'effect' => [], 'finale' => [], 'scene' => []];

        foreach (GameProfiles::catalog($game) ?? [] as $slot => $items) {
            foreach ($items as $item) {
                $looks[self::KINDS[$slot]][$item['id']] ??= $item + ['default' => false];
                $looks[self::KINDS[$slot]][$item['id']]['default'] = $looks[self::KINDS[$slot]][$item['id']]['default'] || $item['default'];
                $looks[self::KINDS[$slot]][$item['id']]['free'] = $looks[self::KINDS[$slot]][$item['id']]['free'] || $item['free'];
            }
        }

        return $looks;
    }

    /** @return array<string, array> "kind:id" => the cosmetic_items row */
    public static function settings(string $game): array
    {
        $stmt = Database::connection()->prepare('SELECT * FROM cosmetic_items WHERE game = ?');
        $stmt->execute([$game]);
        $rows = [];

        foreach ($stmt->fetchAll() as $row) {
            $rows[$row['kind'] . ':' . $row['item_id']] = $row;
        }

        return $rows;
    }

    /**
     * What a viewer owns in a game (the free looks and defaults included).
     * Without a viewer, only what everybody owns.
     *
     * @return array<string, array<string, true>> kind => id => true
     */
    public static function owned(?int $viewerId, string $game): array
    {
        return self::ownedBy($viewerId === null ? [] : [$viewerId], $game)[$viewerId ?? 0] ?? self::everybody($game);
    }

    /**
     * What several viewers own at once (for answering a game about many
     * players in one go).
     *
     * @param list<int> $viewerIds
     * @return array<int, array<string, array<string, true>>> viewer id => kind => id => true
     */
    public static function ownedBy(array $viewerIds, string $game): array
    {
        LookGifts::releaseDue();

        $base = self::everybody($game);
        $out  = [];

        foreach ($viewerIds as $id) {
            $out[$id] = $base;
        }

        if ($viewerIds !== []) {
            $stmt = Database::connection()->prepare('SELECT viewer_id, kind, item_id FROM cosmetic_grants WHERE game = ? AND viewer_id = ANY(?::bigint[]) AND (available_at IS NULL OR available_at <= now())');
            $stmt->execute([$game, '{' . implode(',', array_map('intval', $viewerIds)) . '}']);

            foreach ($stmt->fetchAll() as $row) {
                $out[(int) $row['viewer_id']][$row['kind']][$row['item_id']] = true;
            }
        }

        foreach ($out as $id => $owned) {
            $out[$id] = self::withHeroFinales($game, $owned);
        }

        return $out;
    }

    /**
     * What is owned, with the finale each owned hero brings (see
     * GameProfiles::heroFinale): it comes with the hero.
     *
     * @param array<string, array<string, true>> $owned
     * @return array<string, array<string, true>>
     */
    private static function withHeroFinales(string $game, array $owned): array
    {
        foreach (GameProfiles::heroFinales($game) as $hero => $finale) {
            if (isset($owned['hero'][$hero])) {
                $owned['finale'][$finale] = true;
            }
        }

        return $owned;
    }

    /** @return array<string, array<string, true>> the looks everybody owns: the defaults and the free ones */
    private static function everybody(string $game): array
    {
        if (isset(self::$everybody[$game])) {
            return self::$everybody[$game];
        }

        $settings = self::settings($game);
        $owned    = ['hero' => [], 'effect' => [], 'finale' => [], 'scene' => []];

        foreach (self::looks($game) as $kind => $items) {
            foreach ($items as $id => $item) {
                $set = $settings[$kind . ':' . $id] ?? null;

                if ($item['default'] || (($set['free'] ?? null) !== null ? (bool) $set['free'] : $item['free'])) {
                    $owned[$kind][$id] = true;
                }
            }
        }

        return self::$everybody[$game] = self::withHeroFinales($game, $owned);
    }

    /** Forgets what is cached in this request (after settings change). */
    public static function forget(): void
    {
        self::$everybody = [];
    }

    /** @var array<string, array<string, array<string, true>>> */
    private static array $everybody = [];

    /**
     * Saves how a look is had: free for everybody or not, and how to get
     * it (Portuguese and English). Free as the game says is not stored, so
     * the look keeps following the game; only a different choice is. The
     * game's defaults stay free anyway.
     *
     * @throws UserError
     */
    public static function configure(string $game, string $kind, string $id, bool $free, string $conditionPt, string $conditionEn, int $userId): void
    {
        if (!isset(self::looks($game)[$kind][$id])) {
            throw new UserError(__('ui.message.not_found'));
        }

        $conditionPt = trim($conditionPt);
        $conditionEn = trim($conditionEn);

        if (mb_strlen($conditionPt) > self::CONDITION_MAX || mb_strlen($conditionEn) > self::CONDITION_MAX) {
            throw new UserError(sprintf(__('ui.cosmetics.error_condition'), self::CONDITION_MAX));
        }

        $decided = $free === (self::looks($game)[$kind][$id]['free'] || self::looks($game)[$kind][$id]['default']) ? null : ($free ? 'true' : 'false');

        Database::connection()->prepare(
            'INSERT INTO cosmetic_items (game, kind, item_id, free, condition_pt, condition_en, updated_by) VALUES (?, ?, ?, ?, ?, ?, ?)
             ON CONFLICT (game, kind, item_id) DO UPDATE SET free = EXCLUDED.free, condition_pt = EXCLUDED.condition_pt,
                    condition_en = EXCLUDED.condition_en, updated_by = EXCLUDED.updated_by, updated_at = now()'
        )->execute([$game, $kind, $id, $decided, $conditionPt === '' ? null : $conditionPt, $conditionEn === '' ? null : $conditionEn, $userId]);

        self::forget();
    }

    /** How to get a look, in the language shown (else the other one), or null. */
    public static function condition(?array $setting, string $locale): ?string
    {
        if ($setting === null) {
            return null;
        }

        $first  = str_starts_with($locale, 'pt') ? 'condition_pt' : 'condition_en';
        $second = $first === 'condition_pt' ? 'condition_en' : 'condition_pt';

        return ($setting[$first] ?? null) ?: (($setting[$second] ?? null) ?: null);
    }

    /**
     * Gives a viewer a look (nothing changes when they already have it),
     * written in their history (see 071_cosmetic_log.sql) as given,
     * redeemed with a code, or given to many at once ($note: the criteria).
     *
     * With $availableAt the look is theirs only from that moment (see
     * ownedBy); a look already waiting is brought forward, never delayed.
     *
     * @return bool whether it was new to them (or now comes sooner)
     * @throws UserError
     */
    public static function grant(int $viewerId, string $game, string $kind, string $id, string $source, ?int $codeId = null, ?int $userId = null, bool $bulk = false, ?string $note = null, ?string $availableAt = null): bool
    {
        if (!isset(self::looks($game)[$kind][$id])) {
            throw new UserError(__('ui.message.not_found'));
        }

        $stmt = Database::connection()->prepare(
            'INSERT INTO cosmetic_grants (viewer_id, game, kind, item_id, source, code_id, granted_by, available_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?)
             ON CONFLICT (viewer_id, game, kind, item_id) DO UPDATE
                SET available_at = CASE WHEN EXCLUDED.available_at IS NULL THEN NULL ELSE least(cosmetic_grants.available_at, EXCLUDED.available_at) END
              WHERE cosmetic_grants.available_at IS NOT NULL
                AND (EXCLUDED.available_at IS NULL OR EXCLUDED.available_at < cosmetic_grants.available_at)'
        );
        $stmt->execute([$viewerId, $game, $kind, $id, $source, $codeId, $userId, $availableAt]);

        if ($stmt->rowCount() === 0) {
            return false;
        }

        self::log(['viewer_id' => $viewerId, 'game' => $game, 'kind' => $kind, 'item_id' => $id,
            'action' => $bulk ? 'bulk' : ($source === 'code' ? 'redeem' : 'grant'), 'code_id' => $codeId, 'by_user' => $userId, 'note' => $note]);

        return true;
    }

    /** Takes a look back from a viewer; their profile falls back to the default for it. */
    public static function revoke(int $viewerId, string $game, string $kind, string $id, ?int $userId = null): void
    {
        $stmt = Database::connection()->prepare('DELETE FROM cosmetic_grants WHERE viewer_id = ? AND game = ? AND kind = ? AND item_id = ?');
        $stmt->execute([$viewerId, $game, $kind, $id]);

        if ($stmt->rowCount() > 0) {
            self::log(['viewer_id' => $viewerId, 'game' => $game, 'kind' => $kind, 'item_id' => $id, 'action' => 'revoke', 'by_user' => $userId]);
        }
    }

    /**
     * Writes one event of the looks history.
     *
     * @param array{viewer_id?: ?int, twitch_login?: ?string, game: string, kind: string, item_id: string, action: string, code_id?: ?int, by_user?: ?int, note?: ?string} $row
     */
    public static function log(array $row): void
    {
        Database::connection()->prepare(
            'INSERT INTO cosmetic_log (viewer_id, twitch_login, game, kind, item_id, action, code_id, by_user, note) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)'
        )->execute([$row['viewer_id'] ?? null, $row['twitch_login'] ?? null, $row['game'], $row['kind'], $row['item_id'], $row['action'],
            $row['code_id'] ?? null, $row['by_user'] ?? null, isset($row['note']) ? mb_substr((string) $row['note'], 0, 500) : null]);
    }

    /**
     * A viewer's looks history, newest first: their events, and prize
     * links made for their Twitch login.
     *
     * @return list<array>
     */
    public static function logOf(int $viewerId, string $login): array
    {
        $stmt = Database::connection()->prepare(
            'SELECT l.*, c.code_hint, u.username AS by_name FROM cosmetic_log l
          LEFT JOIN cosmetic_codes c ON c.id = l.code_id LEFT JOIN users u ON u.id = l.by_user
              WHERE l.viewer_id = ? OR lower(l.twitch_login) = lower(?)
           ORDER BY l.at DESC, l.id DESC LIMIT 500'
        );
        $stmt->execute([$viewerId, $login]);

        return $stmt->fetchAll();
    }

    /** @return list<array> the looks given to a viewer, newest first */
    public static function grantsOf(int $viewerId): array
    {
        LookGifts::releaseDue();

        $stmt = Database::connection()->prepare(
            'SELECT g.*, c.code_hint, u.username AS granted_by_name FROM cosmetic_grants g
          LEFT JOIN cosmetic_codes c ON c.id = g.code_id LEFT JOIN users u ON u.id = g.granted_by
              WHERE g.viewer_id = ? ORDER BY g.created_at DESC'
        );
        $stmt->execute([$viewerId]);

        return $stmt->fetchAll();
    }

    /**
     * Makes codes that give looks: $count codes, each redeemable by
     * $maxUses viewers until $expiresAt. Only their hash is kept, so the
     * codes are returned once, here.
     *
     * @param list<string> $items "kind:id" looks of $game
     * @return list<string> the codes
     * @throws UserError
     */
    public static function createCodes(string $game, array $items, int $count, int $maxUses, ?string $expiresAt, string $note, int $userId): array
    {
        $looks = self::looks($game);
        $items = array_values(array_unique(array_filter($items, static function (string $item) use ($looks): bool {
            [$kind, $id] = array_pad(explode(':', $item, 2), 2, '');
            return isset($looks[$kind][$id]);
        })));

        $error = match (true) {
            $items === []                          => 'ui.cosmetics.error_no_items',
            $count < 1 || $count > 500             => 'ui.cosmetics.error_count',
            $maxUses < 1 || $maxUses > 100000      => 'ui.cosmetics.error_uses',
            $expiresAt !== null && strtotime($expiresAt) === false => 'ui.cosmetics.error_expiry',
            mb_strlen($note) > 200                 => 'ui.cosmetics.error_note',
            default                                => null,
        };

        if ($error !== null) {
            throw new UserError(__($error));
        }

        $json  = json_encode(array_map(static function (string $item): array {
            [$kind, $id] = explode(':', $item, 2);
            return ['kind' => $kind, 'id' => $id];
        }, $items));
        $codes = [];
        $stmt  = Database::connection()->prepare(
            'INSERT INTO cosmetic_codes (code_hash, code_hint, game, items, max_uses, expires_at, note, created_by) VALUES (?, ?, ?, ?, ?, ?, ?, ?)'
        );

        Database::transaction(static function () use ($count, $stmt, $game, $json, $maxUses, $expiresAt, $note, $userId, &$codes): void {
            for ($i = 0; $i < $count; $i++) {
                $code = self::newCode();
                $stmt->execute([self::hash($code), substr($code, -4), $game, $json, $maxUses, $expiresAt, trim($note) === '' ? null : trim($note), $userId]);
                $codes[] = $code;
            }
        });

        return $codes;
    }

    /**
     * Redeems a code for a viewer: gives them its looks. A code works once
     * per viewer, while it has uses left, has not ended and is not
     * disabled.
     *
     * @return list<array{kind: string, id: string}> the looks it gave
     * @throws UserError
     */
    public static function redeem(array $viewer, string $code): array
    {
        $code = strtoupper((string) preg_replace('/[^A-Za-z0-9]/', '', $code));

        if (strlen($code) < 8 || strlen($code) > 40) {
            throw new UserError(__('ui.cosmetics.code_invalid'));
        }

        return Database::transaction(static function (PDO $pdo) use ($viewer, $code): array {
            $stmt = $pdo->prepare('SELECT * FROM cosmetic_codes WHERE code_hash = ? FOR UPDATE');
            $stmt->execute([self::hash($code)]);
            $row = $stmt->fetch();

            if ($row === false || $row['disabled_at'] !== null) {
                throw new UserError(__('ui.cosmetics.code_invalid'));
            }

            if ($row['expires_at'] !== null && strtotime((string) $row['expires_at']) < time()) {
                throw new UserError(__('ui.cosmetics.code_expired'));
            }

            $used = $pdo->prepare('SELECT 1 FROM cosmetic_code_uses WHERE code_id = ? AND viewer_id = ?');
            $used->execute([$row['id'], $viewer['id']]);

            if ($used->fetchColumn() !== false) {
                throw new UserError(__('ui.cosmetics.code_used_by_you'));
            }

            if ((int) $row['uses'] >= (int) $row['max_uses']) {
                throw new UserError(__('ui.cosmetics.code_used_up'));
            }

            $items = array_values(array_filter(array_map(static fn ($i): array => ['kind' => (string) ($i['kind'] ?? ''), 'id' => (string) ($i['id'] ?? '')],
                json_decode((string) $row['items'], true) ?: []), static fn (array $i): bool => isset(self::looks((string) $row['game'])[$i['kind']][$i['id']])));

            if ($items === []) {
                throw new UserError(__('ui.viewer_game.state_nothing'));
            }

            $pdo->prepare('INSERT INTO cosmetic_code_uses (code_id, viewer_id) VALUES (?, ?)')->execute([$row['id'], $viewer['id']]);
            $pdo->prepare('UPDATE cosmetic_codes SET uses = uses + 1 WHERE id = ?')->execute([$row['id']]);

            foreach ($items as $item) {
                self::grant((int) $viewer['id'], (string) $row['game'], $item['kind'], $item['id'], 'code', (int) $row['id']);
            }

            return $items;
        });
    }

    /** The catalog entry a look already has, or null (nothing is made here). */
    public static function catalogGameIfAny(string $game, string $kind, string $id): ?int
    {
        $stmt = Database::connection()->prepare('SELECT catalog_game_id FROM cosmetic_items WHERE game = ? AND kind = ? AND item_id = ? AND catalog_game_id IS NOT NULL');
        $stmt->execute([$game, $kind, $id]);
        $found = $stmt->fetchColumn();

        return $found === false ? null : (int) $found;
    }

    /**
     * The catalog entry of a look (made, with its art, the first time):
     * how a look delivered as a key shows in vaults, transfers, giveaways
     * and prize cards.
     *
     * @throws UserError
     */
    public static function catalogGame(string $game, string $kind, string $id): int
    {
        $look = self::looks($game)[$kind][$id] ?? null;

        if ($look === null) {
            throw new UserError(__('ui.message.not_found'));
        }

        $pdo  = Database::connection();
        $stmt = $pdo->prepare('SELECT catalog_game_id FROM cosmetic_items WHERE game = ? AND kind = ? AND item_id = ? AND catalog_game_id IS NOT NULL');
        $stmt->execute([$game, $kind, $id]);
        $existing = $stmt->fetchColumn();

        if ($existing !== false) {
            return (int) $existing;
        }

        $texts = Games::texts($game, 'pt-BR');
        $title = ($texts[$look['name']] ?? $id) . ' · ' . __('ui.viewer_game.game_' . str_replace('-', '_', $game));
        $slug  = 'streamorg-' . $game . '-' . $kind . '-' . str_replace('_', '-', $id);

        $insert = $pdo->prepare(
            "INSERT INTO games (title, slug, description, source_provider, source_ref) VALUES (?, ?, ?, 'streamorg', ?)
             ON CONFLICT (slug) DO UPDATE SET title = EXCLUDED.title RETURNING id"
        );
        $insert->execute([$title, $slug, $look['description'] !== null ? ($texts[$look['description']] ?? null) : null, $game . '/' . $kind . '/' . $id]);
        $gameId = (int) $insert->fetchColumn();

        $pdo->prepare(
            'INSERT INTO cosmetic_items (game, kind, item_id, catalog_game_id) VALUES (?, ?, ?, ?)
             ON CONFLICT (game, kind, item_id) DO UPDATE SET catalog_game_id = EXCLUDED.catalog_game_id'
        )->execute([$game, $kind, $id, $gameId]);

        CosmeticArt::draw($gameId, $game, $kind, $id);

        return $gameId;
    }

    /**
     * Makes single-use codes as keys in an account's vault (e.g. the
     * streamorg account, which then transfers them): $count keys per look,
     * each holding a code that gives that look; every look is checked
     * first, then all codes and keys are made together or none. The
     * account's vault must be the managed kind, since its codes are written
     * while its owner is not here.
     *
     * @param list<string> $items "kind:id" looks of $game
     * @return list<int> the keys made (their ids)
     * @throws UserError
     */
    public static function deliverCodes(string $game, array $items, int $count, ?string $expiresAt, string $note, int $adminId, string $username): array
    {
        $stmt = Database::connection()->prepare('SELECT id, vault_mode FROM users WHERE username = ? AND is_active');
        $stmt->execute([trim($username)]);
        $owner = $stmt->fetch();

        if ($owner === false) {
            throw new UserError(__('ui.cosmetics.error_account'));
        }

        if ($owner['vault_mode'] !== 'managed') {
            throw new UserError(__('ui.cosmetics.error_private_vault'));
        }

        $looks   = self::looks($game);
        $catalog = [];

        foreach (array_values(array_unique($items)) as $item) {
            [$kind, $id] = array_pad(explode(':', (string) $item, 2), 2, '');

            if (!isset($looks[$kind][$id])) {
                throw new UserError(__('ui.cosmetics.error_no_items'));
            }

            $catalog[$kind . ':' . $id] = 0;
        }

        if ($catalog === [] || $count < 1 || $count > 500) {
            throw new UserError(__($catalog === [] ? 'ui.cosmetics.error_no_items' : 'ui.cosmetics.error_count'));
        }

        foreach (array_keys($catalog) as $item) {
            [$kind, $id] = explode(':', $item, 2);
            $catalog[$item] = self::catalogGame($game, $kind, $id);
        }

        return Database::transaction(static function (PDO $pdo) use ($catalog, $game, $count, $expiresAt, $note, $adminId, $owner): array {
            $insert = $pdo->prepare(
                "INSERT INTO game_keys (user_id, game_id, key_platform_id, game_platform_id, key_code, key_hash, status, content_type, origin, notes, cosmetic_code_id, expires_at)
                 VALUES (?, ?, (SELECT id FROM key_platforms WHERE code = 'streamorg'), (SELECT id FROM game_platforms WHERE code = 'streamorg'),
                         ?, ?, 'available', 'game', 'streamorg', ?, (SELECT id FROM cosmetic_codes WHERE code_hash = ?),
                         (SELECT expires_at FROM cosmetic_codes WHERE code_hash = ?))
                 RETURNING id"
            );
            $made = [];

            foreach ($catalog as $item => $gameId) {
                foreach (self::createCodes($game, [$item], $count, 1, $expiresAt, $note, $adminId) as $code) {
                    $insert->execute([$owner['id'], $gameId, Vault::encryptCode((int) $owner['id'], $code), Vault::hashCode((int) $owner['id'], $code),
                        trim($note) === '' ? null : trim($note), self::hash($code), self::hash($code)]);
                    $made[] = (int) $insert->fetchColumn();
                }
            }

            return $made;
        });
    }

    /**
     * SQL that is true when the key aliased $alias holds a cosmetic code
     * already redeemed (or disabled): such a key is only a record.
     */
    public static function redeemedSql(string $alias = 'k'): string
    {
        return "EXISTS (SELECT 1 FROM cosmetic_codes cc WHERE cc.id = {$alias}.cosmetic_code_id AND (cc.uses >= cc.max_uses OR cc.disabled_at IS NOT NULL))";
    }

    /**
     * The state of the cosmetic codes some keys hold: whether each was
     * redeemed (by whom and when) or disabled. Keys holding no code are
     * left out.
     *
     * @param list<int> $keyIds
     * @return array<int, array{redeemed: bool, disabled: bool, by: ?string, at: ?string}>
     */
    public static function keyStates(array $keyIds): array
    {
        if ($keyIds === []) {
            return [];
        }

        $stmt = Database::connection()->prepare(
            'SELECT k.id, c.uses, c.max_uses, c.disabled_at,
                    (SELECT v.twitch_login FROM cosmetic_code_uses u JOIN viewers v ON v.id = u.viewer_id WHERE u.code_id = c.id ORDER BY u.created_at DESC LIMIT 1) AS by_login,
                    (SELECT max(u.created_at) FROM cosmetic_code_uses u WHERE u.code_id = c.id) AS at
               FROM game_keys k JOIN cosmetic_codes c ON c.id = k.cosmetic_code_id
              WHERE k.id = ANY(?::bigint[])'
        );
        $stmt->execute(['{' . implode(',', array_map('intval', $keyIds)) . '}']);
        $states = [];

        foreach ($stmt->fetchAll() as $row) {
            $states[(int) $row['id']] = [
                'redeemed' => (int) $row['uses'] >= (int) $row['max_uses'],
                'disabled' => $row['disabled_at'] !== null,
                'by'       => $row['by_login'],
                'at'       => $row['at'],
            ];
        }

        return $states;
    }

    /** Whether a key holds a cosmetic code already redeemed or disabled. */
    public static function keyIsSpent(int $keyId): bool
    {
        $state = self::keyStates([$keyId])[$keyId] ?? null;

        return $state !== null && ($state['redeemed'] || $state['disabled']);
    }

    /**
     * What a code holds and whether it can be redeemed, without redeeming
     * it: its state (valid, invalid, disabled, expired, used_up,
     * used_by_you, nothing: none of its looks exists any more), its game and
     * looks.
     *
     * @return array{state: string, game: ?string, items: list<array{kind: string, id: string}>}
     */
    public static function inspect(string $code, ?array $viewer): array
    {
        $code = strtoupper((string) preg_replace('/[^A-Za-z0-9]/', '', $code));
        $none = ['state' => 'invalid', 'game' => null, 'items' => []];

        if (strlen($code) < 8 || strlen($code) > 40) {
            return $none;
        }

        $stmt = Database::connection()->prepare('SELECT * FROM cosmetic_codes WHERE code_hash = ?');
        $stmt->execute([self::hash($code)]);
        $row = $stmt->fetch();

        if ($row === false) {
            return $none;
        }

        $items = array_values(array_filter(array_map(static fn ($i): array => ['kind' => (string) ($i['kind'] ?? ''), 'id' => (string) ($i['id'] ?? '')],
            json_decode((string) $row['items'], true) ?: []), static fn (array $i): bool => isset(self::looks((string) $row['game'])[$i['kind']][$i['id']])));

        $usedByYou = false;

        if ($viewer !== null) {
            $used = Database::connection()->prepare('SELECT 1 FROM cosmetic_code_uses WHERE code_id = ? AND viewer_id = ?');
            $used->execute([$row['id'], $viewer['id']]);
            $usedByYou = $used->fetchColumn() !== false;
        }

        $state = match (true) {
            $row['disabled_at'] !== null                                                    => 'disabled',
            $usedByYou                                                                      => 'used_by_you',
            (int) $row['uses'] >= (int) $row['max_uses']                                    => 'used_up',
            $row['expires_at'] !== null && strtotime((string) $row['expires_at']) < time()  => 'expired',
            $items === []                                                                   => 'nothing',
            default                                                                         => 'valid',
        };

        return ['state' => $state, 'game' => (string) $row['game'], 'items' => $items];
    }

    /**
     * Everything that happened to a code, oldest first, for administrators
     * only: made (by whom), each vault it sat in (delivered by StreamOrg or
     * received in a transfer, and used or sent on from there), the
     * giveaways and gifts it was a prize in and who won it, who redeemed
     * it, and when it was disabled.
     *
     * @return list<array{at: string, event: string, who: ?string, detail: ?string}>
     */
    public static function history(int $codeId): array
    {
        $pdo  = Database::connection();
        $code = $pdo->prepare('SELECT c.*, u.username FROM cosmetic_codes c LEFT JOIN users u ON u.id = c.created_by WHERE c.id = ?');
        $code->execute([$codeId]);
        $row = $code->fetch();

        if ($row === false) {
            return [];
        }

        $events = [['at' => (string) $row['created_at'], 'event' => 'created', 'who' => $row['username'], 'detail' => $row['note']]];

        $keys = $pdo->prepare(
            'SELECT k.id, k.origin, k.status, k.created_at, k.received_at, k.updated_at, u.username
               FROM game_keys k JOIN users u ON u.id = k.user_id WHERE k.cosmetic_code_id = ? ORDER BY k.id'
        );
        $keys->execute([$codeId]);

        foreach ($keys->fetchAll() as $key) {
            $events[] = ['at' => (string) ($key['received_at'] ?? $key['created_at']), 'event' => $key['origin'] === 'transfer' ? 'received' : 'delivered', 'who' => $key['username'], 'detail' => null];

            if (in_array($key['status'], ['used', 'transferred'], true)) {
                $events[] = ['at' => (string) $key['updated_at'], 'event' => $key['status'] === 'used' ? 'used' : 'sent', 'who' => $key['username'], 'detail' => null];
            }
        }

        $prizes = $pdo->prepare(
            'SELECT p.created_at, p.claimed_at, g.title, g.is_direct, u.username, w.twitch_login AS winner
               FROM giveaway_prizes p JOIN giveaways g ON g.id = p.giveaway_id JOIN users u ON u.id = g.user_id
          LEFT JOIN giveaway_winners w ON w.id = p.winner_id
              WHERE p.game_key_id IN (SELECT id FROM game_keys WHERE cosmetic_code_id = ?)
                 OR p.id IN (SELECT x.prize_id FROM giveaway_prize_extras x JOIN game_keys k ON k.id = x.game_key_id WHERE k.cosmetic_code_id = ?)'
        );
        $prizes->execute([$codeId, $codeId]);

        foreach ($prizes->fetchAll() as $prize) {
            $events[] = ['at' => (string) $prize['created_at'], 'event' => $prize['is_direct'] ? 'gift' : 'prize', 'who' => $prize['username'], 'detail' => $prize['is_direct'] ? null : $prize['title']];

            if ($prize['claimed_at'] !== null) {
                $events[] = ['at' => (string) $prize['claimed_at'], 'event' => 'won', 'who' => $prize['winner'], 'detail' => null];
            }
        }

        $uses = $pdo->prepare('SELECT u.created_at, v.twitch_login FROM cosmetic_code_uses u JOIN viewers v ON v.id = u.viewer_id WHERE u.code_id = ?');
        $uses->execute([$codeId]);

        foreach ($uses->fetchAll() as $use) {
            $events[] = ['at' => (string) $use['created_at'], 'event' => 'redeemed', 'who' => $use['twitch_login'], 'detail' => null];
        }

        if ($row['disabled_at'] !== null) {
            $events[] = ['at' => (string) $row['disabled_at'], 'event' => 'disabled', 'who' => null, 'detail' => null];
        }

        usort($events, static fn (array $a, array $b): int => strcmp($a['at'], $b['at']));

        return $events;
    }

    /** @return list<array> the codes made, newest first */
    public static function codes(int $limit = 200): array
    {
        $stmt = Database::connection()->prepare(
            'SELECT c.*, u.username AS created_by_name FROM cosmetic_codes c LEFT JOIN users u ON u.id = c.created_by
           ORDER BY c.created_at DESC, c.id DESC LIMIT ?'
        );
        $stmt->execute([$limit]);

        return $stmt->fetchAll();
    }

    /** Stops a code from being redeemed (what it already gave stays). */
    public static function disableCode(int $codeId): bool
    {
        $stmt = Database::connection()->prepare('UPDATE cosmetic_codes SET disabled_at = now() WHERE id = ? AND disabled_at IS NULL');
        $stmt->execute([$codeId]);

        return $stmt->rowCount() > 0;
    }

    /** A new code: XXXX-XXXX-XXXX from letters and digits that are not mistaken for each other. */
    private static function newCode(): string
    {
        $chars = '';

        for ($i = 0; $i < 12; $i++) {
            $chars .= self::CODE_ALPHABET[random_int(0, strlen(self::CODE_ALPHABET) - 1)];
        }

        return implode('-', str_split($chars, 4));
    }

    private static function hash(string $code): string
    {
        return hash_hmac('sha256', strtoupper((string) preg_replace('/[^A-Za-z0-9]/', '', $code)), 'cosmetic-code:' . (string) Config::get('security.app_key', ''));
    }
}
