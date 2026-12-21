<?php
declare(strict_types=1);

/**
 * Giveaways: prizes that point at keys in the streamer's vault, winners
 * identified by their Twitch account, and claim links.
 *
 * A prize is only a link to its key: nothing is copied when it is added.
 * With a recoverable vault the server reads the key from the vault at the
 * moment a winner claims it. A private vault cannot be opened without its
 * password, so the streamer makes the prizes claimable when they are ready
 * for winners: each code is then sealed with the giveaway's own lock (a
 * random 256-bit key wrapped with the application key, AES-256-GCM bound to
 * the giveaway and prize ids), and the copies can be taken back at any time.
 * Finishing a giveaway returns its unclaimed keys and deletes their copies.
 * A claimed key keeps a sealed copy, so the winner can always see it.
 *
 * A winner is a Twitch user id. Their claim link carries a random token;
 * the database keeps its SHA-256 for lookup and an encrypted copy so the
 * streamer can copy the link again. Redeeming needs a viewer signed in with
 * that very Twitch account (see Viewers), within the claim window.
 *
 * The prize keeps pointing at its key in the vault: claiming marks the
 * prize claimed and the key given away in one transaction.
 *
 * A prize is a vault key or a custom prize (CustomPrizes): its text is
 * encrypted with the vault like a code, so it is sealed, claimed and
 * shown the same way, but never goes to a winner's vault, has no embargo,
 * and a question's answer (sealAnswer) comes back to the streamer.
 *
 * A direct gift (giveDirect) is a hidden giveaway (is_direct) with one key
 * assigned to one person: same link, same claim, never on the giveaways
 * page; claimed, it is finished, and cancelled, its key is free again.
 * See 027_giveaways_and_viewers.sql and 046_direct_gifts.sql.
 */
final class Giveaways
{
    public const STATUSES     = ['planned', 'open', 'closed', 'finished', 'cancelled'];

    /** Statuses in which prizes and winners can no longer change. */
    public const ENDED = ['finished', 'cancelled'];

    /** The longest chat message Twitch takes. */
    public const CHAT_MAX = 500;
    public const WINNER_MODES = ['pick', 'assigned'];
    public const ENTRY_METHODS = ['chat', 'external', 'manual'];

    private const CIPHER = 'aes-256-gcm';

    /** The longest answer a winner can give to a custom prize's question. */
    public const ANSWER_MAX = 500;

    /** SQL: a prize (alias p) with its key and game, or its custom prize. */
    public const PRIZE_JOINS = 'LEFT JOIN game_keys k ON k.id = p.game_key_id
                                LEFT JOIN games g ON g.id = k.game_id
                                LEFT JOIN custom_prizes c ON c.id = p.custom_prize_id';

    /** SQL: a custom prize's columns (alias c), named as CustomPrizes::look reads them. */
    public const CUSTOM_COLUMNS = 'c.id AS custom_id, c.kind AS custom_kind, c.icon AS custom_icon, c.image_path AS custom_image,
                                   c.image_updated_at AS custom_image_at, c.description AS custom_description';

    /**
     * Whether viewers can enter giveaways by chat. Off while the chat bot's
     * join command is hidden (ChatBot::HIDDEN): then entering by chat is
     * offered and shown nowhere — no option, no entries, no draw — and a
     * giveaway set to it reads as picked by hand.
     */
    public static function chatEntries(): bool
    {
        return !in_array('join', ChatBot::HIDDEN, true);
    }

    /**
     * Whether another active giveaway of this streamer (planned, open or
     * closed) already uses the keyword. Archived ones (finished, canceled)
     * free theirs.
     */
    public static function keywordTaken(int $userId, string $keyword, ?int $exceptId = null): bool
    {
        $stmt = Database::connection()->prepare(
            "SELECT 1 FROM giveaways WHERE user_id = ? AND keyword = ? AND id IS DISTINCT FROM CAST(? AS bigint) AND status NOT IN ('finished', 'cancelled')"
        );
        $stmt->execute([$userId, $keyword, $exceptId]);

        return $stmt->fetchColumn() !== false;
    }

    /** @return list<string> the keywords the streamer's active giveaways use, but $exceptId's */
    public static function activeKeywords(int $userId, ?int $exceptId = null): array
    {
        $stmt = Database::connection()->prepare(
            "SELECT keyword FROM giveaways WHERE user_id = ? AND keyword IS NOT NULL AND NOT is_direct
                AND id IS DISTINCT FROM CAST(? AS bigint) AND status NOT IN ('finished', 'cancelled')"
        );
        $stmt->execute([$userId, $exceptId]);

        return array_map('strval', $stmt->fetchAll(PDO::FETCH_COLUMN));
    }

    /**
     * The ways to take part a giveaway form offers.
     *
     * @return list<string>
     */
    public static function entryMethods(): array
    {
        return array_values(array_filter(self::ENTRY_METHODS, static fn (string $m): bool => $m !== 'chat' || self::chatEntries()));
    }

    /** A giveaway's way to take part as shown: chat reads as manual while chat entries are off. */
    public static function entryMethodOf(array $giveaway): string
    {
        $method = (string) $giveaway['entry_method'];

        return $method === 'chat' && !self::chatEntries() ? 'manual' : $method;
    }

    /** A giveaway of this user, or null. */
    public static function find(int $userId, int $giveawayId): ?array
    {
        $stmt = Database::connection()->prepare('SELECT * FROM giveaways WHERE id = ? AND user_id = ?');
        $stmt->execute([$giveawayId, $userId]);

        return $stmt->fetch() ?: null;
    }

    /**
     * Whether a giveaway already has winners (withdrawn ones aside): its
     * winner mode can no longer change, as the claims depend on it.
     */
    public static function hasWinners(int $giveawayId): bool
    {
        $stmt = Database::connection()->prepare('SELECT 1 FROM giveaway_winners WHERE giveaway_id = ? AND cancelled_at IS NULL LIMIT 1');
        $stmt->execute([$giveawayId]);

        return $stmt->fetchColumn() !== false;
    }

    /** Key statuses that can become a prize or a gift; an available key is then marked "for giveaway". */
    public const GIFTABLE = ['for_giveaway', 'available'];

    /**
     * Links vault keys to the giveaway as prizes: each must be this user's,
     * available or marked "for giveaway", hold a real code and not already
     * be a prize. Nothing is copied; the keys stay in the vault. A bundled
     * key brings its whole bundle as one prize (the others as its extras),
     * and only when every key of the bundle can go.
     *
     * @param list<int> $keyIds
     * @return array{added:int, skipped:list<string>} skipped: titles of keys left out
     */
    public static function addPrizes(int $userId, int $giveawayId, array $keyIds): array
    {
        $giveaway = self::find($userId, $giveawayId);

        if ($giveaway === null || in_array($giveaway['status'], self::ENDED, true)) {
            throw new UserError(__('ui.message.giveaway_not_editable'));
        }

        $pdo    = Database::connection();
        $insert = $pdo->prepare(
            'INSERT INTO giveaway_prizes (giveaway_id, game_key_id, position)
             VALUES (?, ?, (SELECT coalesce(max(position), 0) + 1 FROM giveaway_prizes WHERE giveaway_id = ?)) RETURNING id'
        );

        $added   = 0;
        $skipped = [];
        $done    = [];

        foreach (array_unique(array_map('intval', $keyIds)) as $keyId) {
            if (isset($done[$keyId])) {
                continue;
            }

            $outcome = Database::transaction(static function (PDO $pdo) use ($userId, $keyId, $giveawayId, $insert, &$done): ?string {
                $group = self::prizeGroup($pdo, $userId, $keyId);

                if ($group === null) {
                    return null;
                }

                foreach ($group['keys'] as $member) {
                    $done[(int) $member['id']] = true;
                }

                if (!$group['ok']) {
                    return $group['label'];
                }

                $insert->execute([$giveawayId, $keyId, $giveawayId]);
                self::attachExtras($pdo, (int) $insert->fetchColumn(), $group['keys'], $keyId);

                return '';
            });

            if ($outcome === '') {
                $added++;
            } elseif ($outcome !== null) {
                $skipped[] = $outcome;
            }
        }

        return ['added' => $added, 'skipped' => $skipped];
    }

    /**
     * Adds custom prizes from the vault to the giveaway: each must be this
     * user's, not a template, never given and in no giveaway.
     *
     * @param list<int> $customIds
     * @return int how many were added
     */
    public static function addCustomPrizes(int $userId, int $giveawayId, array $customIds): int
    {
        $giveaway = self::find($userId, $giveawayId);

        if ($giveaway === null || in_array($giveaway['status'], self::ENDED, true)) {
            throw new UserError(__('ui.message.giveaway_not_editable'));
        }

        return Database::transaction(static function (PDO $pdo) use ($userId, $giveawayId, $customIds): int {
            $free = $pdo->prepare(
                'SELECT c.id FROM custom_prizes c
                  WHERE c.id = ? AND c.user_id = ? AND NOT c.is_template AND c.given_at IS NULL
                    AND NOT EXISTS (SELECT 1 FROM giveaway_prizes p WHERE p.custom_prize_id = c.id)
                    FOR UPDATE'
            );
            $insert = $pdo->prepare(
                'INSERT INTO giveaway_prizes (giveaway_id, custom_prize_id, position)
                 VALUES (?, ?, (SELECT coalesce(max(position), 0) + 1 FROM giveaway_prizes WHERE giveaway_id = ?))'
            );
            $added = 0;

            foreach (array_unique(array_map('intval', $customIds)) as $customId) {
                $free->execute([$customId, $userId]);

                if ($free->fetchColumn() !== false) {
                    $insert->execute([$giveawayId, $customId, $giveawayId]);
                    $added++;
                }
            }

            return $added;
        });
    }

    /**
     * A key and the rest of its bundle, as one prize: whether every one of
     * them can be given (this user's, available or marked for giveaway, a
     * real code, not a prize yet, not on its way to another creator, not a
     * redeemed look). Locks them for the transaction it runs in.
     *
     * @return array{keys:list<array>, ok:bool, label:string}|null null when the key is not this user's
     */
    private static function prizeGroup(PDO $pdo, int $userId, int $keyId): ?array
    {
        $stmt = $pdo->prepare(
            'SELECT k.id, k.status, k.is_placeholder, k.bundle_id, k.game_id, k.game_platform_id, g.title,
                    (' . self::inPrizeSql('k') . ' OR k.transfer_item_id IS NOT NULL OR ' . Cosmetics::redeemedSql('k') . ') AS taken
               FROM game_keys k JOIN games g ON g.id = k.game_id
              WHERE k.user_id = ? AND (k.id = ? OR k.bundle_id = (SELECT bundle_id FROM game_keys WHERE id = ? AND user_id = ?))
           ORDER BY k.id = ? DESC, k.content_type = \'dlc\', k.id
             FOR UPDATE OF k'
        );
        $stmt->execute([$userId, $keyId, $keyId, $userId, $keyId]);
        $keys = $stmt->fetchAll();

        if ($keys === [] || (int) $keys[0]['id'] !== $keyId) {
            return null;
        }

        $ok = true;

        foreach ($keys as $key) {
            $ok = $ok && in_array($key['status'], self::GIFTABLE, true) && !$key['taken'] && !$key['is_placeholder'];
        }

        return ['keys' => $keys, 'ok' => $ok, 'label' => count($keys) > 1 ? KeyBundles::label(null, $keys) : (string) $keys[0]['title']];
    }

    /** Records a bundle's other keys as a prize's extras and marks every key of it for giveaway. */
    private static function attachExtras(PDO $pdo, int $prizeId, array $keys, int $mainKeyId): void
    {
        $extra = $pdo->prepare('INSERT INTO giveaway_prize_extras (prize_id, game_key_id) VALUES (?, ?)');
        $mark  = $pdo->prepare("UPDATE game_keys SET status = 'for_giveaway', updated_at = now() WHERE id = ? AND status = 'available'");

        foreach ($keys as $key) {
            if ((int) $key['id'] !== $mainKeyId) {
                $extra->execute([$prizeId, $key['id']]);
            }

            $mark->execute([$key['id']]);
        }
    }

    /** SQL: whether a key is or was a prize (as a prize's key or one of its extras). */
    public static function inPrizeSql(string $alias): string
    {
        return "(EXISTS (SELECT 1 FROM giveaway_prizes p WHERE p.game_key_id = {$alias}.id)
                 OR EXISTS (SELECT 1 FROM giveaway_prize_extras x WHERE x.game_key_id = {$alias}.id))";
    }

    /**
     * Puts a prize's codes into a creator's vault as new keys of theirs,
     * sealed (never shown to them; only an explicit, logged reveal shows
     * them), keeping each key's details and lineage. A prize of several
     * keys becomes a bundle named after the game. A code already in that
     * vault stops the whole claim; one that only left it (sent or given
     * away, then won back) does not.
     *
     * @param array<int, string> $extraCodes by extra id
     * @throws UserError when a code is already in the vault
     */
    private static function intoVault(PDO $pdo, int $userId, array $prize, string $code, array $extras, array $extraCodes): void
    {
        $source = $pdo->prepare('SELECT k.*, g.title FROM game_keys k JOIN games g ON g.id = k.game_id WHERE k.id = ?');
        $twin   = $pdo->prepare('SELECT 1 FROM game_keys WHERE user_id = ? AND game_platform_id IS NOT DISTINCT FROM ? AND key_hash = ?');
        $insert = $pdo->prepare(
            "INSERT INTO game_keys (user_id, game_id, key_platform_id, game_platform_id, key_code, key_hash, key_type, content_type,
                                    status, region, expires_at, received_at, lineage, origin, code_seen, received_prize_id)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, 'available', ?, ?, now(), ?, 'prize', false, ?) RETURNING id"
        );

        $parts = [[(int) $prize['game_key_id'], $code]];

        foreach ($extras as $x) {
            $parts[] = [(int) $x['game_key_id'], $extraCodes[(int) $x['extra_id']]];
        }

        $newIds = [];
        $title  = '';

        foreach ($parts as [$keyId, $plain]) {
            $source->execute([$keyId]);
            $key  = $source->fetch();
            $hash = Vault::hashCode($userId, $plain);
            KeyTransfers::forgetGone($pdo, $userId, $key['game_platform_id'] === null ? null : (int) $key['game_platform_id'], $hash);
            $twin->execute([$userId, $key['game_platform_id'], $hash]);

            if ($twin->fetchColumn() !== false) {
                throw new UserError(sprintf(__('ui.message.prize_vault_duplicate'), $key['title']));
            }

            $insert->execute([
                $userId, $key['game_id'], $key['key_platform_id'], $key['game_platform_id'],
                Vault::encryptCode($userId, $plain), $hash, $key['key_type'], $key['content_type'],
                $key['region'], $key['expires_at'], $key['lineage'], $prize['id'],
            ]);
            $newIds[] = (int) $insert->fetchColumn();
            $title  = $title !== '' ? $title : (string) $key['title'];
        }

        if (count($newIds) > 1) {
            $bundle = $pdo->prepare('INSERT INTO key_bundles (user_id, title) VALUES (?, ?) RETURNING id');
            $bundle->execute([$userId, mb_substr($title, 0, KeyBundles::TITLE_MAX)]);
            $pdo->prepare('UPDATE game_keys SET bundle_id = ? WHERE user_id = ? AND id = ANY(CAST(? AS bigint[]))')
                ->execute([(int) $bundle->fetchColumn(), $userId, '{' . implode(',', $newIds) . '}']);
        }
    }

    /**
     * Whether a prize's winner can send it to a StreamOrg vault instead of
     * seeing its code: the creator signed in on StreamOrg has the winner's
     * Twitch account connected and at least one key in their vault.
     */
    public static function vaultFor(?array $user, array $winner): bool
    {
        if ($user === null) {
            return false;
        }

        $stmt = Database::connection()->prepare(
            'SELECT 1 FROM twitch_connections c
              WHERE c.user_id = ? AND c.twitch_user_id = ?
                AND EXISTS (SELECT 1 FROM game_keys k WHERE k.user_id = c.user_id AND k.status <> \'transferred\')'
        );
        $stmt->execute([(int) $user['id'], (string) $winner['twitch_user_id']]);

        return $stmt->fetchColumn() !== false;
    }

    /**
     * A prize's extras (the rest of a bundle) with their keys.
     *
     * @return list<array>
     */
    private static function extrasOf(PDO $pdo, int $prizeId): array
    {
        $stmt = $pdo->prepare(
            'SELECT x.id AS extra_id, x.sealed_code, x.game_key_id, k.key_code, k.game_id, k.game_platform_id, k.expires_at,
                    k.content_type, g.title, gp.code AS platform_code
               FROM giveaway_prize_extras x
               JOIN game_keys k ON k.id = x.game_key_id
               JOIN games g ON g.id = k.game_id
          LEFT JOIN game_platforms gp ON gp.id = k.game_platform_id
              WHERE x.prize_id = ? ORDER BY k.content_type = \'dlc\', x.id'
        );
        $stmt->execute([$prizeId]);

        return $stmt->fetchAll();
    }

    /** Seals the extras of a prize that have no copy yet (needs the vault's code readable). */
    private static function sealExtras(PDO $pdo, array $giveaway, string $lock, int $prizeId): void
    {
        $owner = (int) $giveaway['user_id'];
        $set   = $pdo->prepare('UPDATE giveaway_prize_extras SET sealed_code = ? WHERE id = ?');

        foreach (self::extrasOf($pdo, $prizeId) as $x) {
            if ($x['sealed_code'] !== null) {
                continue;
            }

            $plain = Vault::decryptCode($owner, (string) $x['key_code']);

            if ($plain !== null && $plain !== '') {
                $set->execute([self::sealExtra($lock, (int) $giveaway['id'], $prizeId, (int) $x['game_key_id'], $plain), $x['extra_id']]);
            }
        }
    }

    /** Whether this streamer's prizes need copies before winners can claim them (a private vault). */
    public static function needsCopies(int $userId): bool
    {
        return Vault::mode($userId) === 'private';
    }

    /**
     * Makes the unclaimed prizes claimable without the vault's password:
     * copies each code into the giveaway's lock. Needs the vault open.
     *
     * @return int how many prizes were made claimable
     * @throws VaultLocked when the private vault is locked
     */
    public static function makeClaimable(int $userId, int $giveawayId): int
    {
        $giveaway = self::find($userId, $giveawayId);

        if ($giveaway === null || in_array($giveaway['status'], self::ENDED, true)) {
            throw new UserError(__('ui.message.giveaway_not_editable'));
        }

        $stmt = Database::connection()->prepare(
            'SELECT p.id, coalesce(k.key_code, c.payload) AS key_code FROM giveaway_prizes p ' . self::PRIZE_JOINS . '
              WHERE p.giveaway_id = ? AND p.claimed_at IS NULL AND p.sealed_code IS NULL'
        );
        $stmt->execute([$giveawayId]);

        $lock  = self::lock($giveaway);
        $seal  = Database::connection()->prepare('UPDATE giveaway_prizes SET sealed_code = ? WHERE id = ?');
        $count = 0;

        foreach ($stmt->fetchAll() as $prize) {
            $plain = Vault::decryptCode($userId, (string) $prize['key_code']);

            if ($plain !== null && $plain !== '') {
                $seal->execute([self::seal($lock, $giveawayId, (int) $prize['id'], $plain), $prize['id']]);
                $count++;
            }
        }

        $open = Database::connection()->prepare('SELECT id FROM giveaway_prizes WHERE giveaway_id = ? AND claimed_at IS NULL');
        $open->execute([$giveawayId]);

        foreach ($open->fetchAll(PDO::FETCH_COLUMN) as $prizeId) {
            self::sealExtras(Database::connection(), $giveaway, $lock, (int) $prizeId);
        }

        Database::connection()->prepare('UPDATE giveaways SET copies_taken_back_at = NULL WHERE id = ?')->execute([$giveawayId]);

        return $count;
    }

    /** Deletes the copies of the unclaimed prizes: they are claimable again only once made so. */
    public static function takeBack(int $userId, int $giveawayId): int
    {
        $stmt = Database::connection()->prepare(
            'UPDATE giveaway_prizes p SET sealed_code = NULL
               FROM giveaways g
              WHERE g.id = p.giveaway_id AND g.id = ? AND g.user_id = ?
                AND p.claimed_at IS NULL AND p.sealed_code IS NOT NULL'
        );
        $stmt->execute([$giveawayId, $userId]);
        $count = $stmt->rowCount();

        Database::connection()->prepare(
            'UPDATE giveaway_prize_extras x SET sealed_code = NULL
               FROM giveaway_prizes p JOIN giveaways g ON g.id = p.giveaway_id
              WHERE p.id = x.prize_id AND g.id = ? AND g.user_id = ? AND p.claimed_at IS NULL'
        )->execute([$giveawayId, $userId]);

        if ($count > 0) {
            Database::connection()->prepare('UPDATE giveaways SET copies_taken_back_at = now() WHERE id = ? AND user_id = ?')
                ->execute([$giveawayId, $userId]);
        }

        return $count;
    }

    /**
     * Where a key can be redeemed in one click, with the code filled in:
     * Steam and GOG accept it in the address; a StreamOrg look opens its
     * check page. Null for other platforms.
     */
    public static function redeemUrl(?string $platformCode, string $code): ?string
    {
        return match ($platformCode) {
            'pc_steam' => 'https://store.steampowered.com/account/registerkey?key=' . rawurlencode($code),
            'pc_gog'   => 'https://www.gog.com/redeem/' . rawurlencode($code),
            'streamorg' => url('/me/game/redeem?code=' . rawurlencode($code)),
            default    => null,
        };
    }

    /** The store name for a one-click redeem button ("Steam", "GOG"), or null. */
    public static function redeemStore(?string $platformCode): ?string
    {
        return ['pc_steam' => 'Steam', 'pc_gog' => 'GOG', 'streamorg' => 'StreamOrg'][$platformCode] ?? null;
    }

    /**
     * Concludes a giveaway: links not yet used stop working, unclaimed keys
     * return to the vault (still marked "for giveaway", ready for the next
     * one) and so do unclaimed custom prizes, their copies are deleted, and
     * the chat entries go.
     *
     * @return int how many keys returned to the vault
     */
    public static function finish(int $userId, int $giveawayId, string $status = 'finished'): int
    {
        return Database::transaction(static function (PDO $pdo) use ($userId, $giveawayId, $status): int {
            $stmt = $pdo->prepare('UPDATE giveaways SET status = ?, updated_at = now() WHERE id = ? AND user_id = ?');
            $stmt->execute([$status, $giveawayId, $userId]);

            if ($stmt->rowCount() === 0) {
                return 0;
            }

            $pdo->prepare('UPDATE giveaway_winners SET cancelled_at = now() WHERE giveaway_id = ? AND claimed_at IS NULL AND cancelled_at IS NULL')
                ->execute([$giveawayId]);

            $stmt = $pdo->prepare('DELETE FROM giveaway_prizes WHERE giveaway_id = ? AND claimed_at IS NULL RETURNING game_key_id');
            $stmt->execute([$giveawayId]);

            self::clearEntries($giveawayId);

            return count(array_filter($stmt->fetchAll(PDO::FETCH_COLUMN), static fn (mixed $id): bool => $id !== null));
        });
    }

    /** Takes an unclaimed prize out of the giveaway; the key stays in the vault. */
    public static function removePrize(int $userId, int $prizeId): bool
    {
        $stmt = Database::connection()->prepare(
            'DELETE FROM giveaway_prizes p USING giveaways g
              WHERE p.id = ? AND g.id = p.giveaway_id AND g.user_id = ? AND p.claimed_at IS NULL'
        );
        $stmt->execute([$prizeId, $userId]);

        return $stmt->rowCount() > 0;
    }

    /** Re-seals a prize's copy, if it has one, after its code was edited in the vault. */
    public static function refreshKey(int $userId, int $keyId, string $plain): void
    {
        $stmt = Database::connection()->prepare(
            'SELECT p.id AS prize_id, g.* FROM giveaway_prizes p JOIN giveaways g ON g.id = p.giveaway_id
              WHERE p.game_key_id = ? AND g.user_id = ? AND p.claimed_at IS NULL AND p.sealed_code IS NOT NULL'
        );
        $stmt->execute([$keyId, $userId]);
        $row = $stmt->fetch();

        if ($row !== false) {
            $prizeId = (int) $row['prize_id'];

            Database::connection()->prepare('UPDATE giveaway_prizes SET sealed_code = ? WHERE id = ?')
                ->execute([self::seal(self::lock($row), (int) $row['id'], $prizeId, $plain), $prizeId]);
        }

        $stmt = Database::connection()->prepare(
            'SELECT x.id AS extra_id, p.id AS prize_id, g.* FROM giveaway_prize_extras x
               JOIN giveaway_prizes p ON p.id = x.prize_id JOIN giveaways g ON g.id = p.giveaway_id
              WHERE x.game_key_id = ? AND g.user_id = ? AND p.claimed_at IS NULL AND x.sealed_code IS NOT NULL'
        );
        $stmt->execute([$keyId, $userId]);
        $row = $stmt->fetch();

        if ($row !== false) {
            Database::connection()->prepare('UPDATE giveaway_prize_extras SET sealed_code = ? WHERE id = ?')
                ->execute([self::sealExtra(self::lock($row), (int) $row['id'], (int) $row['prize_id'], $keyId, $plain), $row['extra_id']]);
        }
    }

    /** Re-seals the copy of a custom prize waiting in a giveaway, if it has one, after its text was edited. */
    public static function refreshCustom(int $userId, int $customId, string $plain): void
    {
        $stmt = Database::connection()->prepare(
            'SELECT p.id AS prize_id, g.* FROM giveaway_prizes p JOIN giveaways g ON g.id = p.giveaway_id
              WHERE p.custom_prize_id = ? AND g.user_id = ? AND p.claimed_at IS NULL AND p.sealed_code IS NOT NULL'
        );
        $stmt->execute([$customId, $userId]);
        $row = $stmt->fetch();

        if ($row !== false) {
            Database::connection()->prepare('UPDATE giveaway_prizes SET sealed_code = ? WHERE id = ?')
                ->execute([self::seal(self::lock($row), (int) $row['id'], (int) $row['prize_id'], $plain), $row['prize_id']]);
        }
    }

    /** The open giveaway prize a vault key belongs to, if any: its giveaway's name. */
    public static function prizeOf(int $userId, int $keyId): ?string
    {
        $stmt = Database::connection()->prepare(
            'SELECT g.title FROM giveaway_prizes p JOIN giveaways g ON g.id = p.giveaway_id
              WHERE (p.game_key_id = ? OR p.id IN (SELECT prize_id FROM giveaway_prize_extras WHERE game_key_id = ?))
                AND g.user_id = ? AND p.claimed_at IS NULL'
        );
        $stmt->execute([$keyId, $keyId, $userId]);

        return $stmt->fetchColumn() ?: null;
    }

    /**
     * Records a winner and returns the claim token (to build the link). The
     * account is the one picked in the search (its Twitch id, looked up again
     * so the name is current), or else the one with this login.
     *
     * @throws UserError when the account does not exist, or the prize is not available
     */
    public static function addWinner(int $userId, int $giveawayId, string $login, string $method, ?int $prizeId = null, ?string $twitchId = null): string
    {
        $giveaway = self::find($userId, $giveawayId);

        if ($giveaway === null || $giveaway['status'] === 'cancelled') {
            throw new UserError(__('ui.message.giveaway_not_editable'));
        }

        $account = self::account($login, $twitchId);

        return self::recordWinner($giveaway, $account['ref'], $account['login'], $account['name'], $method, $prizeId);
    }

    /**
     * Draws a random entrant who has not won this giveaway yet.
     *
     * @return array{login:string, token:string}
     */
    public static function draw(int $userId, int $giveawayId, ?int $prizeId = null): array
    {
        $giveaway = self::find($userId, $giveawayId);

        if ($giveaway === null || $giveaway['status'] === 'cancelled') {
            throw new UserError(__('ui.message.giveaway_not_editable'));
        }

        $stmt = Database::connection()->prepare(
            'SELECT e.twitch_user_id, e.twitch_login, e.display_name FROM giveaway_entries e
              WHERE e.giveaway_id = ?
                AND NOT EXISTS (SELECT 1 FROM giveaway_winners w
                                 WHERE w.giveaway_id = e.giveaway_id AND w.twitch_user_id = e.twitch_user_id
                                   AND w.cancelled_at IS NULL)
           ORDER BY e.twitch_user_id'
        );
        $stmt->execute([$giveawayId]);
        $entries = $stmt->fetchAll();

        if ($entries === []) {
            throw new UserError(__('ui.message.giveaway_no_entries'));
        }

        $pick = $entries[random_int(0, count($entries) - 1)];
        $token = self::recordWinner($giveaway, $pick['twitch_user_id'], $pick['twitch_login'], $pick['display_name'], 'draw', $prizeId, false, count($entries));

        Database::connection()->prepare('UPDATE giveaways SET drawn_at = now() WHERE id = ?')->execute([$giveawayId]);

        return ['login' => (string) $pick['twitch_login'], 'token' => $token];
    }

    /**
     * Records a winner a game drew (GameDraws), with the Twitch account
     * already looked up; inside the caller's transaction. With $again, a
     * past winner of the giveaway may win once more (another prize). With
     * $prizeId, in a giveaway with a prize set per winner, that prize is
     * theirs (it must still be free) instead of the next in order.
     *
     * @param array{ref:string, login:string, name:string} $account
     */
    public static function addDrawnWinner(array $giveaway, array $account, bool $again = false, ?int $prizeId = null, ?int $entrants = null): string
    {
        return self::recordWinner($giveaway, $account['ref'], $account['login'], $account['name'], 'draw', $prizeId, $again, $entrants);
    }

    /**
     * Puts a giveaway's prizes in the order given (prize ids, as dragged
     * on the giveaway page): the order a giveaway with a prize set per
     * winner gives them in. Prizes left out keep their order after them.
     *
     * @param list<int> $prizeIds
     */
    public static function orderPrizes(int $userId, int $giveawayId, array $prizeIds): bool
    {
        if (self::find($userId, $giveawayId) === null) {
            return false;
        }

        return Database::transaction(static function (PDO $pdo) use ($giveawayId, $prizeIds): bool {
            $stmt = $pdo->prepare('SELECT id FROM giveaway_prizes WHERE giveaway_id = ? ORDER BY position, id FOR UPDATE');
            $stmt->execute([$giveawayId]);
            $current = array_map('intval', $stmt->fetchAll(PDO::FETCH_COLUMN));
            $given   = array_values(array_intersect(array_unique(array_map('intval', $prizeIds)), $current));
            $order   = array_merge($given, array_values(array_diff($current, $given)));
            $set     = $pdo->prepare('UPDATE giveaway_prizes SET position = ? WHERE id = ?');

            foreach ($order as $i => $id) {
                $set->execute([$i + 1, $id]);
            }

            return true;
        });
    }

    /** Withdraws a winner whose prize was not claimed; an assigned prize is freed. */
    public static function cancelWinner(int $userId, int $winnerId): bool
    {
        return Database::transaction(static function (PDO $pdo) use ($winnerId, $userId): bool {
            $stmt = $pdo->prepare(
                'UPDATE giveaway_winners w SET cancelled_at = now()
                   FROM giveaways g
                  WHERE w.id = ? AND g.id = w.giveaway_id AND g.user_id = ?
                    AND w.claimed_at IS NULL AND w.cancelled_at IS NULL'
            );
            $stmt->execute([$winnerId, $userId]);

            if ($stmt->rowCount() === 0) {
                return false;
            }

            $pdo->prepare('UPDATE giveaway_prizes SET winner_id = NULL WHERE winner_id = ? AND claimed_at IS NULL')->execute([$winnerId]);

            $direct = $pdo->prepare('SELECT g.id FROM giveaway_winners w JOIN giveaways g ON g.id = w.giveaway_id WHERE w.id = ? AND g.is_direct');
            $direct->execute([$winnerId]);

            if (($giftId = $direct->fetchColumn()) !== false) {
                self::finish($userId, (int) $giftId, 'cancelled');
            }

            return true;
        });
    }

    /**
     * Gives one vault key straight to one Twitch account, without a
     * giveaway: a hidden giveaway with that key assigned to them. With a
     * private vault the vault must be open, so the key is copied for them
     * at once (nobody would come back to make it claimable).
     *
     * @return array{giveaway_id:int, winner_id:int, token:string, login:string}
     * @throws UserError when the key cannot be given or the account does not exist
     * @throws VaultLocked when the private vault is locked
     */
    public static function giveDirect(int $userId, int $keyId, string $login, ?string $twitchId, int $claimDays = 30): array
    {
        if (Cosmetics::keyIsSpent($keyId)) {
            throw new UserError(__('ui.cosmetics.key_spent'));
        }

        $pdo   = Database::connection();
        $group = self::prizeGroup($pdo, $userId, $keyId);

        if ($group === null || !$group['ok']) {
            throw new UserError(__('ui.message.gift_key_unavailable'));
        }

        $key = $group['keys'][0];

        if (self::needsCopies($userId) && !Vault::isUnlocked($userId)) {
            throw new VaultLocked();
        }

        $account = self::account($login, $twitchId);
        $claimDays = max(1, min(365, $claimDays));

        $gift = Database::transaction(static function (PDO $pdo) use ($userId, $keyId, $group, $claimDays, $account): array {
            $stmt = $pdo->prepare(
                "INSERT INTO giveaways (user_id, title, status, winner_mode, entry_method, claim_days, is_direct)
                 VALUES (?, ?, 'open', 'assigned', 'manual', ?, true) RETURNING *"
            );
            $stmt->execute([$userId, mb_substr($group['label'], 0, 200), $claimDays]);
            $giveaway = $stmt->fetch();

            $prize = $pdo->prepare('INSERT INTO giveaway_prizes (giveaway_id, game_key_id) VALUES (?, ?) RETURNING id');
            $prize->execute([$giveaway['id'], $keyId]);
            self::attachExtras($pdo, (int) $prize->fetchColumn(), $group['keys'], $keyId);

            $token  = self::recordWinner($giveaway, $account['ref'], $account['login'], $account['name'], 'manual', null);
            $winner = $pdo->prepare('SELECT id FROM giveaway_winners WHERE giveaway_id = ? ORDER BY id DESC LIMIT 1');
            $winner->execute([$giveaway['id']]);

            return ['giveaway_id' => (int) $giveaway['id'], 'winner_id' => (int) $winner->fetchColumn(), 'token' => $token];
        });

        return $gift + ['login' => $account['login']];
    }

    /**
     * A custom prize straight to one person, as giveDirect does for a key:
     * a hidden giveaway with only that prize and its winner. Only a prize
     * free now (not a template, not given, in no giveaway) can go.
     *
     * @return array{giveaway_id:int, winner_id:int, token:string, login:string}
     */
    public static function giveCustom(int $userId, int $customId, string $login, ?string $twitchId, int $claimDays = 30): array
    {
        if (self::needsCopies($userId) && !Vault::isUnlocked($userId)) {
            throw new VaultLocked();
        }

        $account   = self::account($login, $twitchId);
        $claimDays = max(1, min(365, $claimDays));

        $gift = Database::transaction(static function (PDO $pdo) use ($userId, $customId, $claimDays, $account): array {
            $stmt = $pdo->prepare(
                'SELECT c.title FROM custom_prizes c
                  WHERE c.id = ? AND c.user_id = ? AND NOT c.is_template AND c.given_at IS NULL
                    AND NOT EXISTS (SELECT 1 FROM giveaway_prizes p WHERE p.custom_prize_id = c.id)
                    FOR UPDATE'
            );
            $stmt->execute([$customId, $userId]);
            $title = $stmt->fetchColumn();

            if ($title === false) {
                throw new UserError(__('ui.message.gift_key_unavailable'));
            }

            $stmt = $pdo->prepare(
                "INSERT INTO giveaways (user_id, title, status, winner_mode, entry_method, claim_days, is_direct)
                 VALUES (?, ?, 'open', 'assigned', 'manual', ?, true) RETURNING *"
            );
            $stmt->execute([$userId, mb_substr((string) $title, 0, 200), $claimDays]);
            $giveaway = $stmt->fetch();

            $pdo->prepare('INSERT INTO giveaway_prizes (giveaway_id, custom_prize_id) VALUES (?, ?)')->execute([$giveaway['id'], $customId]);

            $token  = self::recordWinner($giveaway, $account['ref'], $account['login'], $account['name'], 'manual', null);
            $winner = $pdo->prepare('SELECT id FROM giveaway_winners WHERE giveaway_id = ? ORDER BY id DESC LIMIT 1');
            $winner->execute([$giveaway['id']]);

            return ['giveaway_id' => (int) $giveaway['id'], 'winner_id' => (int) $winner->fetchColumn(), 'token' => $token];
        });

        return $gift + ['login' => $account['login']];
    }

    /**
     * Every key given or promised by this streamer, newest first: one row
     * per winner (of a giveaway or a direct gift), with their key when it
     * is decided, when the link was made and when the key was taken. A
     * custom prize's answer comes still sealed, with the giveaway's lock
     * (see answerOf); the caller opens it and drops the lock.
     *
     * @return list<array<string, mixed>>
     */
    public static function given(int $userId): array
    {
        $stmt = Database::connection()->prepare(
            'SELECT w.id AS winner_id, w.twitch_user_id, w.twitch_login, w.display_name, w.method, w.created_at AS sent_at,
                    w.claimed_at, w.expires_at, w.cancelled_at, w.removed_at, w.claim_token, w.claim_token_hash,
                    gw.id AS giveaway_id, gw.title AS giveaway_title, gw.is_direct, gw.winner_mode,
                    CASE WHEN k.id IS NULL THEN 0 ELSE 1 + (SELECT count(*) FROM giveaway_prize_extras x WHERE x.prize_id = p.id) END AS keys,
                    CASE WHEN c.id IS NULL THEN 0 ELSE 1 END AS custom, p.id AS prize_id, p.answer, p.answered_at, gw.lock_key, ' . self::CUSTOM_COLUMNS . ',
                    k.id AS key_id, coalesce((g.title || coalesce((SELECT \' + \' || count(*) FROM giveaway_prize_extras x WHERE x.prize_id = p.id HAVING count(*) > 0), \'\')), c.title) AS game_title, gp.code AS platform_code, kp.code AS key_site,
                    art.path AS art_path, art.updated_at AS art_version
               FROM giveaway_winners w
               JOIN giveaways gw ON gw.id = w.giveaway_id
          LEFT JOIN giveaway_prizes p ON p.winner_id = w.id
          LEFT JOIN game_keys k ON k.id = p.game_key_id
          LEFT JOIN games g ON g.id = k.game_id
          LEFT JOIN custom_prizes c ON c.id = p.custom_prize_id
          LEFT JOIN game_platforms gp ON gp.id = k.game_platform_id
          LEFT JOIN key_platforms kp ON kp.id = k.key_platform_id
          ' . GameImages::artJoin('k.game_id') . '
              WHERE gw.user_id = ?
           ORDER BY w.created_at DESC, w.id DESC'
        );
        $stmt->execute([$userId]);

        return $stmt->fetchAll();
    }

    /**
     * Keys that can be given or added to a giveaway: "for giveaway" first,
     * then available, each by game.
     *
     * @return list<array<string, mixed>>
     */
    public static function giftableKeys(int $userId): array
    {
        $stmt = Database::connection()->prepare(
            "SELECT k.id, k.status, k.key_type, k.game_id, g.title, gp.code AS platform_code, k.expires_at
               FROM game_keys k
               JOIN games g ON g.id = k.game_id
          LEFT JOIN game_platforms gp ON gp.id = k.game_platform_id
              WHERE k.user_id = ? AND k.status IN ('for_giveaway', 'available') AND NOT k.is_placeholder
                AND NOT " . Cosmetics::redeemedSql('k') . "
                AND k.transfer_item_id IS NULL
                AND NOT " . self::inPrizeSql('k') . "
           ORDER BY k.status = 'for_giveaway' DESC, g.title, k.id"
        );
        $stmt->execute([$userId]);

        return $stmt->fetchAll();
    }

    /**
     * The Twitch account a winner is: the one picked in a search (by id,
     * looked up again so the name is current), or the one with this login.
     *
     * @return array{ref:string, login:string, name:string}
     * @throws UserError when there is no such account
     */
    private static function account(string $login, ?string $twitchId): array
    {
        $login = strtolower(ltrim(trim($login), '@'));

        if ($twitchId !== null && ctype_digit($twitchId)) {
            $account = Twitch::user($twitchId);
        } elseif (preg_match('/^[a-z0-9_]{3,25}$/', $login)) {
            $account = Twitch::user($login, true);
        } else {
            throw new UserError(__('ui.message.winner_bad_login'));
        }

        if ($account === null) {
            throw new UserError(sprintf(__('ui.message.winner_not_found'), $login !== '' ? $login : '#' . $twitchId));
        }

        return $account;
    }

    /** Gives an unclaimed winner a fresh claim window. */
    public static function extendWinner(int $userId, int $winnerId): bool
    {
        $stmt = Database::connection()->prepare(
            'UPDATE giveaway_winners w SET expires_at = now() + make_interval(days => g.claim_days)
               FROM giveaways g
              WHERE w.id = ? AND g.id = w.giveaway_id AND g.user_id = ?
                AND w.claimed_at IS NULL AND w.cancelled_at IS NULL'
        );
        $stmt->execute([$winnerId, $userId]);

        return $stmt->rowCount() > 0;
    }

    /**
     * The claim link of a winner, for the streamer to copy again: on the
     * domain that speaks the streamer's language (streamorg.com.br for a
     * Portuguese streamer), as their audience most likely does.
     */
    public static function claimUrl(string $token, ?string $locale = null): string
    {
        return public_base_url($locale) . url('/claim') . '?t=' . rawurlencode($token);
    }

    /**
     * The public prize page of a giveaway (by its public_code), on the
     * domain of the streamer's language; with an empty code, the address
     * the code is appended to.
     */
    public static function publicUrl(string $code, ?string $locale = null): string
    {
        return public_base_url($locale) . url('/giveaway') . ($code === '' ? '' : '?g=' . rawurlencode($code));
    }

    /**
     * What the public prize page shows: the giveaway (never a direct gift,
     * a cancelled one, or a surprise before it opens), its streamer, and
     * each prize — the game (with its description, release date,
     * developer, and the other games of a bundle), and who won it — never a
     * code, in the streamer's order (the prizes still in play first); and
     * the games' art by game: backdrop (the hero, else the
     * header), logo, box (the portrait) and wide (the header).
     *
     * @return array{giveaway:array, prizes:list<array>, art:array<int, array<string, string>>}|null
     */
    public static function publicView(string $code): ?array
    {
        if (!preg_match('/^[a-f0-9]{6,32}$/', $code)) {
            return null;
        }

        $pdo  = Database::connection();
        $stmt = $pdo->prepare(
            "SELECT g.id, g.user_id, g.title, g.status, g.starts_at, g.ends_at, g.rules_note, g.keyword, g.entry_method,
                    g.is_surprise, " . KeyTransfers::handleSql('u') . " AS streamer_name, u.username AS streamer_username,
                    u.avatar_path, u.avatar_updated_at, u.locale AS streamer_locale, t.twitch_login
               FROM giveaways g
               JOIN users u ON u.id = g.user_id AND u.is_active
          LEFT JOIN twitch_connections t ON t.user_id = g.user_id
              WHERE g.public_code = ? AND NOT g.is_direct AND g.status <> 'cancelled'
                AND NOT (g.is_surprise AND g.status = 'planned')"
        );
        $stmt->execute([$code]);
        $giveaway = $stmt->fetch();

        if ($giveaway === false) {
            return null;
        }

        $stmt = $pdo->prepare(
            "SELECT p.id, k.game_id, coalesce((g.title || coalesce((SELECT ' + ' || count(*) FROM giveaway_prize_extras x WHERE x.prize_id = p.id HAVING count(*) > 0), '')), c.title) AS game_title, gp.code AS platform_code, p.claimed_at,
                    coalesce(g.title, c.title) AS base_title, coalesce(g.description, c.description) AS description, g.release_date, d.name AS developer,
                    c.id AS custom_id, c.kind AS custom_kind, c.icon AS custom_icon, c.image_path AS custom_image, c.image_updated_at AS custom_image_at,
                    CASE WHEN w.id IS NULL OR w.removed_at IS NOT NULL THEN NULL
                         ELSE coalesce(nullif(w.display_name, ''), w.twitch_login) END AS winner_name
               FROM giveaway_prizes p
          LEFT JOIN game_keys k            ON k.id = p.game_key_id
          LEFT JOIN games g                ON g.id = k.game_id
          LEFT JOIN custom_prizes c        ON c.id = p.custom_prize_id
          LEFT JOIN developers d           ON d.id = g.developer_id
          LEFT JOIN game_platforms gp      ON gp.id = k.game_platform_id
          LEFT JOIN giveaway_winners w     ON w.id = p.winner_id AND w.cancelled_at IS NULL
              WHERE p.giveaway_id = ?
           ORDER BY (w.id IS NOT NULL), p.position, p.id"
        );
        $stmt->execute([$giveaway['id']]);
        $prizes = $stmt->fetchAll();

        $extras = [];

        if ($prizes !== []) {
            $more = $pdo->prepare(
                'SELECT x.prize_id, g.id AS game_id, g.title FROM giveaway_prize_extras x
                   JOIN game_keys k ON k.id = x.game_key_id JOIN games g ON g.id = k.game_id
                  WHERE x.prize_id = ANY(CAST(? AS bigint[])) ORDER BY x.id'
            );
            $more->execute(['{' . implode(',', array_map(static fn (array $p): int => (int) $p['id'], $prizes)) . '}']);

            foreach ($more->fetchAll() as $row) {
                $extras[(int) $row['prize_id']][] = ['game_id' => (int) $row['game_id'], 'title' => (string) $row['title']];
            }
        }

        $gameIds = [];

        foreach ($prizes as $i => $prize) {
            $prizes[$i]['extras'] = $extras[(int) $prize['id']] ?? [];

            if ($prize['game_id'] !== null) {
                $gameIds[] = (int) $prize['game_id'];
            }

            foreach ($prizes[$i]['extras'] as $extra) {
                $gameIds[] = $extra['game_id'];
            }
        }

        $art = [];

        foreach (['backdrop' => ['hero', 'header', 'capsule'], 'logo' => ['logo'], 'box' => ['portrait'], 'wide' => ['header', 'capsule', 'hero']] as $use => $kinds) {
            foreach (GameImages::artFor($pdo, $gameIds, $kinds) as $gameId => $row) {
                $art[$gameId][$use] = GameImages::publicUrl($row['path'], $row['updated_at']);
            }
        }

        return ['giveaway' => $giveaway, 'prizes' => $prizes, 'art' => $art];
    }

    /**
     * The chat announcement of a giveaway, in the streamer's words (their
     * giveaway command's "announce" message): its name, how to enter when
     * it takes entries by chat now, and the prize page.
     */
    public static function announcement(array $giveaway): string
    {
        $userId = (int) $giveaway['user_id'];
        $locale = ChatBot::localeOf($userId);
        $entry  = '';

        if ($giveaway['status'] === 'open' && $giveaway['entry_method'] === 'chat' && !empty($giveaway['keyword'])) {
            $join  = ChatBot::joinCommand($userId, (string) $giveaway['keyword']);
            $entry = $join === null ? '' : ChatBot::render(ChatBot::message($userId, 'giveaway', 'entry'), ['command' => $join]);
        }

        return ChatBot::render(ChatBot::message($userId, 'giveaway', 'announce'), [
            'giveaway' => $giveaway['title'],
            'entry'    => $entry,
            'link'     => self::publicUrl((string) $giveaway['public_code'], $locale),
        ]);
    }

    /**
     * Has the chat bot post new winners' claim links in the streamer's
     * chat, tagging each winner (the giveaway built-in's "winner"
     * message), when the giveaway asks for it. Several winners share a
     * message up to Twitch's 500 characters, so a whole draw fits in the
     * bot's queue. A link opens only for its winner's Twitch account, so
     * posting it in chat gives nobody else the prize.
     *
     * @param list<string> $tokens the new winners' claim tokens
     * @return ?bool null when nothing was to be posted (switched off, an
     *               empty message, no winners), else whether the bot took it
     */
    public static function postWinnerLinks(array $giveaway, array $tokens): ?bool
    {
        $userId   = (int) $giveaway['user_id'];
        $template = ChatBot::message($userId, 'giveaway', 'winner');

        if (empty($giveaway['post_winner_link']) || $giveaway['is_direct'] || trim($template) === '' || $tokens === []) {
            return null;
        }

        $locale = ChatBot::localeOf($userId);
        $find   = Database::connection()->prepare('SELECT twitch_login FROM giveaway_winners WHERE claim_token_hash = ? AND giveaway_id = ?');
        $lines  = [];

        foreach ($tokens as $token) {
            $find->execute([hash('sha256', $token), $giveaway['id']]);
            $login = $find->fetchColumn();

            if (is_string($login) && $login !== '') {
                $lines[] = ChatBot::render($template, ['user' => $login, 'giveaway' => $giveaway['title'], 'link' => self::claimUrl($token, $locale)]);
            }
        }

        $messages = [];

        foreach ($lines as $line) {
            $last = array_key_last($messages);

            if ($last !== null && mb_strlen($messages[$last] . ' ' . $line) <= self::CHAT_MAX) {
                $messages[$last] .= ' ' . $line;
            } else {
                $messages[] = $line;
            }
        }

        try {
            foreach ($messages as $message) {
                ChatBot::post($userId, $message);
            }
        } catch (UserError) {
            return false;
        }

        return $messages === [] ? null : true;
    }

    /** Decrypts the stored copy of a winner's claim token. */
    public static function tokenOf(array $winner): ?string
    {
        return isset($winner['claim_token']) ? Crypto::decrypt($winner['claim_token']) : null;
    }

    /**
     * The claim behind a token, with what the claim page shows.
     *
     * @return array{winner:array, giveaway:array, prizes:list<array>}|null
     */
    public static function claimByToken(string $token): ?array
    {
        if ($token === '' || strlen($token) > 100) {
            return null;
        }

        $pdo  = Database::connection();
        $stmt = $pdo->prepare('SELECT * FROM giveaway_winners WHERE claim_token_hash = ?');
        $stmt->execute([hash('sha256', $token)]);
        $winner = $stmt->fetch();

        if ($winner === false) {
            return null;
        }

        $stmt = $pdo->prepare(
            'SELECT g.*, ' . KeyTransfers::handleSql('u') . ' AS streamer_name, u.username AS streamer_username, u.avatar_path, u.avatar_updated_at
               FROM giveaways g JOIN users u ON u.id = g.user_id WHERE g.id = ?'
        );
        $stmt->execute([$winner['giveaway_id']]);
        $giveaway = $stmt->fetch();

        return [
            'winner'   => $winner,
            'giveaway' => $giveaway,
            'prizes'   => self::claimablePrizes($giveaway, $winner),
        ];
    }

    /**
     * Prizes this winner may take: in "pick" mode every unclaimed one, in
     * "assigned" mode only the one set aside for them.
     *
     * @return list<array>
     */
    public static function claimablePrizes(array $giveaway, array $winner): array
    {
        $sql = 'SELECT p.id, coalesce((g.title || coalesce((SELECT \' + \' || count(*) FROM giveaway_prize_extras x WHERE x.prize_id = p.id HAVING count(*) > 0), \'\')), c.title) AS title, g.id AS game_id, gp.code AS platform_code, k.expires_at, k.content_type,
                       (p.sealed_code IS NOT NULL) AS ready, ' . self::CUSTOM_COLUMNS . '
                  FROM giveaway_prizes p
             ' . self::PRIZE_JOINS . '
             LEFT JOIN game_platforms gp ON gp.id = k.game_platform_id
                 WHERE p.giveaway_id = ? AND p.claimed_at IS NULL';

        $sql .= $giveaway['winner_mode'] === 'assigned' ? ' AND p.winner_id = ?' : ' AND p.winner_id IS NULL';
        $sql .= ' ORDER BY coalesce(g.title, c.title), p.id';

        $stmt = Database::connection()->prepare($sql);
        $stmt->execute($giveaway['winner_mode'] === 'assigned' ? [$giveaway['id'], $winner['id']] : [$giveaway['id']]);

        return $stmt->fetchAll();
    }

    /**
     * Claims a prize for the signed-in viewer and returns the key code — or
     * null when the key is still locked away (a private vault whose prizes
     * are not open): the prize is then reserved for this winner, and the
     * code is revealed by claiming again once the streamer opens the keys.
     *
     * The prize is the one already set aside for the winner (assigned, or
     * picked earlier) or, in "winner picks" mode, the chosen one. Every
     * check runs again inside the transaction, with the rows locked, so
     * two winners can never take the same key.
     *
     * With $vaultUserId (a winner who is also that StreamOrg creator, their
     * vault open), the codes go into that vault as new, sealed keys
     * instead, and the prize keeps no copy: nobody is shown them, and the
     * return value is "" rather than the code.
     *
     * @throws UserError with the reason it cannot be claimed
     */
    public static function claim(string $token, array $viewer, ?int $prizeId, ?int $vaultUserId = null): ?string
    {
        return Database::transaction(static function (PDO $pdo) use ($token, $viewer, $prizeId, $vaultUserId): ?string {
            $stmt = $pdo->prepare('SELECT * FROM giveaway_winners WHERE claim_token_hash = ? FOR UPDATE');
            $stmt->execute([hash('sha256', $token)]);
            $winner = $stmt->fetch();

            if ($winner === false) {
                throw new UserError(__('ui.message.claim_not_found'));
            }

            self::assertClaimable($winner, $viewer);

            $stmt = $pdo->prepare('SELECT * FROM giveaways WHERE id = ?');
            $stmt->execute([$winner['giveaway_id']]);
            $giveaway = $stmt->fetch();

            $base = 'SELECT p.*, coalesce(k.user_id, c.user_id) AS user_id, k.game_id, k.game_platform_id, coalesce(k.key_code, c.payload) AS key_code
                       FROM giveaway_prizes p ' . self::PRIZE_JOINS . '
                      WHERE p.giveaway_id = ? AND p.claimed_at IS NULL';

            $stmt = $pdo->prepare($base . ' AND p.winner_id = ? LIMIT 1 FOR UPDATE OF p');
            $stmt->execute([$giveaway['id'], $winner['id']]);
            $prize = $stmt->fetch();

            if ($prize === false && $giveaway['winner_mode'] === 'pick' && $prizeId !== null) {
                $stmt = $pdo->prepare($base . ' AND p.winner_id IS NULL AND p.id = ? LIMIT 1 FOR UPDATE OF p');
                $stmt->execute([$giveaway['id'], $prizeId]);
                $prize = $stmt->fetch();

                if ($prize === false) {
                    $exists = $pdo->prepare('SELECT 1 FROM giveaway_prizes WHERE id = ? AND giveaway_id = ?');
                    $exists->execute([$prizeId, $giveaway['id']]);

                    throw new UserError(__($exists->fetchColumn() ? 'ui.message.claim_taken' : 'ui.message.claim_prize_gone'));
                }
            }

            if ($prize === false) {
                throw new UserError(__('ui.message.claim_prize_gone'));
            }

            $custom = $prize['custom_prize_id'] !== null;

            if ($custom && $vaultUserId !== null) {
                throw new UserError(__('ui.custom_prize.not_to_vault'));
            }

            $lock   = self::lock($giveaway);
            $code   = self::codeOf($giveaway, $lock, $prize);
            $extras = self::extrasOf($pdo, (int) $prize['id']);
            $extraCodes = [];

            foreach ($extras as $x) {
                $extraCode = self::extraCodeOf($giveaway, $lock, (int) $prize['id'], $x);

                if ($extraCode === null) {
                    $code = null;
                    break;
                }

                $extraCodes[(int) $x['extra_id']] = $extraCode;
            }

            if ($code === null) {
                if (!self::needsCopies((int) $giveaway['user_id'])) {
                    throw new UserError(__('ui.message.claim_unreadable'));
                }

                $pdo->prepare('UPDATE giveaway_prizes SET winner_id = ?, updated_at = now() WHERE id = ?')
                    ->execute([$winner['id'], $prize['id']]);

                return null;
            }

            foreach ($custom ? [] : [$prize, ...$extras] as $part) {
                $embargo = self::embargoOf((int) $giveaway['user_id'], (int) $part['game_id'], (int) $part['game_platform_id']);

                if ($embargo !== null) {
                    throw new UserError(sprintf(__('ui.message.claim_embargo'), fmt_datetime($embargo)));
                }
            }

            if ($vaultUserId !== null) {
                self::intoVault($pdo, $vaultUserId, $prize, $code, $extras, $extraCodes);

                $pdo->prepare('UPDATE giveaway_prizes SET winner_id = ?, claimed_at = now(), sent_to_vault_at = now(), updated_at = now(), sealed_code = NULL WHERE id = ?')
                    ->execute([$winner['id'], $prize['id']]);
                $pdo->prepare('UPDATE giveaway_prize_extras SET sealed_code = NULL WHERE prize_id = ?')->execute([$prize['id']]);
                $pdo->prepare('UPDATE giveaway_winners SET claimed_at = now(), viewer_id = ? WHERE id = ?')->execute([$viewer['id'], $winner['id']]);
                $pdo->prepare("UPDATE game_keys SET status = 'given_away', updated_at = now() WHERE id = ANY(CAST(? AS bigint[]))")
                    ->execute(['{' . implode(',', [(int) $prize['game_key_id'], ...array_map(static fn (array $x): int => (int) $x['game_key_id'], $extras)]) . '}']);

                if (!empty($giveaway['is_direct'])) {
                    $pdo->prepare("UPDATE giveaways SET status = 'finished', updated_at = now() WHERE id = ?")->execute([$giveaway['id']]);
                }

                return '';
            }

            $pdo->prepare('UPDATE giveaway_prizes SET winner_id = ?, claimed_at = now(), updated_at = now(), sealed_code = ? WHERE id = ?')
                ->execute([$winner['id'], $prize['sealed_code'] ?? self::seal($lock, (int) $giveaway['id'], (int) $prize['id'], $code), $prize['id']]);
            $pdo->prepare('UPDATE giveaway_winners SET claimed_at = now(), viewer_id = ? WHERE id = ?')
                ->execute([$viewer['id'], $winner['id']]);

            if ($custom) {
                $pdo->prepare('UPDATE custom_prizes SET given_at = now(), updated_at = now() WHERE id = ?')->execute([$prize['custom_prize_id']]);

                if (!empty($giveaway['is_direct'])) {
                    $pdo->prepare("UPDATE giveaways SET status = 'finished', updated_at = now() WHERE id = ?")->execute([$giveaway['id']]);
                }

                return $code;
            }

            $pdo->prepare("UPDATE game_keys SET status = 'given_away', updated_at = now() WHERE id = ?")
                ->execute([$prize['game_key_id']]);
            KeyTransfers::logClaim((int) $prize['game_key_id'], (string) ($viewer['twitch_login'] ?? $winner['twitch_login']));

            $keepExtra = $pdo->prepare('UPDATE giveaway_prize_extras SET sealed_code = ? WHERE id = ?');
            $giveExtra = $pdo->prepare("UPDATE game_keys SET status = 'given_away', updated_at = now() WHERE id = ?");

            foreach ($extras as $x) {
                $keepExtra->execute([$x['sealed_code'] ?? self::sealExtra($lock, (int) $giveaway['id'], (int) $prize['id'], (int) $x['game_key_id'], $extraCodes[(int) $x['extra_id']]), $x['extra_id']]);
                $giveExtra->execute([$x['game_key_id']]);
                KeyTransfers::logClaim((int) $x['game_key_id'], (string) ($viewer['twitch_login'] ?? $winner['twitch_login']));
            }

            if (!empty($giveaway['is_direct'])) {
                $pdo->prepare("UPDATE giveaways SET status = 'finished', updated_at = now() WHERE id = ?")->execute([$giveaway['id']]);
            }

            return $code;
        });
    }

    /**
     * The prize set aside for a winner and not claimed yet (assigned, or
     * picked while the keys were locked), with whether it can be revealed.
     *
     * @return array{id:int, title:string, game_id:int, platform_code:?string, ready:bool}|null
     */
    public static function reservedPrize(array $giveaway, array $winner): ?array
    {
        $stmt = Database::connection()->prepare(
            'SELECT p.id, coalesce((g.title || coalesce((SELECT \' + \' || count(*) FROM giveaway_prize_extras x WHERE x.prize_id = p.id HAVING count(*) > 0), \'\')), c.title) AS title, g.id AS game_id, gp.code AS platform_code, (p.sealed_code IS NOT NULL) AS has_copy,
                    ' . self::CUSTOM_COLUMNS . '
               FROM giveaway_prizes p
          ' . self::PRIZE_JOINS . '
          LEFT JOIN game_platforms gp ON gp.id = k.game_platform_id
              WHERE p.winner_id = ? AND p.claimed_at IS NULL'
        );
        $stmt->execute([$winner['id']]);
        $row = $stmt->fetch();

        if ($row === false) {
            return null;
        }

        $row['ready'] = $row['has_copy'] || !self::needsCopies((int) $giveaway['user_id']);
        unset($row['has_copy']);

        return $row;
    }

    /**
     * What the streamer should know about winners and locked keys: winners
     * still waiting, and how many of them hold a key that is locked away.
     *
     * @return array{waiting:int, locked:int}
     */
    public static function waitingWinners(int $giveawayId): array
    {
        $stmt = Database::connection()->prepare(
            'SELECT count(*) AS waiting,
                    count(*) FILTER (WHERE EXISTS (SELECT 1 FROM giveaway_prizes p
                                                    WHERE p.giveaway_id = w.giveaway_id AND p.claimed_at IS NULL
                                                      AND p.sealed_code IS NULL)) AS locked
               FROM giveaway_winners w
              WHERE w.giveaway_id = ? AND w.claimed_at IS NULL AND w.cancelled_at IS NULL AND w.expires_at > now()'
        );
        $stmt->execute([$giveawayId]);
        $row = $stmt->fetch();

        return ['waiting' => (int) $row['waiting'], 'locked' => (int) $row['locked']];
    }

    /**
     * Keys a viewer has claimed, with their codes, newest first.
     *
     * @return list<array>
     */
    public static function prizesOf(array $viewer): array
    {
        $stmt = Database::connection()->prepare(
            'SELECT p.id AS prize_id, p.game_key_id AS key_id, p.sealed_code, p.claimed_at, p.sent_to_vault_at, p.answer, p.answered_at, w.claim_token, g.*,
                    coalesce((gv.title || coalesce((SELECT \' + \' || count(*) FROM giveaway_prize_extras x WHERE x.prize_id = p.id HAVING count(*) > 0), \'\')), c.title) AS game_title,
                    coalesce(gv.title, c.title) AS key_title, gv.id AS game_id, ' . self::CUSTOM_COLUMNS . ',
                    gp.code AS platform_code, k.expires_at AS redeem_by,
                    ' . KeyTransfers::handleSql('u') . ' AS streamer_name, u.username AS streamer_username, u.channel_handle
               FROM giveaway_winners w
               JOIN giveaway_prizes p ON p.winner_id = w.id AND p.claimed_at IS NOT NULL
               JOIN giveaways g ON g.id = w.giveaway_id
               JOIN users u ON u.id = g.user_id
          LEFT JOIN game_keys k ON k.id = p.game_key_id
          LEFT JOIN games gv ON gv.id = k.game_id
          LEFT JOIN custom_prizes c ON c.id = p.custom_prize_id
          LEFT JOIN game_platforms gp ON gp.id = k.game_platform_id
              WHERE w.twitch_user_id = ? AND w.removed_at IS NULL
           ORDER BY p.claimed_at DESC'
        );
        $stmt->execute([$viewer['twitch_user_id']]);

        return array_map(static function (array $row): array {
            $lock          = self::lock($row);
            $row['code']   = $row['sealed_code'] === null ? null : self::open($lock, (int) $row['id'], (int) $row['prize_id'], (string) $row['sealed_code']);
            $row['extras'] = self::claimedExtras($lock, (int) $row['id'], (int) $row['prize_id']);
            $row['answer'] = $row['answer'] === null ? null : self::openAnswer($lock, (int) $row['id'], (int) $row['prize_id'], (string) $row['answer']);
            $row['token']  = self::tokenOf($row);
            unset($row['sealed_code'], $row['lock_key'], $row['claim_token']);

            return $row;
        }, $stmt->fetchAll());
    }

    /**
     * The prize a winner claimed, with its code, for their claim page.
     *
     * @return array{id:int, title:string, game_id:int, platform_code:?string, expires_at:?string, code:?string}|null
     */
    public static function claimedPrize(array $winner): ?array
    {
        $stmt = Database::connection()->prepare(
            'SELECT p.id, p.sealed_code, p.sent_to_vault_at, p.answer, p.answered_at, gv.id AS giveaway_id, gv.lock_key,
                    coalesce((g.title || coalesce((SELECT \' + \' || count(*) FROM giveaway_prize_extras x WHERE x.prize_id = p.id HAVING count(*) > 0), \'\')), c.title) AS title, coalesce(g.title, c.title) AS key_title, g.id AS game_id, gp.code AS platform_code, k.expires_at,
                    ' . self::CUSTOM_COLUMNS . '
               FROM giveaway_prizes p
               JOIN giveaways gv ON gv.id = p.giveaway_id
          ' . self::PRIZE_JOINS . '
          LEFT JOIN game_platforms gp ON gp.id = k.game_platform_id
              WHERE p.winner_id = ? AND p.claimed_at IS NOT NULL'
        );
        $stmt->execute([$winner['id']]);
        $row = $stmt->fetch();

        if ($row === false) {
            return null;
        }

        $lock = self::lock(['id' => $row['giveaway_id'], 'lock_key' => $row['lock_key']]);
        $row['code']   = $row['sealed_code'] === null ? null : self::open($lock, (int) $row['giveaway_id'], (int) $row['id'], (string) $row['sealed_code']);
        $row['extras'] = self::claimedExtras($lock, (int) $row['giveaway_id'], (int) $row['id']);
        $row['answer'] = $row['answer'] === null ? null : self::openAnswer($lock, (int) $row['giveaway_id'], (int) $row['id'], (string) $row['answer']);
        unset($row['sealed_code'], $row['lock_key']);

        return $row;
    }

    /**
     * A claimed prize's extras, each with its code from its kept copy.
     *
     * @return list<array{key_id:int, game_id:int, title:string, platform_code:?string, content_type:string, expires_at:?string, code:?string}>
     */
    private static function claimedExtras(string $lock, int $giveawayId, int $prizeId): array
    {
        return array_map(static fn (array $x): array => [
            'key_id'        => (int) $x['game_key_id'],
            'game_id'       => (int) $x['game_id'],
            'title'         => (string) $x['title'],
            'platform_code' => $x['platform_code'],
            'content_type'  => (string) $x['content_type'],
            'expires_at'    => $x['expires_at'],
            'code'          => $x['sealed_code'] === null ? null : self::openExtra($lock, $giveawayId, $prizeId, (int) $x['game_key_id'], (string) $x['sealed_code']),
        ], self::extrasOf(Database::connection(), $prizeId));
    }

    /**
     * Prize links waiting for this viewer: unclaimed, not cancelled, not
     * expired; with the games of the prize when it is already decided (none
     * while the winner still picks it).
     *
     * @return list<array{id:int, title:string, streamer:string, expires_at:string, token:?string, platform_code:?string, games:list<array{game_id:int, title:string}>}>
     */
    public static function pendingFor(array $viewer): array
    {
        $stmt = Database::connection()->prepare(
            'SELECT w.id, w.claim_token, w.expires_at, g.title, g.is_direct, ' . KeyTransfers::handleSql('u') . ' AS streamer,
                    pr.platform_code, pr.games
               FROM giveaway_winners w
               JOIN giveaways g ON g.id = w.giveaway_id
               JOIN users u ON u.id = g.user_id
          LEFT JOIN LATERAL (
                    SELECT gp.code AS platform_code,
                           json_build_array(json_build_object(\'game_id\', k.game_id, \'title\', coalesce(gm.title, c.title),
                                                              \'custom_icon\', c.icon, \'custom_image\', c.image_path, \'custom_image_at\', c.image_updated_at,
                                                              \'custom\', c.id IS NOT NULL))::jsonb
                           || coalesce((SELECT jsonb_agg(jsonb_build_object(\'game_id\', k2.game_id, \'title\', g2.title) ORDER BY x.id)
                                          FROM giveaway_prize_extras x JOIN game_keys k2 ON k2.id = x.game_key_id JOIN games g2 ON g2.id = k2.game_id
                                         WHERE x.prize_id = p.id), \'[]\'::jsonb) AS games
                      FROM giveaway_prizes p
                 LEFT JOIN game_keys k ON k.id = p.game_key_id
                 LEFT JOIN games gm ON gm.id = k.game_id
                 LEFT JOIN custom_prizes c ON c.id = p.custom_prize_id
                 LEFT JOIN game_platforms gp ON gp.id = k.game_platform_id
                     WHERE p.winner_id = w.id
                     LIMIT 1
                    ) pr ON true
              WHERE w.twitch_user_id = ? AND w.claimed_at IS NULL AND w.cancelled_at IS NULL AND w.expires_at > now()
           ORDER BY w.expires_at'
        );
        $stmt->execute([$viewer['twitch_user_id']]);

        return array_map(static fn (array $w): array => ['games' => $w['games'] === null ? [] : json_decode((string) $w['games'], true), 'token' => self::tokenOf($w)] + $w, $stmt->fetchAll());
    }

    /**
     * Keeps a winner's answer to their custom prize's question, sealed with
     * the giveaway's lock; they may change it later. The streamer is told
     * (never with the answer: notifications and e-mails keep plain text).
     * Works after the claim link expired, never once the prize was removed.
     *
     * @return array{giveaway_id:int, user_id:int, title:string, giveaway:string, is_direct:bool, login:string} what the notification needs
     * @throws UserError when it is empty, too long, or not this viewer's question
     */
    public static function answer(string $token, array $viewer, string $text): array
    {
        $text = trim((string) preg_replace('/[^\P{C}\n]/u', '', str_replace("\r\n", "\n", $text)));

        if ($text === '' || mb_strlen($text) > self::ANSWER_MAX) {
            throw new UserError(sprintf(__('ui.custom_prize.answer_invalid'), self::ANSWER_MAX));
        }

        return Database::transaction(static function (PDO $pdo) use ($token, $viewer, $text): array {
            $stmt = $pdo->prepare('SELECT * FROM giveaway_winners WHERE claim_token_hash = ? FOR UPDATE');
            $stmt->execute([hash('sha256', $token)]);
            $winner = $stmt->fetch();

            if ($winner === false || $winner['removed_at'] !== null || $winner['claimed_at'] === null) {
                throw new UserError(__('ui.message.claim_not_found'));
            }

            if ((string) $winner['twitch_user_id'] !== (string) $viewer['twitch_user_id']) {
                throw new UserError(__('ui.message.claim_not_yours'));
            }

            $stmt = $pdo->prepare(
                "SELECT p.id AS prize_id, p.answered_at AS prize_answered_at, c.title AS prize_title, g.* FROM giveaway_prizes p
                   JOIN custom_prizes c ON c.id = p.custom_prize_id AND c.kind = 'answer'
                   JOIN giveaways g ON g.id = p.giveaway_id
                  WHERE p.winner_id = ? AND p.claimed_at IS NOT NULL FOR UPDATE OF p"
            );
            $stmt->execute([$winner['id']]);
            $prize = $stmt->fetch();

            if ($prize === false) {
                throw new UserError(__('ui.message.claim_not_found'));
            }

            if ($prize['prize_answered_at'] !== null) {
                throw new UserError(__('ui.message.answer_locked'));
            }

            $pdo->prepare('UPDATE giveaway_prizes SET answer = ?, answered_at = now(), updated_at = now() WHERE id = ?')
                ->execute([self::sealAnswer(self::lock($prize), (int) $prize['id'], (int) $prize['prize_id'], $text), $prize['prize_id']]);

            return [
                'giveaway_id' => (int) $prize['id'],
                'user_id'     => (int) $prize['user_id'],
                'title'       => (string) $prize['prize_title'],
                'giveaway'    => (string) $prize['title'],
                'is_direct'   => (bool) $prize['is_direct'],
                'login'       => (string) $winner['twitch_login'],
            ];
        });
    }

    /** A sealed answer opened, for the streamer's pages (the giveaway's lock needed). */
    public static function answerOf(array $giveaway, int $prizeId, ?string $sealed): ?string
    {
        return $sealed === null ? null : self::openAnswer(self::lock($giveaway), (int) $giveaway['id'], $prizeId, $sealed);
    }

    /** Deletes the entries of a finished giveaway: they are not kept after the draw. */
    public static function clearEntries(int $giveawayId): void
    {
        Database::connection()->prepare('DELETE FROM giveaway_entries WHERE giveaway_id = ?')->execute([$giveawayId]);
    }

    /** @throws UserError */
    private static function assertClaimable(array $winner, array $viewer): void
    {
        if ($winner['cancelled_at'] !== null) {
            throw new UserError(__('ui.message.claim_cancelled'));
        }

        if ($winner['claimed_at'] !== null) {
            throw new UserError(__('ui.message.claim_done'));
        }

        if (strtotime((string) $winner['expires_at']) < time()) {
            throw new UserError(__('ui.message.claim_expired'));
        }

        if ((string) $winner['twitch_user_id'] !== (string) $viewer['twitch_user_id']) {
            throw new UserError(__('ui.message.claim_not_yours'));
        }
    }

    private static function recordWinner(array $giveaway, ?string $twitchId, string $login, ?string $name, string $method, ?int $prizeId, bool $again = false, ?int $entrants = null): string
    {
        if (!in_array($method, ['draw', 'external', 'manual'], true)) {
            $method = 'manual';
        }

        return Database::transaction(static function (PDO $pdo) use ($giveaway, $twitchId, $login, $name, $method, $prizeId, $again, $entrants): string {
            $dupe = $pdo->prepare('SELECT 1 FROM giveaway_winners WHERE giveaway_id = ? AND twitch_user_id = ? AND cancelled_at IS NULL');
            $dupe->execute([$giveaway['id'], $twitchId]);

            if (!$again && $dupe->fetchColumn()) {
                throw new UserError(sprintf(__('ui.message.winner_already'), $login));
            }

            $token = rtrim(strtr(base64_encode(random_bytes(24)), '+/', '-_'), '=');

            $stmt = $pdo->prepare(
                'INSERT INTO giveaway_winners (giveaway_id, twitch_user_id, twitch_login, display_name, method,
                                               claim_token_hash, claim_token, expires_at, entrants)
                 VALUES (?, ?, ?, ?, ?, ?, ?, now() + make_interval(days => ?), ?) RETURNING id'
            );
            $stmt->execute([$giveaway['id'], $twitchId, $login, $name, $method, hash('sha256', $token), Crypto::encrypt($token), (int) $giveaway['claim_days'], $entrants]);
            $winnerId = (int) $stmt->fetchColumn();

            if ($giveaway['winner_mode'] === 'assigned') {
                $assign = $pdo->prepare(
                    'UPDATE giveaway_prizes SET winner_id = ?
                      WHERE id = (SELECT id FROM giveaway_prizes
                                   WHERE giveaway_id = ? AND winner_id IS NULL AND claimed_at IS NULL'
                    . ($prizeId !== null ? ' AND id = ?' : '') . '
                                ORDER BY position, id LIMIT 1 FOR UPDATE)'
                );
                $assign->execute($prizeId !== null ? [$winnerId, $giveaway['id'], $prizeId] : [$winnerId, $giveaway['id']]);

                if ($assign->rowCount() === 0) {
                    throw new UserError(__('ui.message.giveaway_no_prizes_left'));
                }

                self::prepareAssigned($giveaway, $winnerId);
            }

            return $token;
        });
    }

    /**
     * With a private vault, an assigned prize is copied for its winner right
     * away when the vault is open — the streamer is there, setting the winner
     * — so only that one key leaves the vault. Otherwise "make claimable"
     * does it later.
     */
    private static function prepareAssigned(array $giveaway, int $winnerId): void
    {
        $userId = (int) $giveaway['user_id'];

        if (!self::needsCopies($userId) || !Vault::isUnlocked($userId)) {
            return;
        }

        $stmt = Database::connection()->prepare(
            'SELECT p.id, coalesce(k.key_code, c.payload) AS key_code FROM giveaway_prizes p ' . self::PRIZE_JOINS . '
              WHERE p.winner_id = ? AND p.sealed_code IS NULL'
        );
        $stmt->execute([$winnerId]);
        $prize = $stmt->fetch();

        if ($prize === false) {
            return;
        }

        $plain = Vault::decryptCode($userId, (string) $prize['key_code']);

        if ($plain !== null && $plain !== '') {
            Database::connection()->prepare('UPDATE giveaway_prizes SET sealed_code = ? WHERE id = ?')
                ->execute([self::seal(self::lock($giveaway), (int) $giveaway['id'], (int) $prize['id'], $plain), $prize['id']]);
        }

        self::sealExtras(Database::connection(), $giveaway, self::lock($giveaway), (int) $prize['id']);
    }

    /**
     * A prize's code: from its copy when it has one, otherwise straight from
     * a recoverable vault. Null when neither is possible (a private vault
     * whose prizes were not made claimable).
     */
    private static function codeOf(array $giveaway, string $lock, array $prize): ?string
    {
        if (!empty($prize['sealed_code'])) {
            return self::open($lock, (int) $giveaway['id'], (int) $prize['id'], (string) $prize['sealed_code']);
        }

        $owner = (int) $giveaway['user_id'];

        if (self::needsCopies($owner)) {
            return null;
        }

        return Vault::decryptCode($owner, (string) $prize['key_code']);
    }

    /** An extra's code: from its copy, else from a recoverable vault; null when neither works. */
    private static function extraCodeOf(array $giveaway, string $lock, int $prizeId, array $extra): ?string
    {
        if (!empty($extra['sealed_code'])) {
            return self::openExtra($lock, (int) $giveaway['id'], $prizeId, (int) $extra['game_key_id'], (string) $extra['sealed_code']);
        }

        $owner = (int) $giveaway['user_id'];

        if (self::needsCopies($owner)) {
            return null;
        }

        $plain = Vault::decryptCode($owner, (string) $extra['key_code']);

        return $plain === '' ? null : $plain;
    }

    /** The latest active embargo of the streamer on a game for a platform, if any. */
    private static function embargoOf(int $userId, int $gameId, int $platformId): ?string
    {
        $stmt = Database::connection()->prepare(
            'SELECT max(lifts_at) FROM game_embargoes
              WHERE user_id = ? AND game_id = ? AND lifts_at > now()
                AND (game_platform_id IS NULL OR game_platform_id = ?)'
        );
        $stmt->execute([$userId, $gameId, $platformId]);

        return $stmt->fetchColumn() ?: null;
    }

    /** The giveaway's lock key, created on first use. */
    private static function lock(array $giveaway): string
    {
        if (!empty($giveaway['lock_key'])) {
            $key = base64_decode((string) Crypto::decrypt($giveaway['lock_key']), true);

            if (is_string($key) && strlen($key) === 32) {
                return $key;
            }

            throw new RuntimeException('Giveaway lock is unreadable.');
        }

        $key  = random_bytes(32);
        $stmt = Database::connection()->prepare('UPDATE giveaways SET lock_key = ? WHERE id = ? AND lock_key IS NULL');
        $stmt->execute([Crypto::encrypt(base64_encode($key)), $giveaway['id']]);

        if ($stmt->rowCount() === 0) {
            $stmt = Database::connection()->prepare('SELECT * FROM giveaways WHERE id = ?');
            $stmt->execute([$giveaway['id']]);

            return self::lock($stmt->fetch());
        }

        return $key;
    }

    private static function seal(string $lock, int $giveawayId, int $prizeId, string $plain): string
    {
        $iv  = random_bytes(12);
        $tag = '';
        $cipher = openssl_encrypt($plain, self::CIPHER, $lock, OPENSSL_RAW_DATA, $iv, $tag, "giveaway:{$giveawayId}:prize:{$prizeId}");

        if ($cipher === false) {
            throw new RuntimeException('Sealing failed.');
        }

        return base64_encode($iv . $tag . $cipher);
    }

    /** Seals one extra of a prize, bound to the giveaway, the prize and the key. */
    private static function sealExtra(string $lock, int $giveawayId, int $prizeId, int $keyId, string $plain): string
    {
        $iv     = random_bytes(12);
        $tag    = '';
        $cipher = openssl_encrypt($plain, self::CIPHER, $lock, OPENSSL_RAW_DATA, $iv, $tag, "giveaway:{$giveawayId}:prize:{$prizeId}:key:{$keyId}");

        if ($cipher === false) {
            throw new RuntimeException('Sealing failed.');
        }

        return base64_encode($iv . $tag . $cipher);
    }

    private static function openExtra(string $lock, int $giveawayId, int $prizeId, int $keyId, string $sealed): ?string
    {
        $raw = base64_decode($sealed, true);

        if ($raw === false || strlen($raw) < 29) {
            return null;
        }

        $plain = openssl_decrypt(substr($raw, 28), self::CIPHER, $lock, OPENSSL_RAW_DATA, substr($raw, 0, 12), substr($raw, 12, 16), "giveaway:{$giveawayId}:prize:{$prizeId}:key:{$keyId}");

        return $plain === false ? null : $plain;
    }

    /** Seals a winner's answer, bound to the giveaway and the prize. */
    private static function sealAnswer(string $lock, int $giveawayId, int $prizeId, string $plain): string
    {
        $iv     = random_bytes(12);
        $tag    = '';
        $cipher = openssl_encrypt($plain, self::CIPHER, $lock, OPENSSL_RAW_DATA, $iv, $tag, "giveaway:{$giveawayId}:prize:{$prizeId}:answer");

        if ($cipher === false) {
            throw new RuntimeException('Sealing failed.');
        }

        return base64_encode($iv . $tag . $cipher);
    }

    private static function openAnswer(string $lock, int $giveawayId, int $prizeId, string $sealed): ?string
    {
        $raw = base64_decode($sealed, true);

        if ($raw === false || strlen($raw) < 29) {
            return null;
        }

        $plain = openssl_decrypt(substr($raw, 28), self::CIPHER, $lock, OPENSSL_RAW_DATA, substr($raw, 0, 12), substr($raw, 12, 16), "giveaway:{$giveawayId}:prize:{$prizeId}:answer");

        return $plain === false ? null : $plain;
    }

    private static function open(string $lock, int $giveawayId, int $prizeId, string $sealed): ?string
    {
        $raw = base64_decode($sealed, true);

        if ($raw === false || strlen($raw) < 29) {
            return null;
        }

        $plain = openssl_decrypt(substr($raw, 28), self::CIPHER, $lock, OPENSSL_RAW_DATA, substr($raw, 0, 12), substr($raw, 12, 16), "giveaway:{$giveawayId}:prize:{$prizeId}");

        return $plain === false ? null : $plain;
    }
}
