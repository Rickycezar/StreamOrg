<?php
declare(strict_types=1);

/**
 * Sponsorships → Giveaways: named giveaways with a keyword for the chat
 * bot, their prizes (keys copied from the vault) and their winners.
 * The logic lives in Giveaways; this is the streamer's screen for it.
 */
final class GiveawayController
{
    public static function index(): void
    {
        Auth::requireLogin();

        $stmt = Database::connection()->prepare(
            "SELECT g.*, s.title AS content_title,
                    (SELECT count(*) FROM giveaway_prizes p WHERE p.giveaway_id = g.id) AS prize_count,
                    (SELECT count(*) FROM giveaway_prizes p WHERE p.giveaway_id = g.id AND p.claimed_at IS NOT NULL) AS claimed_count,
                    (SELECT count(*) FROM giveaway_winners w WHERE w.giveaway_id = g.id AND w.cancelled_at IS NULL) AS winner_count,
                    (SELECT count(*) FROM giveaway_entries e WHERE e.giveaway_id = g.id) AS entry_count
               FROM giveaways g
          LEFT JOIN streams s ON s.id = g.stream_id
              WHERE g.user_id = ? AND NOT g.is_direct
           ORDER BY CASE g.status WHEN 'open' THEN 0 WHEN 'closed' THEN 1 WHEN 'planned' THEN 2 ELSE 3 END,
                    coalesce(g.ends_at, g.starts_at, g.created_at) DESC"
        );
        $stmt->execute([Auth::id()]);
        $all = $stmt->fetchAll();

        View::render('giveaways/index', [
            'join'      => isset(ChatBot::commandsFor((int) Auth::id())['join'])
                ? ChatBot::account()['command_prefix'] . ChatBot::commandsFor((int) Auth::id())['join']['trigger'] . ' '
                : '',
            'tab'       => ($_GET['tab'] ?? '') === 'archived' ? 'archived' : 'active',
            'giveaways' => array_values(array_filter($all, static fn (array $g): bool => !in_array($g['status'], Giveaways::ENDED, true))),
            'archived'  => array_values(array_filter($all, static fn (array $g): bool => in_array($g['status'], Giveaways::ENDED, true))),
            'content'   => self::contentOptions(),
        ], __('ui.nav.giveaways'));
    }

    public static function show(): void
    {
        Auth::requireLogin();

        $userId   = (int) Auth::id();
        $giveaway = Giveaways::find($userId, (int) ($_GET['id'] ?? 0));

        if ($giveaway === null) {
            flash('error', __('ui.message.not_found'));
            redirect('/giveaways');
        }

        if ($giveaway['is_direct']) {
            redirect('/keys/given');
        }

        $pdo = Database::connection();

        $stmt = $pdo->prepare(
            'SELECT p.id, p.claimed_at, p.winner_id, k.id AS key_id, coalesce((g.title || coalesce((SELECT \' + \' || count(*) FROM giveaway_prize_extras x WHERE x.prize_id = p.id HAVING count(*) > 0), \'\')), c.title) AS game_title, gp.code AS platform_code,
                    k.expires_at, w.twitch_login AS winner_login, (p.sealed_code IS NOT NULL) AS ready,
                    art.path AS art_path, art.updated_at AS art_version, ' . Giveaways::CUSTOM_COLUMNS . '
               FROM giveaway_prizes p
          ' . Giveaways::PRIZE_JOINS . '
          LEFT JOIN game_platforms gp ON gp.id = k.game_platform_id
          LEFT JOIN giveaway_winners w ON w.id = p.winner_id
          ' . GameImages::artJoin('k.game_id') . '
              WHERE p.giveaway_id = ?
           ORDER BY p.position, p.id'
        );
        $stmt->execute([$giveaway['id']]);
        $prizes = $stmt->fetchAll();

        $available = Giveaways::giftableKeys($userId);

        $stmt = $pdo->prepare(
            'SELECT w.*, p.id AS prize_id, coalesce(g.title, c.title) AS prize_title, c.kind AS prize_kind, p.answer, p.answered_at
               FROM giveaway_winners w
          LEFT JOIN giveaway_prizes p ON p.winner_id = w.id
          ' . Giveaways::PRIZE_JOINS . '
              WHERE w.giveaway_id = ?
           ORDER BY w.created_at DESC'
        );
        $stmt->execute([$giveaway['id']]);
        $locale  = (string) (Auth::user()['locale'] ?? '');
        $winners = array_map(static function (array $w) use ($locale, $giveaway): array {
            $w['answer'] = $w['prize_id'] === null ? null : Giveaways::answerOf($giveaway, (int) $w['prize_id'], $w['answer']);
            $token     = Giveaways::tokenOf($w);
            $w['link'] = $token !== null ? Giveaways::claimUrl($token, $locale) : null;
            $w['state'] = PrizeRemovals::stateOf($w);
            unset($w['claim_token'], $w['claim_token_hash']);

            return $w;
        }, $stmt->fetchAll());

        $stmt = $pdo->prepare('SELECT twitch_login, display_name, entered_at FROM giveaway_entries WHERE giveaway_id = ? ORDER BY entered_at DESC LIMIT 200');
        $stmt->execute([$giveaway['id']]);
        $entries = $stmt->fetchAll();

        Notifications::markReadFor($userId, '/giveaways/show?id=' . (int) $giveaway['id']);

        $commands = ChatBot::commandsFor($userId);
        $public   = !($giveaway['is_surprise'] && $giveaway['status'] === 'planned') && $giveaway['status'] !== 'cancelled';

        View::render('giveaways/show', [
            'joinCommand' => isset($commands['join'])
                ? ChatBot::account()['command_prefix'] . $commands['join']['trigger'] . ' ' . $giveaway['keyword']
                : null,
            'canPost'     => $public && !in_array($giveaway['status'], Giveaways::ENDED, true) && ChatBot::canPost($userId),
            'publicUrl'   => $public ? Giveaways::publicUrl((string) $giveaway['public_code'], $locale) : null,
            'giveaway'    => $giveaway,
            'prizes'      => $prizes,
            'available'   => $available,
            'pickRows'    => KeyPicker::rows($userId, 'prize'),
            'customFree'  => CustomPrizes::available($userId),
            'templates'   => CustomPrizes::templates($userId),
            'winners'     => $winners,
            'entries'     => $entries,
            'content'     => self::contentOptions(),
            'vaultLocked' => !Vault::isUnlocked($userId),
            'needsCopies' => Giveaways::needsCopies($userId),
            'waitingWinners' => $waitingWinners = Giveaways::waitingWinners((int) $giveaway['id']),
            'nudge'       => Giveaways::needsCopies($userId) && $waitingWinners['locked'] > 0
                && ($_SESSION['giveaway_nudge_later'][(int) $giveaway['id']] ?? -1) < $waitingWinners['locked'],
            'takeBackWarn' => !empty($_SESSION['giveaway_takeback_warn'][(int) $giveaway['id']]) && $waitingWinners['waiting'] > 0,
            'twitchReady' => Twitch::isConfigured(),
        ], $giveaway['title']);
    }

    public static function store(): void
    {
        Auth::requireLogin();
        Csrf::verify();

        $input = self::input('/giveaways');

        $stmt = Database::connection()->prepare(
            'INSERT INTO giveaways (user_id, title, keyword, rules_note, starts_at, ends_at, is_surprise, post_winner_link, badge_gate, badges, badge_roles,
                                    winner_mode, entry_method, claim_days, stream_id, notes, streaming_platform_id)
             VALUES (:user, :title, :keyword, :rules, :starts, :ends, :surprise, :postlink, :gate, CAST(:badges AS jsonb), CAST(:roles AS text[]), :mode, :method, :days, :stream, :notes,
                     (SELECT id FROM streaming_platforms WHERE code = \'twitch\'))
             RETURNING id'
        );
        $stmt->execute(['user' => Auth::id()] + $input);

        flash('success', __('ui.message.giveaway_created'));
        redirect('/giveaways/show?id=' . (int) $stmt->fetchColumn());
    }

    public static function update(): void
    {
        Auth::requireLogin();
        Csrf::verify();

        $giveaway = self::posted();
        $back     = '/giveaways/show?id=' . (int) $giveaway['id'];
        $input    = self::input($back, (int) $giveaway['id'], in_array($giveaway['status'], Giveaways::ENDED, true));

        if ($input['mode'] !== $giveaway['winner_mode'] && Giveaways::hasWinners((int) $giveaway['id'])) {
            flash('error', __('ui.message.giveaway_mode_locked'));
            redirect($back);
        }

        Database::connection()->prepare(
            'UPDATE giveaways SET title = :title, keyword = :keyword, rules_note = :rules, starts_at = :starts,
                    ends_at = :ends, is_surprise = :surprise, post_winner_link = :postlink, badge_gate = :gate, badges = CAST(:badges AS jsonb), badge_roles = CAST(:roles AS text[]),
                    winner_mode = :mode, entry_method = :method,
                    claim_days = :days, stream_id = :stream, notes = :notes, updated_at = now()
              WHERE id = :id'
        )->execute(['id' => $giveaway['id']] + $input);

        flash('success', __('ui.message.saved'));
        redirect($back);
    }

    /** Which status may follow which: closing ends entries, finishing (or cancelling) concludes. */
    public const NEXT = [
        'planned'   => ['open', 'cancelled'],
        'open'      => ['closed', 'cancelled'],
        'closed'    => ['open', 'finished'],
        'finished'  => [],
        'cancelled' => ['planned'],
    ];

    /**
     * Moves a giveaway along. Finishing or cancelling concludes it: unused
     * links stop working and unclaimed keys go back to the vault.
     */
    public static function status(): void
    {
        Auth::requireLogin();
        Csrf::verify();

        $giveaway = self::posted();
        $status   = (string) ($_POST['status'] ?? '');
        $back     = '/giveaways/show?id=' . (int) $giveaway['id'];

        if (!in_array($status, self::NEXT[$giveaway['status']] ?? [], true)) {
            flash('error', __('ui.message.invalid_input'));
            redirect($back);
        }

        if (!in_array($status, Giveaways::ENDED, true) && Giveaways::keywordTaken((int) Auth::id(), (string) $giveaway['keyword'], (int) $giveaway['id'])) {
            flash('error', sprintf(__('ui.message.giveaway_keyword_back'), (string) $giveaway['keyword']));
            redirect($back);
        }

        if (in_array($status, Giveaways::ENDED, true)) {
            $returned = Giveaways::finish((int) Auth::id(), (int) $giveaway['id'], $status);
            flash('success', sprintf(__('ui.message.giveaway_status'), code_label('giveaway_status', $status))
                . ($returned > 0 ? ' ' . sprintf(__('ui.message.giveaway_keys_returned'), $returned) : ''));
            redirect($back);
        }

        Database::connection()->prepare('UPDATE giveaways SET status = ?, updated_at = now() WHERE id = ?')
            ->execute([$status, $giveaway['id']]);

        flash('success', sprintf(__('ui.message.giveaway_status'), code_label('giveaway_status', $status)));
        redirect($back);
    }

    /** Private vaults: copies the prizes so winners can claim them. */
    public static function makeClaimable(): void
    {
        Auth::requireLogin();
        Csrf::verify();

        $giveaway = self::posted();
        $back     = '/giveaways/show?id=' . (int) $giveaway['id'];

        try {
            $count = Giveaways::makeClaimable((int) Auth::id(), (int) $giveaway['id']);
        } catch (VaultLocked) {
            flash('error', __('ui.message.vault_locked'));
            redirect($back);
        } catch (UserError $e) {
            flash('error', $e->getMessage());
            redirect($back);
        }

        flash('success', sprintf(__('ui.message.giveaway_made_claimable'), $count));
        redirect($back);
    }

    /**
     * Private vaults: deletes the copies of the unclaimed prizes. With
     * winners still waiting, it first asks — they would have to wait.
     */
    public static function takeBack(): void
    {
        Auth::requireLogin();
        Csrf::verify();

        $giveaway = self::posted();
        $id       = (int) $giveaway['id'];

        if (empty($_POST['confirm']) && Giveaways::waitingWinners($id)['waiting'] > 0) {
            $_SESSION['giveaway_takeback_warn'][$id] = true;
            redirect('/giveaways/show?id=' . $id);
        }

        unset($_SESSION['giveaway_takeback_warn'][$id]);
        $count = Giveaways::takeBack((int) Auth::id(), $id);

        flash('success', sprintf(__('ui.message.giveaway_taken_back'), $count));
        redirect('/giveaways/show?id=' . (int) $giveaway['id']);
    }

    /** Deletes a giveaway with no claimed prizes; its keys stay in the vault. */
    public static function delete(): void
    {
        Auth::requireLogin();
        Csrf::verify();

        $giveaway = self::posted();
        $pdo      = Database::connection();

        $stmt = $pdo->prepare('SELECT count(*) FROM giveaway_prizes WHERE giveaway_id = ? AND claimed_at IS NOT NULL');
        $stmt->execute([$giveaway['id']]);

        if ((int) $stmt->fetchColumn() > 0) {
            flash('error', __('ui.message.giveaway_has_claims'));
            redirect('/giveaways/show?id=' . (int) $giveaway['id']);
        }

        $pdo->beginTransaction();
        $pdo->prepare('DELETE FROM giveaway_prizes WHERE giveaway_id = ?')->execute([$giveaway['id']]);
        $pdo->prepare('DELETE FROM giveaways WHERE id = ?')->execute([$giveaway['id']]);
        $pdo->commit();

        flash('success', __('ui.message.deleted'));
        redirect('/giveaways');
    }

    public static function addPrizes(): void
    {
        Auth::requireLogin();
        Csrf::verify();

        $giveaway = self::posted();
        $back     = '/giveaways/show?id=' . (int) $giveaway['id'];
        $keyIds   = array_filter(array_map('intval', (array) ($_POST['keys'] ?? [])));
        $custom   = array_filter(array_map('intval', (array) ($_POST['custom'] ?? [])));

        if ($keyIds === [] && $custom === []) {
            flash('error', __('ui.message.giveaway_pick_keys'));
            redirect($back);
        }

        try {
            $result = $keyIds === [] ? ['added' => 0, 'skipped' => []] : Giveaways::addPrizes((int) Auth::id(), (int) $giveaway['id'], $keyIds);
            $result['added'] += $custom === [] ? 0 : Giveaways::addCustomPrizes((int) Auth::id(), (int) $giveaway['id'], $custom);
        } catch (UserError $e) {
            flash('error', $e->getMessage());
            redirect($back);
        }

        flash('success', sprintf(__('ui.message.giveaway_prizes_added'), $result['added'])
            . ($result['skipped'] !== [] ? ' ' . sprintf(__('ui.message.giveaway_prizes_skipped'), implode(', ', $result['skipped'])) : ''));
        redirect($back);
    }

    /** "I'll do it in a bit": hides the locked-keys nudge until another winner is waiting. */
    public static function nudgeLater(): void
    {
        Auth::requireLogin();
        Csrf::verify();

        $giveaway = self::posted();
        $id       = (int) $giveaway['id'];
        $_SESSION['giveaway_nudge_later'][$id] = Giveaways::waitingWinners($id)['locked'];

        redirect('/giveaways/show?id=' . $id);
    }

    /** "Let them unwrap first": keeps the keys open after all. */
    public static function keepOpen(): void
    {
        Auth::requireLogin();
        Csrf::verify();

        $giveaway = self::posted();
        unset($_SESSION['giveaway_takeback_warn'][(int) $giveaway['id']]);

        flash('success', __('ui.message.giveaway_kept_open'));
        redirect('/giveaways/show?id=' . (int) $giveaway['id']);
    }

    public static function removePrize(): void
    {
        Auth::requireLogin();
        Csrf::verify();

        $giveaway = self::posted();
        $ok = Giveaways::removePrize((int) Auth::id(), (int) ($_POST['prize_id'] ?? 0));

        flash($ok ? 'success' : 'error', __($ok ? 'ui.message.giveaway_prize_removed' : 'ui.message.not_found'));
        redirect('/giveaways/show?id=' . (int) $giveaway['id']);
    }

    /** POST /giveaways/prizes/order — the prizes in the order dragged on the giveaway page (JSON). */
    public static function orderPrizes(): void
    {
        Auth::requireLogin();
        Csrf::verify(true);

        $ok = Giveaways::orderPrizes((int) Auth::id(), (int) ($_POST['id'] ?? 0), array_map('intval', explode(',', (string) ($_POST['order'] ?? ''))));

        json_response(['ok' => $ok], $ok ? 200 : 404);
    }

    /** GET /giveaways/badges — the campaign badges of the user's Twitch channel, for the giveaway form (JSON). */
    public static function badges(): void
    {
        Auth::requireLogin();

        try {
            json_response(['ok' => true, 'badges' => GiveawayBadges::campaign((int) Auth::id())]);
        } catch (UserError $e) {
            json_response(['ok' => false, 'error' => $e->getMessage()], 422);
        }
    }

    /** Records a winner by Twitch name (external result or picked by hand). */
    public static function addWinner(): void
    {
        Auth::requireLogin();
        Csrf::verify();

        $giveaway = self::posted();
        $back     = '/giveaways/show?id=' . (int) $giveaway['id'];
        $prizeId  = filter_input(INPUT_POST, 'prize_id', FILTER_VALIDATE_INT) ?: null;

        try {
            $token = Giveaways::addWinner((int) Auth::id(), (int) $giveaway['id'], (string) ($_POST['login'] ?? ''),
                (string) ($_POST['method'] ?? 'manual'), $prizeId, trim((string) ($_POST['twitch_id'] ?? '')) ?: null);
        } catch (UserError $e) {
            flash('error', $e->getMessage());
            redirect($back);
        }

        flash('success', __('ui.message.winner_added'));
        self::flashLinkPosted(Giveaways::postWinnerLinks($giveaway, [$token]));
        redirect($back);
    }

    /**
     * POST /giveaways/announce — the bot posts the giveaway's announcement
     * in the streamer's chat: how to enter (by chat) and the prize page.
     */
    public static function announce(): void
    {
        Auth::requireLogin();
        Csrf::verify();

        $userId   = (int) Auth::id();
        $giveaway = Giveaways::find($userId, (int) ($_POST['id'] ?? 0));

        if ($giveaway === null || $giveaway['is_direct']) {
            flash('error', __('ui.message.not_found'));
            redirect('/giveaways');
        }

        try {
            ChatBot::post($userId, Giveaways::announcement($giveaway));
            flash('success', __('ui.message.giveaway_posted'));
        } catch (UserError $e) {
            flash('error', $e->getMessage());
        }

        redirect('/giveaways/show?id=' . (int) $giveaway['id']);
    }

    /**
     * GET /giveaways/winners/search?q= — Twitch accounts for the winner
     * picker (JSON): the account with exactly that login first (viewers who
     * never stream are not in Twitch's channel search), then the channels
     * the search finds.
     */
    public static function searchWinner(): void
    {
        Auth::requireLogin();

        if (!Twitch::isConfigured()) {
            json_response(['ok' => false, 'error' => __('ui.message.twitch_unconfigured')], 400);
        }

        $term = trim(ltrim(trim((string) ($_GET['q'] ?? '')), '@'));

        if (mb_strlen($term) < 2) {
            json_response(['ok' => true, 'results' => []]);
        }

        $results = [];

        try {
            if (preg_match('/^[A-Za-z0-9_]{3,25}$/', $term) && ($exact = Twitch::user(strtolower($term), true)) !== null) {
                $results[] = ['ref' => $exact['ref'], 'login' => $exact['login'], 'name' => $exact['name'], 'avatar' => $exact['avatar']];
            }

            foreach (Twitch::search($term) as $found) {
                if (!in_array($found['ref'], array_column($results, 'ref'), true)) {
                    $results[] = ['ref' => $found['ref'], 'login' => $found['login'], 'name' => $found['name'], 'avatar' => $found['avatar']];
                }
            }
        } catch (Throwable $e) {
            ErrorLog::note('twitch winner search: ' . $e->getMessage());
            json_response(['ok' => false, 'error' => __('ui.message.provider_error')], 502);
        }

        json_response(['ok' => true, 'results' => array_slice($results, 0, 10)]);
    }

    /** Draws a winner among the chat entries (only while entering by chat is offered). */
    public static function draw(): void
    {
        Auth::requireLogin();
        Csrf::verify();

        $giveaway = self::posted();
        $back     = '/giveaways/show?id=' . (int) $giveaway['id'];

        if (!Giveaways::chatEntries()) {
            flash('error', __('ui.message.not_found'));
            redirect($back);
        }

        try {
            $result = Giveaways::draw((int) Auth::id(), (int) $giveaway['id']);
        } catch (UserError $e) {
            flash('error', $e->getMessage());
            redirect($back);
        }

        flash('success', sprintf(__('ui.message.winner_drawn'), $result['login']));
        self::flashLinkPosted(Giveaways::postWinnerLinks($giveaway, [$result['token']]));
        redirect($back);
    }

    public static function cancelWinner(): void
    {
        Auth::requireLogin();
        Csrf::verify();

        $giveaway = self::posted();
        $ok = Giveaways::cancelWinner((int) Auth::id(), (int) ($_POST['winner_id'] ?? 0));

        flash($ok ? 'success' : 'error', __($ok ? 'ui.message.winner_cancelled' : 'ui.message.not_found'));
        redirect('/giveaways/show?id=' . (int) $giveaway['id']);
    }

    public static function extendWinner(): void
    {
        Auth::requireLogin();
        Csrf::verify();

        $giveaway = self::posted();
        $ok = Giveaways::extendWinner((int) Auth::id(), (int) ($_POST['winner_id'] ?? 0));

        flash($ok ? 'success' : 'error', __($ok ? 'ui.message.winner_extended' : 'ui.message.not_found'));
        redirect('/giveaways/show?id=' . (int) $giveaway['id']);
    }

    /** Tells whether the bot took the winners' claim links for the chat (nothing when it was not asked to). */
    private static function flashLinkPosted(?bool $posted): void
    {
        if ($posted !== null) {
            flash($posted ? 'success' : 'error', __($posted ? 'ui.message.winner_link_posted' : 'ui.message.winner_link_not_posted'));
        }
    }

    /** The giveaway named by the posted id, or back to the list. */
    private static function posted(): array
    {
        $giveaway = Giveaways::find((int) Auth::id(), (int) ($_POST['id'] ?? 0));

        if ($giveaway === null) {
            flash('error', __('ui.message.not_found'));
            redirect('/giveaways');
        }

        return $giveaway;
    }

    /**
     * Reads and checks the giveaway form; redirects back with a message on
     * a problem.
     *
     * @return array<string, mixed> parameters for the INSERT / UPDATE
     */
    private static function input(string $back, ?int $giveawayId = null, bool $archived = false): array
    {
        $title   = trim((string) ($_POST['title'] ?? ''));
        $keyword = strtolower(trim((string) ($_POST['keyword'] ?? '')));
        $starts  = trim((string) ($_POST['starts_at'] ?? '')) ?: null;
        $ends    = trim((string) ($_POST['ends_at'] ?? '')) ?: null;
        $days    = filter_input(INPUT_POST, 'claim_days', FILTER_VALIDATE_INT);
        $stream  = filter_input(INPUT_POST, 'stream_id', FILTER_VALIDATE_INT) ?: null;

        $error = match (true) {
            $title === '' || mb_strlen($title) > 120                       => 'ui.message.giveaway_bad_title',
            !preg_match('/^[a-z0-9_]{2,20}$/', $keyword)                     => 'ui.message.giveaway_bad_keyword',
            $starts !== null && $ends !== null && strtotime($ends) < strtotime($starts) => 'ui.message.giveaway_bad_dates',
            !is_int($days) || $days < 1 || $days > 365                       => 'ui.message.giveaway_bad_days',
            !in_array($_POST['winner_mode'] ?? '', Giveaways::WINNER_MODES, true),
            !in_array($_POST['entry_method'] ?? '', Giveaways::entryMethods(), true) => 'ui.message.invalid_input',
            default                                                          => null,
        };

        $pdo = Database::connection();

        if ($error === null && !$archived && Giveaways::keywordTaken((int) Auth::id(), $keyword, $giveawayId)) {
            $error = 'ui.message.giveaway_keyword_taken';
        }

        if ($error === null && $stream !== null) {
            $stmt = $pdo->prepare('SELECT 1 FROM streams WHERE id = ? AND user_id = ?');
            $stmt->execute([$stream, Auth::id()]);
            $stream = $stmt->fetchColumn() ? $stream : null;
        }

        $gate   = !empty($_POST['badge_gate']);
        $badges = [];

        if ($error === null) {
            $kept = $giveawayId !== null ? GiveawayBadges::of(['badge_gate' => true] + (Giveaways::find((int) Auth::id(), $giveawayId) ?? [])) : [];

            try {
                $badges = GiveawayBadges::choose((int) Auth::id(), array_map('strval', (array) ($_POST['badges'] ?? [])), $kept);
            } catch (UserError $e) {
                flash('error', $e->getMessage());
                redirect($back);
            }

            if ($gate && $badges === []) {
                $error = 'ui.message.badges_choose';
            }
        }

        if ($error !== null) {
            flash('error', __($error));
            redirect($back);
        }

        return [
            'title'    => $title,
            'keyword'  => $keyword,
            'rules'    => trim((string) ($_POST['rules_note'] ?? '')) ?: null,
            'starts'   => $starts,
            'ends'     => $ends,
            'surprise' => !empty($_POST['is_surprise']) ? 'true' : 'false',
            'postlink' => !empty($_POST['post_winner_link']) ? 'true' : 'false',
            'gate'     => $gate ? 'true' : 'false',
            'roles'    => GiveawayBadges::rolesLiteral((array) ($_POST['badge_roles'] ?? [])),
            'badges'   => json_encode($badges, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            'mode'     => $_POST['winner_mode'],
            'method'   => $_POST['entry_method'],
            'days'     => $days,
            'stream'   => $stream,
            'notes'    => trim((string) ($_POST['notes'] ?? '')) ?: null,
        ];
    }

    /** @return list<array{id:int, title:string, scheduled_start:?string}> planned and live content to link to */
    private static function contentOptions(): array
    {
        $stmt = Database::connection()->prepare(
            "SELECT id, title, scheduled_start FROM streams
              WHERE user_id = ? AND status IN ('planned', 'live')
           ORDER BY scheduled_start NULLS LAST, id DESC LIMIT 200"
        );
        $stmt->execute([Auth::id()]);

        return $stmt->fetchAll();
    }
}
