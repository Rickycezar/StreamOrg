<?php
declare(strict_types=1);

/**
 * The keys vault.
 *
 * Key codes are never included in the list response. The listing carries
 * only metadata; the code itself is fetched one row at a time through
 * reveal(), which re-checks ownership on every call.
 *
 * Keys received from another creator (KeyTransfers) are sealed until
 * their owner reveals one explicitly: the global reveal never returns
 * them, a reveal asks for confirmation and is logged, and only their
 * status can change. A key on its way to another creator is locked, and
 * one that was handed over ("transferred") has no code any more.
 */
final class KeysController
{
    /** Public so other screens offering a key status use this list, not their own. */
    public const STATUSES = ['available', 'reserved', 'for_giveaway', 'used', 'given_away', 'expired', 'revoked'];

    /** What a key is for (lang key_type.<code>): an ordinary copy, a pre-release copy (stored as review), a demo or a playtest. */
    public const KEY_TYPES = ['common', 'review', 'demo', 'playtest'];

    /** The statuses the list can show: the ones above, and a key handed over to another creator. */
    public const LIST_STATUSES = [...self::STATUSES, 'transferred'];

    /** Statuses that put a key in front of an audience. */
    private const GIVEAWAY_STATUSES = ['for_giveaway', 'given_away'];

    /**
     * Blocks putting an embargoed game's key into a giveaway.
     *
     * The client confirms first, but the check lives here too: a warning
     * that can be skipped by posting directly is not a guard. confirm=1
     * records that the choice was made deliberately.
     *
     * @return array{game:string, embargo:string}|null null when nothing to warn about
     */
    private static function embargoBlock(PDO $pdo, int $keyId, string $status, ?int $gameId = null, ?int $platformId = null): ?array
    {
        if (!in_array($status, self::GIVEAWAY_STATUSES, true) || !empty($_POST['confirm'])) {
            return null;
        }

        if ($gameId === null || $platformId === null) {
            $stmt = $pdo->prepare('SELECT game_id, game_platform_id FROM game_keys WHERE id = ? AND user_id = ?');
            $stmt->execute([$keyId, Auth::id()]);
            $key = $stmt->fetch();

            if ($key === false) {
                return null;
            }

            $gameId     ??= (int) $key['game_id'];
            $platformId ??= (int) $key['game_platform_id'];
        }

        return self::embargoFor($pdo, $gameId, $platformId);
    }

    /**
     * A key waiting as a prize in a giveaway keeps the "for giveaway"
     * status until it is claimed or taken out of the giveaway.
     */
    private static function guardGiveawayPrize(int $keyId, string $status): void
    {
        if ($status === 'for_giveaway') {
            return;
        }

        $giveaway = Giveaways::prizeOf((int) Auth::id(), $keyId);

        if ($giveaway !== null) {
            json_response(['ok' => false, 'error' => sprintf(__('ui.message.key_in_giveaway'), $giveaway)], 409);
        }
    }

    /**
     * Stops changes to a key on its way to another creator or already
     * handed over; returns the key's origin otherwise.
     */
    private static function guardLocked(int $keyId): string
    {
        $stmt = Database::connection()->prepare('SELECT status, transfer_item_id, origin FROM game_keys WHERE id = ? AND user_id = ?');
        $stmt->execute([$keyId, Auth::id()]);
        $key = $stmt->fetch();

        if ($key === false) {
            json_response(['ok' => false, 'error' => __('ui.message.not_found')], 404);
        }

        if ($key['status'] === 'transferred') {
            json_response(['ok' => false, 'error' => __('ui.message.key_transferred')], 409);
        }

        if ($key['transfer_item_id'] !== null) {
            json_response(['ok' => false, 'error' => __('ui.message.key_in_transfer')], 409);
        }

        if (Cosmetics::keyIsSpent($keyId)) {
            json_response(['ok' => false, 'error' => __('ui.cosmetics.key_spent')], 409);
        }

        return (string) $key['origin'];
    }

    /**
     * A bundle moves as one: the status set on one of its keys is set on
     * the others (those not on their way to another creator nor handed
     * over).
     */
    private static function statusToBundle(PDO $pdo, int $keyId, string $status): void
    {
        $pdo->prepare(
            "UPDATE game_keys o SET status = ?, updated_at = now()
               FROM game_keys k
              WHERE k.id = ? AND k.user_id = ? AND k.bundle_id IS NOT NULL AND o.bundle_id = k.bundle_id AND o.id <> k.id
                AND o.status <> 'transferred' AND o.transfer_item_id IS NULL AND o.status IS DISTINCT FROM ?
                AND NOT " . Cosmetics::redeemedSql('o')
        )->execute([$status, $keyId, Auth::id(), $status]);
    }

    /**
     * The binding embargo for a game on a redemption platform: the latest
     * one that either names that platform or names none at all.
     *
     * @return array{game:string, embargo:string}|null
     */
    private static function embargoFor(PDO $pdo, int $gameId, int $platformId): ?array
    {
        $stmt = $pdo->prepare(
            'SELECT e.lifts_at AS embargo_until, g.title
               FROM games g
               JOIN game_embargoes e ON e.game_id = g.id AND e.user_id = ?
              WHERE g.id = ?
                AND e.lifts_at > now()
                AND (e.game_platform_id IS NULL OR e.game_platform_id = ?)
           ORDER BY e.lifts_at DESC
              LIMIT 1'
        );
        $stmt->execute([Auth::id(), $gameId, $platformId]);
        $row = $stmt->fetch();

        return $row === false
            ? null
            : ['game' => $row['title'], 'embargo' => fmt_datetime($row['embargo_until'])];
    }

    /** Emits the 409 that asks the client to confirm. */
    private static function embargoConfirmResponse(array $block): never
    {
        json_response([
            'ok'      => false,
            'confirm' => true,
            'title'   => __('ui.message.embargo_giveaway_title'),
            'error'   => sprintf(__('ui.message.embargo_giveaway'), $block['game'], $block['embargo']),
        ], 409);
    }

    /**
     * Stops a request that has to read or write codes while the user's
     * private vault is locked. The keys page offers the unlock form.
     */
    private static function requireVault(bool $json): void
    {
        if (Vault::isUnlocked((int) Auth::id())) {
            return;
        }

        if ($json) {
            json_response(['ok' => false, 'locked' => true, 'error' => __('ui.message.vault_locked')], 423);
        }

        flash('error', __('ui.message.vault_locked'));
        redirect('/keys');
    }

    /** The vault's filters, kept between visits (the query string as it was last asked). */
    private const SEARCH_KEY = 'vault_search';

    /**
     * The vault opens on the last search, or on the available keys the
     * first time: a bare /keys goes there. "Clear" asks for everything
     * (?all=1), and that is remembered too.
     */
    private static function rememberSearch(): void
    {
        $asked = array_intersect_key($_GET, array_flip(['status', 'key_type', 'content_type', 'platform', 'source', 'q', 'all', 'kind']));

        if ($asked === []) {
            $last = $_SESSION[self::SEARCH_KEY] ?? null;
            redirect('/keys?' . (is_string($last) && $last !== '' ? $last : http_build_query(['status' => ['available']])));
        }

        $_SESSION[self::SEARCH_KEY] = http_build_query($asked);
    }

    /**
     * The key list's query, without filters or ordering. Shared by the list
     * and by the on-demand edit form, so both see a key the same way. With
     * each key's giveaway or gift and its winner, when it has one.
     * Deliberately no k.key_code in the select list.
     */
    private static function listSql(): string
    {
        return "SELECT k.id, k.key_type, k.content_type, k.status, k.region,
                       k.received_at, k.expires_at, k.notes, k.created_at,
                       emb.lifts_at AS embargo_until,
                       (emb.lifts_at IS NOT NULL AND emb.lifts_at > now()) AS under_embargo,
                       k.game_id, g.title AS game_title, g.release_date,
                       (g.store_delisted_at IS NOT NULL AND g.source_provider = 'steam' AND gp.code = 'pc_steam') AS delisted,
                       gp.code AS game_platform_code, gp.family AS game_platform_family,
                       kp.code AS key_platform_code,
                       (k.key_type IN ('review', 'playtest') AND g.release_date IS NOT NULL
                        AND g.release_date > CURRENT_DATE) AS playable_early,
                       k.is_placeholder, k.origin, k.code_seen, k.transfer_item_id, k.bundle_id, k.cosmetic_code_id, gift.prize_id,
                       (SELECT coalesce(b.title, '') || '|' || count(*) FROM key_bundles b JOIN game_keys bk ON bk.bundle_id = b.id
                         WHERE b.id = k.bundle_id GROUP BY b.title) AS bundle_info, gift.giveaway_title, gift.is_direct,
                       coalesce((SELECT coalesce((SELECT " . KeyTransfers::handleSql('fu') . " FROM users fu WHERE fu.id = t.from_user_id), t.from_handle)
                          FROM key_transfer_items i JOIN key_transfers t ON t.id = i.transfer_id WHERE i.id = k.received_item_id),
                         (SELECT " . KeyTransfers::handleSql('pu') . " FROM giveaway_prizes pp JOIN giveaways pg ON pg.id = pp.giveaway_id JOIN users pu ON pu.id = pg.user_id
                           WHERE pp.id = k.received_prize_id)) AS received_from,
                       (SELECT coalesce((SELECT " . KeyTransfers::handleSql('tu') . " FROM users tu WHERE tu.id = t.to_user_id), t.to_handle)
                          FROM key_transfer_items i JOIN key_transfers t ON t.id = i.transfer_id WHERE i.id = k.transfer_item_id) AS sending_to,
                       (SELECT coalesce((SELECT " . KeyTransfers::handleSql('tu') . " FROM users tu WHERE tu.id = t.to_user_id), t.to_handle)
                          FROM key_transfer_items i JOIN key_transfers t ON t.id = i.transfer_id
                         WHERE i.from_key_id = k.id AND i.outcome = 'moved' ORDER BY i.id DESC LIMIT 1) AS transferred_to,
                       gift.winner_name, gift.winner_login, gift.winner_claimed_at,
                       cover.path AS cover_path, cover.updated_at AS cover_version
                  FROM game_keys k
                  JOIN games g            ON g.id  = k.game_id
                  JOIN game_platforms gp  ON gp.id = k.game_platform_id
                  JOIN key_platforms kp   ON kp.id = k.key_platform_id
             LEFT JOIN LATERAL (
                     SELECT e.lifts_at FROM game_embargoes e
                      WHERE e.game_id = k.game_id AND e.user_id = k.user_id
                        AND (e.game_platform_id IS NULL OR e.game_platform_id = k.game_platform_id)
                   ORDER BY e.lifts_at DESC LIMIT 1
                 ) emb ON true
             LEFT JOIN LATERAL (
                     SELECT p.id AS prize_id, gv.title AS giveaway_title, gv.is_direct,
                            coalesce(nullif(w.display_name, ''), w.twitch_login) AS winner_name, w.twitch_login AS winner_login,
                            w.claimed_at AS winner_claimed_at
                       FROM giveaway_prizes p
                       JOIN giveaways gv ON gv.id = p.giveaway_id
                  LEFT JOIN giveaway_winners w ON w.id = p.winner_id AND w.cancelled_at IS NULL
                      WHERE p.game_key_id = k.id OR p.id IN (SELECT x.prize_id FROM giveaway_prize_extras x WHERE x.game_key_id = k.id)
                   ORDER BY p.id DESC LIMIT 1
                 ) gift ON true
             LEFT JOIN LATERAL (
                     SELECT i.path, i.updated_at FROM game_images i
                      WHERE i.game_id = k.game_id AND i.kind IN ('header', 'capsule')
                   ORDER BY i.kind = 'header' DESC LIMIT 1
                 ) cover ON true
                 WHERE k.user_id = :user_id";
    }

    public static function index(): void
    {
        Auth::requireLogin();
        self::rememberSearch();
        KeyTransfers::expireStale();

        $pdo    = Database::connection();
        $userId = Auth::id();

        $filters = [
            'status'       => filter_values('status', self::LIST_STATUSES),
            'key_type'     => filter_values('key_type', self::KEY_TYPES),
            'content_type' => filter_values('content_type', ['game', 'dlc']),
            'platform'     => filter_values('platform'),
            'source'       => filter_values('source'),
            'q'            => trim((string) ($_GET['q'] ?? '')),
        ];

        if (($_GET['kind'] ?? '') === 'custom') {
            CustomPrizesController::index();

            return;
        }

        $looks = ($_GET['kind'] ?? '') === 'looks';
        $sql   = self::listSql() . ($looks ? ' AND k.cosmetic_code_id IS NOT NULL' : ' AND k.cosmetic_code_id IS NULL');

        $params = ['user_id' => $userId];

        foreach (['status' => 'k.status', 'key_type' => 'k.key_type', 'content_type' => 'k.content_type', 'platform' => 'gp.code', 'source' => 'kp.code'] as $name => $column) {
            if ($filters[$name] !== []) {
                $sql .= " AND {$column} = ANY(CAST(:{$name} AS text[]))";
                $params[$name] = pg_text_array($filters[$name]);
            }
        }

        if ($filters['q'] !== '') {
            $sql .= ' AND g.title ILIKE :q';
            $params['q'] = '%' . $filters['q'] . '%';
        }

        $sql .= ' ORDER BY g.title, gp.code';

        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        $keys = $stmt->fetchAll();

        $stmt = $pdo->prepare('SELECT status, count(*) AS total FROM game_keys WHERE user_id = ? AND (cosmetic_code_id IS NOT NULL) = ? GROUP BY status');
        $stmt->execute([$userId, $looks ? 'true' : 'false']);
        $counts = array_column($stmt->fetchAll(), 'total', 'status');

        $kinds = self::kinds((int) $userId);

        View::render('keys/index', [
            'keys'      => $keys,
            'cosmetic'  => Cosmetics::keyStates(array_map('intval', array_column(array_filter($keys, static fn (array $k): bool => $k['cosmetic_code_id'] !== null), 'id'))),
            'counts'    => $counts,
            'kind'      => $looks ? 'looks' : 'games',
            'kinds'     => $kinds,
            'filters'   => $filters,
            'statuses'  => self::STATUSES,
            'listStatuses' => array_values(array_filter(self::LIST_STATUSES, static fn (string $s): bool => $s !== 'transferred' || !empty($counts['transferred']))),
            'platforms' => $pdo->query('SELECT code, family FROM game_platforms ORDER BY sort_order')->fetchAll(),
            'sources'   => $pdo->query('SELECT code FROM key_platforms ORDER BY sort_order')->fetchAll(PDO::FETCH_COLUMN),
            'gamePlatforms' => $pdo->query('SELECT code FROM game_platforms ORDER BY sort_order')->fetchAll(PDO::FETCH_COLUMN),
            'vaultLocked' => !Vault::isUnlocked($userId),
            'giveRows'    => Twitch::isConfigured() ? KeyPicker::rows((int) $userId, 'prize') : [],
            'giveCustom'  => Twitch::isConfigured() ? CustomPrizes::available((int) $userId) : [],
            'twitchReady' => Twitch::isConfigured(),
            'transfersWaiting' => KeyTransfers::waitingFor((int) $userId),
        ], __('ui.nav.keys'));
    }

    /**
     * How many entries each vault tab holds: game keys, StreamOrg looks and
     * custom prizes.
     *
     * @return array{games:int, looks:int, custom:int}
     */
    public static function kinds(int $userId): array
    {
        $stmt = Database::connection()->prepare('SELECT count(*) FILTER (WHERE cosmetic_code_id IS NULL) AS games, count(*) FILTER (WHERE cosmetic_code_id IS NOT NULL) AS looks FROM game_keys WHERE user_id = ?');
        $stmt->execute([$userId]);

        return array_map('intval', $stmt->fetch()) + ['custom' => CustomPrizes::count($userId)];
    }

    /**
     * GET /keys/given — every key given or promised: by giveaway or as a
     * direct gift, to whom, how, when the link was made and when it was
     * taken; with Give a key and New giveaway.
     */
    public static function given(): void
    {
        Auth::requireLogin();
        $userId = (int) Auth::id();
        $locale = (string) (Auth::user()['locale'] ?? '');

        $q      = trim((string) ($_GET['q'] ?? ''));
        $view   = ($_GET['view'] ?? '') === 'people' ? 'people' : 'list';

        $rows = array_map(static function (array $row) use ($locale): array {
            $token        = Giveaways::tokenOf($row);
            $row['state'] = PrizeRemovals::stateOf($row);
            $row['link']  = $row['state'] === 'waiting' && $token !== null ? Giveaways::claimUrl($token, $locale) : null;

            try {
                $row['answer'] = $row['answer'] === null || $row['state'] !== 'claimed' ? null
                    : Giveaways::answerOf(['id' => $row['giveaway_id'], 'lock_key' => $row['lock_key']], (int) $row['prize_id'], (string) $row['answer']);
            } catch (Throwable $e) {
                ErrorLog::note('given page, answer of prize #' . $row['prize_id'] . ': ' . $e->getMessage());
                $row['answer'] = null;
            }

            unset($row['claim_token'], $row['claim_token_hash'], $row['lock_key']);

            return $row;
        }, Giveaways::given($userId));

        if ($q !== '') {
            $needle = mb_strtolower(ltrim($q, '@'));
            $rows   = array_values(array_filter($rows, static fn (array $r): bool => array_filter(
                [$r['twitch_login'], $r['display_name'], $r['game_title'], $r['giveaway_title']],
                static fn ($v): bool => $v !== null && str_contains(mb_strtolower((string) $v), $needle)
            ) !== []));
        }

        View::render('keys/given', [
            'rows'        => $rows,
            'people'      => self::givenPeople($rows),
            'q'           => $q,
            'view'        => $view,
            'giveRows'    => KeyPicker::rows($userId, 'prize'),
            'giveCustom'  => CustomPrizes::available($userId),
            'twitchReady' => Twitch::isConfigured(),
            'fresh'       => filter_input(INPUT_GET, 'new', FILTER_VALIDATE_INT) ?: null,
        ], __('ui.nav.given_keys'));
    }

    /**
     * Given keys by person: the keys each one took, as direct gifts and as
     * giveaway prizes, the custom prizes they took (counted apart, not as
     * keys), the prizes still waiting for them, and when they were last
     * given one; most keys first.
     *
     * @param list<array<string, mixed>> $rows Giveaways::given() with their state
     * @return list<array{login:string, name:string, direct:int, prizes:int, custom:int, total:int, waiting:int, last:string}>
     */
    public static function givenPeople(array $rows): array
    {
        $people = [];

        foreach ($rows as $r) {
            $id = (string) ($r['twitch_user_id'] ?: $r['twitch_login']);
            $people[$id] ??= ['login' => (string) $r['twitch_login'], 'name' => (string) ($r['display_name'] ?: $r['twitch_login']), 'direct' => 0, 'prizes' => 0, 'custom' => 0, 'total' => 0, 'waiting' => 0, 'last' => (string) $r['sent_at']];
            $keys = (int) $r['keys'];

            if ($r['state'] === 'claimed') {
                $people[$id]['custom'] += (int) ($r['custom'] ?? 0);
                $people[$id][$r['is_direct'] ? 'direct' : 'prizes'] += $keys;
                $people[$id]['total'] += $keys;
            } elseif ($r['state'] === 'waiting') {
                $people[$id]['waiting'] += max(1, $keys);
            }

            if ((string) $r['sent_at'] > $people[$id]['last']) {
                $people[$id]['last'] = (string) $r['sent_at'];
            }
        }

        $people = array_values($people);
        usort($people, static fn (array $a, array $b): int => [$b['total'], $b['waiting'], $b['last']] <=> [$a['total'], $a['waiting'], $a['last']]);

        return $people;
    }

    /** POST /keys/give — one key (or one custom prize, custom_id) straight to one Twitch account (a direct gift). */
    public static function give(): void
    {
        Auth::requireLogin();
        Csrf::verify();

        $customId = filter_input(INPUT_POST, 'custom_id', FILTER_VALIDATE_INT) ?: 0;

        if ($customId === 0 && !(filter_input(INPUT_POST, 'key_id', FILTER_VALIDATE_INT) ?: 0)) {
            flash('error', __('ui.message.gift_pick_one'));
            redirect('/keys/given');
        }
        $who      = [(string) ($_POST['login'] ?? ''), trim((string) ($_POST['twitch_id'] ?? '')) ?: null, filter_input(INPUT_POST, 'claim_days', FILTER_VALIDATE_INT) ?: 30];

        try {
            $gift = $customId > 0
                ? Giveaways::giveCustom((int) Auth::id(), $customId, ...$who)
                : Giveaways::giveDirect((int) Auth::id(), filter_input(INPUT_POST, 'key_id', FILTER_VALIDATE_INT) ?: 0, ...$who);
        } catch (VaultLocked) {
            flash('error', __('ui.message.gift_vault_locked'));
            redirect('/keys');
        } catch (UserError $e) {
            flash('error', $e->getMessage());
            redirect('/keys/given');
        }

        flash('success', sprintf(__('ui.message.gift_created'), $gift['login']));
        redirect('/keys/given?new=' . $gift['winner_id']);
    }

    /** POST /keys/given/cancel — withdraws a link not used yet; a direct gift's key is free again. */
    public static function cancelGiven(): void
    {
        Auth::requireLogin();
        Csrf::verify();

        $winnerId = filter_input(INPUT_POST, 'winner_id', FILTER_VALIDATE_INT) ?: 0;
        $direct   = Database::connection()->prepare('SELECT g.is_direct FROM giveaway_winners w JOIN giveaways g ON g.id = w.giveaway_id WHERE w.id = ?');
        $direct->execute([$winnerId]);
        $isGift = (bool) $direct->fetchColumn();

        $ok = Giveaways::cancelWinner((int) Auth::id(), $winnerId);
        flash($ok ? 'success' : 'error', __($ok ? ($isGift ? 'ui.message.gift_cancelled' : 'ui.message.winner_cancelled') : 'ui.message.not_found'));
        redirect('/keys/given');
    }

    /**
     * GET: one key's edit form, as an HTML fragment. Each row used to carry
     * its own copy of every option list, which made up most of the page;
     * now a form is only built when its Edit button is used.
     */
    public static function editForm(): void
    {
        Auth::requireLogin();

        $id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);

        $stmt = Database::connection()->prepare(self::listSql() . ' AND k.id = :id');
        $stmt->execute(['user_id' => Auth::id(), 'id' => $id ?: 0]);
        $key = $stmt->fetch();

        if ($key === false) {
            http_response_code(404);
            exit;
        }

        $pdo = Database::connection();

        echo View::partial('keys/edit_form', [
            'key'           => $key,
            'statuses'      => self::STATUSES,
            'sources'       => $pdo->query('SELECT code FROM key_platforms ORDER BY sort_order')->fetchAll(PDO::FETCH_COLUMN),
            'gamePlatforms' => $pdo->query('SELECT code FROM game_platforms ORDER BY sort_order')->fetchAll(PDO::FETCH_COLUMN),
        ]);
    }

    /**
     * AJAX: returns one key code.
     *
     * The WHERE clause carries user_id as well as id, so a guessed or
     * tampered id belonging to someone else yields nothing rather than
     * another user's key.
     */
    public static function reveal(): void
    {
        Auth::requireLogin();
        Csrf::verify(json: true);
        self::requireVault(json: true);

        $id = filter_input(INPUT_POST, 'id', FILTER_VALIDATE_INT);

        if ($id === false || $id === null) {
            json_response(['ok' => false, 'error' => __('ui.message.not_found')], 400);
        }

        $stmt = Database::connection()->prepare(
            'SELECT key_code, status, code_seen, transfer_item_id, cosmetic_code_id FROM game_keys WHERE id = ? AND user_id = ?'
        );
        $stmt->execute([$id, Auth::id()]);
        $key = $stmt->fetch();

        if ($key === false) {
            json_response(['ok' => false, 'error' => __('ui.message.not_found')], 404);
        }

        if ($key['status'] === 'transferred') {
            json_response(['ok' => false, 'error' => __('ui.message.key_transferred')], 410);
        }

        if ($key['transfer_item_id'] !== null) {
            json_response(['ok' => false, 'error' => __('ui.message.key_in_transfer')], 409);
        }

        if ($key['cosmetic_code_id'] !== null) {
            json_response(['ok' => false, 'error' => __('ui.cosmetics.key_sealed')], 403);
        }

        if (!$key['code_seen']) {
            if (empty($_POST['confirm'])) {
                json_response(['ok' => false, 'sealed' => true, 'title' => __('ui.transfer.reveal_title'), 'error' => __('ui.transfer.reveal_warning')], 409);
            }

            $plain = KeyTransfers::revealSealed((int) Auth::id(), $id);
        } else {
            $plain = Vault::decryptCode((int) Auth::id(), (string) $key['key_code']);
        }

        if ($plain === null || $plain === '') {
            json_response(['ok' => false, 'error' => __('ui.message.key_unreadable')], 410);
        }

        json_response(['ok' => true, 'key_code' => $plain]);
    }

    /** AJAX: moves a key to another status. */
    public static function updateStatus(): void
    {
        Auth::requireLogin();
        Csrf::verify(json: true);

        $id     = filter_input(INPUT_POST, 'id', FILTER_VALIDATE_INT);
        $status = (string) ($_POST['status'] ?? '');

        if ($id === false || $id === null || !in_array($status, self::STATUSES, true)) {
            json_response(['ok' => false, 'error' => __('ui.message.invalid_input')], 400);
        }

        $pdo = Database::connection();

        self::guardLocked($id);
        self::guardGiveawayPrize($id, $status);

        if (($block = self::embargoBlock($pdo, $id, $status)) !== null) {
            self::embargoConfirmResponse($block);
        }

        $stmt = $pdo->prepare(
            "UPDATE game_keys SET status = ? WHERE id = ? AND user_id = ? AND status <> 'transferred' AND transfer_item_id IS NULL"
        );
        $stmt->execute([$status, $id, Auth::id()]);
        self::statusToBundle($pdo, $id, $status);

        if ($stmt->rowCount() === 0) {
            json_response(['ok' => false, 'error' => __('ui.message.not_found')], 404);
        }

        json_response([
            'ok'     => true,
            'status' => $status,
            'label'  => code_label('key_status', $status),
        ]);
    }

    /** Most games and codes one batch may carry. */
    public const BATCH_ROWS = 50;

    public const BATCH_CODES = 2000;

    /**
     * GET /keys/batch — many games at once: one row per game, each with
     * its own codes, platform, source and the rest; a new row starts with
     * the previous row's choices.
     */
    public static function batchForm(): void
    {
        Auth::requireLogin();

        $pdo = Database::connection();

        View::render('keys/batch', [
            'platforms'   => $pdo->query('SELECT code FROM game_platforms ORDER BY sort_order')->fetchAll(PDO::FETCH_COLUMN),
            'sources'     => $pdo->query('SELECT code FROM key_platforms ORDER BY sort_order')->fetchAll(PDO::FETCH_COLUMN),
            'statuses'    => array_values(array_diff(self::STATUSES, ['given_away'])),
            'vaultLocked' => !Vault::isUnlocked((int) Auth::id()),
        ], __('ui.batch.title'));
    }

    /**
     * POST /keys/batch (JSON) — saves every row of the batch, or none:
     * each row is checked first and the problems come back by row. Codes
     * already in the vault (or repeated in the batch) are skipped, as when
     * adding keys one game at a time.
     */
    public static function batchStore(): void
    {
        Auth::requireLogin();
        Csrf::verify(json: true);
        self::requireVault(json: true);

        $pdo     = Database::connection();
        $userId  = (int) Auth::id();
        $posted  = is_array($_POST['rows'] ?? null) ? array_values($_POST['rows']) : [];
        $lookup  = static fn (string $table): array => $pdo->query("SELECT code, id FROM {$table}")->fetchAll(PDO::FETCH_KEY_PAIR);
        $gamePlatforms = $lookup('game_platforms');
        $sources = $lookup('key_platforms');
        $rows    = [];
        $errors  = [];
        $total   = 0;

        foreach ($posted as $i => $row) {
            $row   = is_array($row) ? $row : [];
            $codes = array_values(array_unique(array_filter(array_map('trim', preg_split('/\R/', (string) ($row['codes'] ?? '')) ?: []), 'strlen')));
            $game  = filter_var($row['game_id'] ?? null, FILTER_VALIDATE_INT) ?: null;

            if ($game === null && $codes === []) {
                continue;
            }

            $status  = (string) ($row['status'] ?? 'available');
            $expires = trim((string) ($row['expires_at'] ?? ''));
            $error   = match (true) {
                $game === null                                                     => 'ui.batch.error_game',
                $codes === []                                                      => 'ui.batch.error_codes',
                !isset($gamePlatforms[$row['game_platform'] ?? ''], $sources[$row['key_platform'] ?? '']) => 'ui.message.invalid_input',
                !in_array($row['key_type'] ?? '', self::KEY_TYPES, true)      => 'ui.message.invalid_input',
                !in_array($row['content_type'] ?? '', ['game', 'dlc'], true)       => 'ui.message.invalid_input',
                !in_array($status, self::STATUSES, true) || $status === 'given_away' => 'ui.message.invalid_input',
                $expires !== '' && strtotime($expires) === false                   => 'ui.batch.error_date',
                max(array_map('mb_strlen', $codes)) > 200                          => 'ui.batch.error_long_code',
                default                                                            => null,
            };

            if ($error === null) {
                $exists = $pdo->prepare('SELECT title FROM games WHERE id = ?');
                $exists->execute([$game]);
                $title = $exists->fetchColumn();
                $error = $title === false ? 'ui.batch.error_game' : null;
            }

            if ($error !== null) {
                $errors[] = ['row' => $i, 'error' => __($error)];
                continue;
            }

            $total += count($codes);
            $rows[] = [
                'index' => $i, 'title' => (string) $title, 'game' => $game, 'codes' => $codes, 'status' => $status,
                'platform' => (int) $gamePlatforms[$row['game_platform']], 'source' => (int) $sources[$row['key_platform']],
                'key_type' => $row['key_type'], 'content_type' => $row['content_type'], 'expires' => $expires ?: null,
                'region' => mb_substr(trim((string) ($row['region'] ?? '')), 0, 50) ?: null,
                'notes' => mb_substr(trim((string) ($row['notes'] ?? '')), 0, 1000) ?: null,
            ];
        }

        if ($errors === [] && $rows === []) {
            json_response(['ok' => false, 'error' => __('ui.batch.error_empty')], 422);
        }
        if (count($rows) + count($errors) > self::BATCH_ROWS || $total > self::BATCH_CODES) {
            json_response(['ok' => false, 'error' => sprintf(__('ui.batch.error_too_many'), self::BATCH_ROWS, self::BATCH_CODES)], 422);
        }
        if ($errors !== []) {
            json_response(['ok' => false, 'error' => __('ui.batch.error_rows'), 'rows' => $errors], 422);
        }

        if (empty($_POST['confirm'])) {
            $blocked = [];

            foreach ($rows as $row) {
                if (in_array($row['status'], self::GIVEAWAY_STATUSES, true) && ($block = self::embargoFor($pdo, $row['game'], $row['platform'])) !== null) {
                    $blocked[] = sprintf(__('ui.message.embargo_giveaway'), $block['game'], $block['embargo']);
                }
            }

            if ($blocked !== []) {
                json_response(['ok' => false, 'confirm' => true, 'title' => __('ui.message.embargo_giveaway_title'), 'error' => implode("\n", array_unique($blocked))], 409);
            }
        }

        $insert = $pdo->prepare(
            'INSERT INTO game_keys
                 (user_id, game_id, key_platform_id, game_platform_id, key_code, key_hash,
                  key_type, content_type, status, notes, region, expires_at, received_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, now())
             ON CONFLICT (user_id, game_platform_id, key_hash) WHERE key_hash IS NOT NULL DO NOTHING'
        );

        $added = Database::transaction(static function () use ($rows, $insert, $userId): int {
            $added = 0;

            foreach ($rows as $row) {
                foreach ($row['codes'] as $code) {
                    $insert->execute([
                        $userId, $row['game'], $row['source'], $row['platform'],
                        Vault::encryptCode($userId, $code), Vault::hashCode($userId, $code),
                        $row['key_type'], $row['content_type'], $row['status'], $row['notes'], $row['region'], $row['expires'],
                    ]);
                    $added += $insert->rowCount();
                }
            }

            return $added;
        });

        $skipped = $total - $added;

        flash('success', sprintf(__('ui.batch.saved'), $added, count($rows))
            . ($skipped > 0 ? ' ' . sprintf(__('ui.message.keys_skipped'), $skipped) : ''));
        json_response(['ok' => true, 'redirect' => url('/keys')]);
    }

    public static function store(): void
    {
        Auth::requireLogin();
        Csrf::verify();
        self::requireVault(json: false);

        $gameId   = filter_input(INPUT_POST, 'game_id', FILTER_VALIDATE_INT);
        $platform = trim((string) ($_POST['game_platform'] ?? ''));
        $source   = trim((string) ($_POST['key_platform'] ?? ''));
        $codes    = trim((string) ($_POST['key_code'] ?? ''));

        if (!$gameId || $platform === '' || $source === '' || $codes === '') {
            flash('error', __('ui.message.invalid_input'));
            redirect('/keys');
        }

        $pdo = Database::connection();

        $lookup = $pdo->prepare('SELECT id FROM game_platforms WHERE code = ?');
        $lookup->execute([$platform]);
        $platformId = $lookup->fetchColumn();

        $lookup = $pdo->prepare('SELECT id FROM key_platforms WHERE code = ?');
        $lookup->execute([$source]);
        $sourceId = $lookup->fetchColumn();

        if ($platformId === false || $sourceId === false) {
            flash('error', __('ui.message.invalid_input'));
            redirect('/keys');
        }

        $keyType     = in_array($_POST['key_type'] ?? '', self::KEY_TYPES, true) ? $_POST['key_type'] : 'common';
        $contentType = in_array($_POST['content_type'] ?? '', ['game', 'dlc'], true) ? $_POST['content_type'] : 'game';
        $status      = in_array($_POST['status'] ?? '', self::STATUSES, true) ? $_POST['status'] : 'available';

        if (in_array($status, self::GIVEAWAY_STATUSES, true)
            && ($block = self::embargoFor($pdo, (int) $gameId, (int) $platformId)) !== null) {
            flash('error', sprintf(__('ui.message.embargo_giveaway'), $block['game'], $block['embargo']));
            redirect('/keys');
        }

        $lines = array_values(array_filter(array_map('trim', preg_split('/\R/', $codes) ?: [])));

        $expires = trim((string) ($_POST['expires_at'] ?? '')) ?: null;

        $insert = $pdo->prepare(
            'INSERT INTO game_keys
                 (user_id, game_id, key_platform_id, game_platform_id, key_code, key_hash,
                  key_type, content_type, status, notes, region, expires_at, received_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, now())
             ON CONFLICT (user_id, game_platform_id, key_hash) WHERE key_hash IS NOT NULL DO NOTHING'
        );

        $added  = 0;
        $notes  = trim((string) ($_POST['notes'] ?? '')) ?: null;
        $region = mb_substr(trim((string) ($_POST['region'] ?? '')), 0, 50) ?: null;
        $userId = (int) Auth::id();

        foreach ($lines as $line) {
            $insert->execute([
                $userId, $gameId, $sourceId, $platformId,
                Vault::encryptCode($userId, $line), Vault::hashCode($userId, $line),
                $keyType, $contentType, $status, $notes, $region, $expires,
            ]);
            $added += $insert->rowCount();
        }

        $skipped = count($lines) - $added;

        flash('success', sprintf(__('ui.message.keys_added'), $added)
            . ($skipped > 0 ? ' ' . sprintf(__('ui.message.keys_skipped'), $skipped) : ''));

        redirect('/keys');
    }

    /**
     * AJAX: add a single key and hand back enough to drop it straight into a
     * <select>. Used by the content form so registering a key does not cost
     * you the half-filled form you were on.
     */
    public static function quickStore(): void
    {
        Auth::requireLogin();
        Csrf::verify(json: true);
        self::requireVault(json: true);

        $gameId   = filter_input(INPUT_POST, 'game_id', FILTER_VALIDATE_INT);
        $platform = trim((string) ($_POST['game_platform'] ?? ''));
        $source   = trim((string) ($_POST['key_platform'] ?? ''));
        $code     = trim((string) ($_POST['key_code'] ?? ''));

        if (!$gameId || $platform === '' || $source === '' || $code === '') {
            json_response(['ok' => false, 'error' => __('ui.message.invalid_input')], 400);
        }

        $pdo = Database::connection();

        $stmt = $pdo->prepare('SELECT id FROM game_platforms WHERE code = ?');
        $stmt->execute([$platform]);
        $platformId = $stmt->fetchColumn();

        $stmt = $pdo->prepare('SELECT id FROM key_platforms WHERE code = ?');
        $stmt->execute([$source]);
        $sourceId = $stmt->fetchColumn();

        if ($platformId === false || $sourceId === false) {
            json_response(['ok' => false, 'error' => __('ui.message.invalid_input')], 400);
        }

        $keyType     = in_array($_POST['key_type'] ?? '', self::KEY_TYPES, true) ? $_POST['key_type'] : 'common';
        $contentType = in_array($_POST['content_type'] ?? '', ['game', 'dlc'], true) ? $_POST['content_type'] : 'game';
        $status      = in_array($_POST['status'] ?? '', self::STATUSES, true) ? $_POST['status'] : 'available';

        if (in_array($status, self::GIVEAWAY_STATUSES, true) && empty($_POST['confirm'])
            && ($block = self::embargoFor($pdo, (int) $gameId, (int) $platformId)) !== null) {
            self::embargoConfirmResponse($block);
        }

        $expires = trim((string) ($_POST['expires_at'] ?? '')) ?: null;

        $stmt = $pdo->prepare(
            "INSERT INTO game_keys
                 (user_id, game_id, key_platform_id, game_platform_id, key_code, key_hash,
                  key_type, content_type, status, expires_at, received_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, now())
             ON CONFLICT (user_id, game_platform_id, key_hash) WHERE key_hash IS NOT NULL DO NOTHING
             RETURNING id"
        );
        $userId = (int) Auth::id();
        $stmt->execute([$userId, $gameId, $sourceId, $platformId,
                        Vault::encryptCode($userId, $code), Vault::hashCode($userId, $code),
                        $keyType, $contentType, $status, $expires]);

        $id = $stmt->fetchColumn();

        if ($id === false) {
            json_response(['ok' => false, 'error' => __('ui.message.duplicate')], 409);
        }

        json_response([
            'ok'      => true,
            'id'      => (int) $id,
            'game_id' => $gameId,
            'label'   => sprintf(
                '%s · %s · %s',
                code_label('game_platform', $platform),
                code_label('key_type', $keyType),
                code_label('key_status', $status)
            ),
        ]);
    }

    /**
     * AJAX: inline edit of one key.
     *
     * key_code is editable here on purpose — imported placeholders such as
     * UNREVEALED-HUMBLE-07 exist precisely so the real code can be pasted in
     * once it is revealed.
     */
    public static function update(): void
    {
        Auth::requireLogin();
        Csrf::verify(json: true);

        $id = filter_input(INPUT_POST, 'id', FILTER_VALIDATE_INT);

        if ($id === false || $id === null) {
            json_response(['ok' => false, 'error' => __('ui.message.not_found')], 400);
        }

        $origin = self::guardLocked($id);

        if ($origin !== 'own') {
            $status = in_array($_POST['status'] ?? '', self::STATUSES, true) ? (string) $_POST['status'] : null;

            if ($status === null || trim((string) ($_POST['key_code'] ?? '')) !== '') {
                json_response(['ok' => false, 'error' => __('ui.message.key_received_locked')], 409);
            }

            self::guardGiveawayPrize($id, $status);

            if (($block = self::embargoBlock(Database::connection(), $id, $status)) !== null) {
                self::embargoConfirmResponse($block);
            }

            Database::connection()->prepare("UPDATE game_keys SET status = ?, updated_at = now() WHERE id = ? AND user_id = ? AND origin <> 'own'")
                ->execute([$status, $id, Auth::id()]);
            self::statusToBundle(Database::connection(), $id, $status);

            json_response(['ok' => true, 'message' => __('ui.message.saved'), 'labels' => ['status' => code_label('key_status', $status)]]);
        }

        $newCode = trim((string) ($_POST['key_code'] ?? ''));

        if ($newCode !== '') {
            self::requireVault(json: true);
        }

        $status      = in_array($_POST['status'] ?? '', self::STATUSES, true) ? $_POST['status'] : null;
        $keyType     = in_array($_POST['key_type'] ?? '', self::KEY_TYPES, true) ? $_POST['key_type'] : null;
        $contentType = in_array($_POST['content_type'] ?? '', ['game', 'dlc'], true) ? $_POST['content_type'] : null;

        if ($status === null || $keyType === null || $contentType === null) {
            json_response(['ok' => false, 'error' => __('ui.message.invalid_input')], 400);
        }

        $pdo = Database::connection();

        $targetGame = filter_input(INPUT_POST, 'game_id', FILTER_VALIDATE_INT) ?: null;
        $targetPlatform = null;

        if (trim((string) ($_POST['game_platform'] ?? '')) !== '') {
            $lookup = $pdo->prepare('SELECT id FROM game_platforms WHERE code = ?');
            $lookup->execute([trim((string) $_POST['game_platform'])]);
            $targetPlatform = ($found = $lookup->fetchColumn()) === false ? null : (int) $found;
        }

        self::guardGiveawayPrize($id, $status);

        if (($block = self::embargoBlock($pdo, $id, $status, $targetGame, $targetPlatform)) !== null) {
            self::embargoConfirmResponse($block);
        }

        $sets = [
            'key_type     = :key_type',
            'content_type = :content_type',
            'status       = :status',
        ];

        $params = [
            'key_type'     => $keyType,
            'content_type' => $contentType,
            'status'       => $status,
            'id'           => $id,
            'user'         => Auth::id(),
        ];

        if ($newCode !== '') {
            $sets[] = 'key_code = :code';
            $sets[] = 'key_hash = :hash';
            $sets[] = 'is_placeholder = false';
            $sets[] = 'lineage = gen_random_uuid()';
            $params['code'] = Vault::encryptCode((int) Auth::id(), $newCode);
            $params['hash'] = Vault::hashCode((int) Auth::id(), $newCode);
        }

        $lookups = [
            'key_platform'  => ['key_platforms',  'key_platform_id'],
            'game_platform' => ['game_platforms', 'game_platform_id'],
        ];

        foreach ($lookups as $field => [$table, $column]) {
            $code = trim((string) ($_POST[$field] ?? ''));

            if ($code === '') {
                continue;
            }

            $lookup = $pdo->prepare("SELECT id FROM {$table} WHERE code = ?");
            $lookup->execute([$code]);
            $found = $lookup->fetchColumn();

            if ($found === false) {
                json_response(['ok' => false, 'error' => __('ui.message.invalid_input')], 400);
            }

            $sets[] = "{$column} = :{$column}";
            $params[$column] = (int) $found;
        }

        $gameId = filter_input(INPUT_POST, 'game_id', FILTER_VALIDATE_INT);

        if ($gameId) {
            $sets[] = 'game_id = :game_id';
            $params['game_id'] = $gameId;
        }

        foreach (['expires_at' => 'expires', 'region' => 'region', 'notes' => 'notes'] as $field => $bind) {
            if (!array_key_exists($field, $_POST)) {
                continue;
            }

            $sets[] = "{$field} = :{$bind}";
            $params[$bind] = trim((string) $_POST[$field]) ?: null;
        }

        $stmt = $pdo->prepare(
            'UPDATE game_keys SET ' . implode(', ', $sets) . " WHERE id = :id AND user_id = :user AND origin = 'own' AND status <> 'transferred' AND transfer_item_id IS NULL"
        );

        try {
            $stmt->execute($params);
        } catch (PDOException $e) {
            if ($e->getCode() === '23505') {
                json_response(['ok' => false, 'error' => __('ui.message.duplicate')], 409);
            }

            throw $e;
        }

        if ($stmt->rowCount() === 0) {
            json_response(['ok' => false, 'error' => __('ui.message.not_found')], 404);
        }

        self::statusToBundle($pdo, $id, $status);

        if ($newCode !== '') {
            Giveaways::refreshKey((int) Auth::id(), $id, $newCode);
        }

        json_response([
            'ok'      => true,
            'message' => __('ui.message.saved'),
            'labels'  => [
                'key_type'     => code_label('key_type', $keyType),
                'content_type' => code_label('content_type', $contentType),
                'status'       => code_label('key_status', $status),
            ],
        ]);
    }

    /**
     * AJAX: several key codes at once, for the global reveal toggle.
     *
     * Bounded to the ids the caller asks for and filtered by user_id, so it
     * is the same authorisation as reveal() — just one round trip instead of
     * one per row. Codes are still never rendered into the page by the
     * server; this is the only way they reach the browser. Sealed keys
     * (received and never revealed), keys on their way to another creator
     * and handed-over ones are never returned here, whatever is asked.
     */
    public static function revealBulk(): void
    {
        Auth::requireLogin();
        Csrf::verify(json: true);
        self::requireVault(json: true);

        $raw = (string) ($_POST['ids'] ?? '');

        $ids = array_values(array_filter(
            array_map('intval', explode(',', $raw)),
            static fn (int $id): bool => $id > 0
        ));

        if ($ids === []) {
            json_response(['ok' => true, 'keys' => []]);
        }

        $ids = array_slice(array_unique($ids), 0, 500);

        $placeholders = implode(',', array_fill(0, count($ids), '?'));

        $stmt = Database::connection()->prepare(
            "SELECT id, key_code FROM game_keys
              WHERE user_id = ? AND id IN ({$placeholders}) AND cosmetic_code_id IS NULL
                AND code_seen AND transfer_item_id IS NULL AND status <> 'transferred'"
        );
        $stmt->execute([Auth::id(), ...$ids]);

        $keys       = [];
        $unreadable = [];
        $userId     = (int) Auth::id();

        foreach ($stmt->fetchAll() as $row) {
            $plain = Vault::decryptCode($userId, (string) $row['key_code']);

            if ($plain === null) {
                $unreadable[] = (string) $row['id'];
                continue;
            }

            $keys[(string) $row['id']] = $plain;
        }

        json_response([
            'ok'         => true,
            'keys'       => $keys,
            'unreadable' => $unreadable,
            'lost_label' => $unreadable === [] ? null : __('ui.message.key_unreadable'),
        ]);
    }

    /**
     * AJAX: everything about one key, for the detail modal.
     *
     * The code itself is deliberately absent — peek and copy on the row are
     * the only paths to it, so opening details on stream stays safe.
     */
    public static function show(): void
    {
        Auth::requireLogin();

        $id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);

        if ($id === false || $id === null) {
            json_response(['ok' => false, 'error' => __('ui.message.not_found')], 400);
        }

        $pdo = Database::connection();

        $stmt = $pdo->prepare(
            'SELECT k.id, k.key_type, k.content_type, k.status, k.region,
                    k.received_at, k.activated_at, k.expires_at,
                    k.source_note, k.notes, k.created_at, k.updated_at, k.origin, k.code_seen,
                    g.id AS game_id, g.title AS game_title,
                    g.release_date, g.release_precision, g.store_url,
                    gp.code AS game_platform_code, kp.code AS key_platform_code,
                    p.name AS publisher_name, d.name AS developer_name,
                    n.id AS negotiation_id, n.subject AS negotiation_subject, n.status AS negotiation_status,
                    emb.lifts_at AS embargo_until, emb.kind AS embargo_kind, emb.label AS embargo_label,
                    (emb.lifts_at IS NOT NULL AND emb.lifts_at > now()) AS under_embargo
               FROM game_keys k
               JOIN games g               ON g.id  = k.game_id
               JOIN game_platforms gp     ON gp.id = k.game_platform_id
               JOIN key_platforms kp      ON kp.id = k.key_platform_id
          LEFT JOIN publishers p          ON p.id  = g.publisher_id
          LEFT JOIN developers d          ON d.id  = g.developer_id
          LEFT JOIN negotiations n        ON n.id  = k.negotiation_id AND n.user_id = k.user_id
          LEFT JOIN LATERAL (
                  SELECT e.lifts_at, e.kind, e.label FROM game_embargoes e
                   WHERE e.game_id = k.game_id AND e.user_id = k.user_id
                     AND (e.game_platform_id IS NULL OR e.game_platform_id = k.game_platform_id)
                ORDER BY e.lifts_at DESC LIMIT 1
              ) emb ON true
              WHERE k.id = ? AND k.user_id = ?'
        );
        $stmt->execute([$id, Auth::id()]);
        $key = $stmt->fetch();

        if ($key === false) {
            json_response(['ok' => false, 'error' => __('ui.message.not_found')], 404);
        }

        $stmt = $pdo->prepare(
            'SELECT s.id, s.title, s.status, s.scheduled_start
               FROM stream_games sg
               JOIN streams s ON s.id = sg.stream_id
              WHERE sg.game_key_id = ? AND s.user_id = ?
           ORDER BY s.scheduled_start NULLS LAST'
        );
        $stmt->execute([$id, Auth::id()]);
        $usedIn = $stmt->fetchAll();

        $stmt = $pdo->prepare(
            'SELECT gv.title, w.twitch_login AS winner_handle, w.created_at AS won_at, gp.claimed_at AS delivered_at
               FROM giveaway_prizes gp
               JOIN giveaways gv ON gv.id = gp.giveaway_id
          LEFT JOIN giveaway_winners w ON w.id = gp.winner_id
              WHERE (gp.game_key_id = ? OR gp.id IN (SELECT prize_id FROM giveaway_prize_extras WHERE game_key_id = ?)) AND gv.user_id = ?'
        );
        $stmt->execute([$id, $id, Auth::id()]);
        $prize = $stmt->fetch();

        $precision = (string) $key['release_precision'];
        $history   = KeyTransfers::history((int) Auth::id(), $id);

        json_response([
            'ok'  => true,
            'key' => [
                'game'         => $key['game_title'],
                'images'       => (object) GameImages::urls($pdo, (int) $key['game_id']),
                'publisher'    => $key['publisher_name'],
                'developer'    => $key['developer_name'],
                'store_url'    => safe_url($key['store_url']),
                'release'      => $key['release_date'] === null
                    ? null
                    : ($precision === 'day'
                        ? fmt_date($key['release_date'])
                        : substr((string) $key['release_date'], 0, 4) . ' (' . code_label('release_precision', $precision) . ')'),
                'platform'     => code_label('game_platform', $key['game_platform_code']),
                'source'       => code_label('key_platform', $key['key_platform_code']),
                'key_type'     => code_label('key_type', $key['key_type']),
                'content_type' => code_label('content_type', $key['content_type']),
                'status'       => code_label('key_status', $key['status']),
                'region'       => $key['region'],
                'received'     => $key['received_at']  ? fmt_datetime($key['received_at'])  : null,
                'activated'    => $key['activated_at'] ? fmt_datetime($key['activated_at']) : null,
                'expires'      => $key['expires_at']   ? fmt_datetime($key['expires_at'])   : null,
                'provenance'   => $key['source_note'],
                'notes'        => $key['notes'],
                'created'      => fmt_datetime($key['created_at']),
                'updated'      => fmt_datetime($key['updated_at']),
            ],
            'embargo' => $key['embargo_until'] === null ? null : [
                'lifts'  => fmt_datetime($key['embargo_until']),
                'kind'   => code_label('embargo_kind', $key['embargo_kind']),
                'label'  => $key['embargo_label'],
                'active' => (bool) $key['under_embargo'],
            ],
            'negotiation' => $key['negotiation_id'] === null ? null : [
                'subject' => $key['negotiation_subject'],
                'status'  => code_label('negotiation_status', $key['negotiation_status']),
            ],
            'used_in' => array_map(static fn (array $c): array => [
                'title'     => $c['title'],
                'status'    => code_label('stream_status', $c['status']),
                'scheduled' => $c['scheduled_start'] ? fmt_datetime($c['scheduled_start']) : null,
            ], $usedIn),
            'prize' => $prize === false ? null : [
                'giveaway'  => $prize['title'],
                'winner'    => $prize['winner_handle'],
                'won'       => $prize['won_at']       ? fmt_datetime($prize['won_at'])       : null,
                'delivered' => $prize['delivered_at'] ? fmt_datetime($prize['delivered_at']) : null,
            ],
            'sealed'  => !$key['code_seen'],
            'chain'   => $history === null ? null : [
                'title'        => __('ui.transfer.history_key'),
                'holders_label' => __('ui.transfer.holders'),
                'seen_label'   => __('ui.transfer.seen_by'),
                'holders' => array_map(static fn (array $h): string => '@' . $h['handle'] . ' · '
                    . ($h['since'] === null ? __('ui.transfer.first_holder') : sprintf(__('ui.transfer.received_on'), fmt_datetime($h['since']))), $history['holders']),
                'seen'    => $history['seen'] === [] ? [__('ui.transfer.seen_nobody')] : array_map(static fn (array $r): string => sprintf(__('ui.transfer.seen_' . $r['kind']), '@' . $r['handle'], fmt_datetime($r['happened_at'])), $history['seen']),
            ],
        ]);
    }

    /**
     * AJAX: delete one key.
     *
     * A key that was awarded as a giveaway prize is protected by a
     * RESTRICT foreign key, so the database refuses rather than silently
     * orphaning the prize record. That refusal is reported as a reason,
     * not as a server error.
     */
    public static function delete(): void
    {
        Auth::requireLogin();
        Csrf::verify(json: true);

        $id = filter_input(INPUT_POST, 'id', FILTER_VALIDATE_INT);

        if ($id === false || $id === null) {
            json_response(['ok' => false, 'error' => __('ui.message.not_found')], 400);
        }

        self::guardLocked($id);

        $stmt = Database::connection()->prepare("DELETE FROM game_keys WHERE id = ? AND user_id = ? AND status <> 'transferred' AND transfer_item_id IS NULL");

        try {
            $stmt->execute([$id, Auth::id()]);
        } catch (PDOException $e) {
            if (in_array($e->getCode(), ['23503', '23001'], true)) {
                json_response(['ok' => false, 'error' => __('ui.message.delete_blocked_key')], 409);
            }

            throw $e;
        }

        if ($stmt->rowCount() === 0) {
            json_response(['ok' => false, 'error' => __('ui.message.not_found')], 404);
        }

        KeyBundles::tidy((int) Auth::id());

        json_response(['ok' => true, 'message' => __('ui.message.deleted')]);
    }
}
