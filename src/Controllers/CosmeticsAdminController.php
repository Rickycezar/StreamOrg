<?php
declare(strict_types=1);

/**
 * Administration → Game looks: how each look of a hosted game is had (free
 * for everybody or not, and how to get it), a page per viewer with their
 * looks and history (giving more, taking some back), codes that give looks
 * when redeemed (shown once, as vault keys, or as prize links for a Twitch
 * login), and giving looks to everybody who fits some criteria.
 */
final class CosmeticsAdminController
{
    /** GET /admin/cosmetics?tab=items|grants|codes|everybody[&u=login] — a login found goes to its viewer page. */
    public static function index(): void
    {
        Auth::requireAdmin();

        $games = GameProfiles::games();
        $game  = in_array($_GET['game'] ?? '', $games, true) ? (string) $_GET['game'] : ($games[0] ?? '');
        $login = mb_strtolower(trim((string) ($_GET['u'] ?? ''), " @\t"));

        if ($login !== '' && ($viewer = self::viewerByLogin($login)) !== null) {
            redirect('/admin/cosmetics/viewer?' . http_build_query(['id' => $viewer['id'], 'game' => $game]));
        }

        View::render('admin/cosmetics', [
            'games'    => $games,
            'game'     => $game,
            'tab'      => in_array($_GET['tab'] ?? '', ['items', 'grants', 'codes', 'everybody'], true) ? (string) $_GET['tab'] : ($login !== '' ? 'grants' : 'items'),
            'looks'    => $game === '' ? [] : Cosmetics::looks($game),
            'free'     => $game === '' ? [] : Cosmetics::owned(null, $game),
            'tied'     => $game === '' ? [] : GameProfiles::heroFinales($game),
            'settings' => $game === '' ? [] : Cosmetics::settings($game),
            'texts'    => $game === '' ? [] : Games::texts($game, Lang::locale()),
            'login'    => $login,
            'codes'    => Cosmetics::codes(),
            'scheduled' => $game === '' ? [] : LookGifts::scheduled($game),
            'created'  => self::takeCreated(),
            'links'    => self::takeLinks(),
        ], __('ui.cosmetics.title'));
    }

    /** GET /admin/cosmetics/viewer?id= — one viewer's looks (each game), to give more or take some back, and their history. */
    public static function viewer(): void
    {
        Auth::requireAdmin();

        $stmt = Database::connection()->prepare('SELECT v.*, u.username AS creator FROM viewers v LEFT JOIN users u ON u.id = v.user_id WHERE v.id = ?');
        $stmt->execute([filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT) ?: 0]);
        $viewer = $stmt->fetch();

        if ($viewer === false) {
            error_page(404);
        }

        $games = [];

        foreach (GameProfiles::games() as $game) {
            $games[$game] = [
                'looks' => Cosmetics::looks($game),
                'free'  => Cosmetics::owned(null, $game),
                'tied'  => GameProfiles::heroFinales($game),
                'owned' => Cosmetics::owned((int) $viewer['id'], $game),
                'texts' => Games::texts($game, Lang::locale()),
            ];
        }

        View::render('admin/cosmetic_viewer', [
            'viewer'  => $viewer,
            'games'   => $games,
            'grants'  => Cosmetics::grantsOf((int) $viewer['id']),
            'history' => Cosmetics::logOf((int) $viewer['id'], (string) $viewer['twitch_login']),
        ], '@' . $viewer['twitch_login']);
    }

    /**
     * GET /admin/cosmetics/lookup?type=viewer|account|channel&q= — suggestions
     * for a login field: viewers (and chatters) by Twitch login, accounts by
     * username, or streamers connected to Twitch.
     */
    public static function lookup(): void
    {
        Auth::requireAdmin();
        header('Cache-Control: no-store');

        $q    = mb_strtolower(trim((string) ($_GET['q'] ?? ''), " @\t"));
        $like = str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $q) . '%';
        $pdo  = Database::connection();

        if ($q === '') {
            json_response(['ok' => true, 'items' => []]);
        }

        $sql = match ((string) ($_GET['type'] ?? 'viewer')) {
            'account' => "SELECT username AS value, coalesce(display_name, '') AS label FROM users WHERE is_active AND lower(username) LIKE ? ORDER BY lower(username) LIMIT 12",
            'channel' => "SELECT u.username AS value, '@' || c.twitch_login AS label FROM users u JOIN twitch_connections c ON c.user_id = u.id
                           WHERE u.is_active AND (lower(u.username) LIKE ? OR lower(c.twitch_login) LIKE ?) ORDER BY lower(c.twitch_login) LIMIT 12",
            default   => "SELECT value, max(label) AS label FROM (
                              SELECT twitch_login AS value, coalesce(display_name, '') AS label FROM viewers WHERE lower(twitch_login) LIKE ?
                              UNION ALL SELECT login, coalesce(display_name, '') FROM chat_viewers WHERE lower(login) LIKE ?
                          ) s GROUP BY value ORDER BY lower(value) LIMIT 12",
        };
        $stmt = $pdo->prepare($sql);
        $stmt->execute(substr_count($sql, '?') === 2 ? [$like, $like] : [$like]);

        json_response(['ok' => true, 'items' => $stmt->fetchAll()]);
    }

    /** POST /admin/cosmetics/audience — how many viewers fit the criteria now (JSON), before giving. */
    public static function audience(): void
    {
        Auth::requireAdmin();
        Csrf::verify(json: true);

        try {
            $ids = LookGifts::audience(array_map('strval', (array) ($_POST['criteria'] ?? [])), (string) ($_POST['match'] ?? 'all'), (string) ($_POST['channel'] ?? ''));
            json_response(['ok' => true, 'count' => count($ids), 'text' => sprintf(__('ui.cosmetics.audience_count'), count($ids))]);
        } catch (UserError $e) {
            json_response(['ok' => false, 'error' => $e->getMessage()], 422);
        }
    }

    /**
     * POST /admin/cosmetics/bulk — gives looks to everybody who fits the
     * criteria now, or, with a release moment, schedules the gift: who
     * fits is worked out at that moment (LookGifts::releaseDue).
     */
    public static function bulk(): void
    {
        Auth::requireAdmin();
        Csrf::verify();

        $game = (string) ($_POST['game'] ?? '');

        try {
            $releaseAt = self::releaseAt((string) ($_POST['release_at'] ?? ''));
            $items     = array_map('strval', (array) ($_POST['items'] ?? []));
            $criteria  = array_map('strval', (array) ($_POST['criteria'] ?? []));
            $match     = (string) ($_POST['match'] ?? 'all');
            $channel   = (string) ($_POST['channel'] ?? '');

            if ($releaseAt === null) {
                $done = LookGifts::giveToMany($game, $items, $criteria, $match, $channel, (int) Auth::id());
                flash('success', sprintf(__('ui.cosmetics.bulk_done'), $done['people'], $done['given']));
            } else {
                $today = LookGifts::schedule($game, $items, $criteria, $match, $channel, (int) Auth::id(), $releaseAt);
                flash('success', sprintf(__('ui.cosmetics.bulk_scheduled'), fmt_datetime($releaseAt->format(DATE_ATOM)), $today));
            }
        } catch (UserError $e) {
            flash('error', $e->getMessage());
        }

        redirect('/admin/cosmetics?' . http_build_query(['tab' => 'everybody', 'game' => $game]));
    }

    /**
     * The release moment typed in the form (the administrator's time
     * zone), or null for "now". Only the future, up to a year ahead.
     *
     * @throws UserError
     */
    private static function releaseAt(string $value): ?DateTimeImmutable
    {
        if (trim($value) === '') {
            return null;
        }

        $at = DateTimeImmutable::createFromFormat('!Y-m-d\TH:i', trim($value));

        if ($at === false || $at <= new DateTimeImmutable() || $at > new DateTimeImmutable('+1 year')) {
            throw new UserError(__('ui.cosmetics.release_invalid'));
        }

        return $at;
    }

    /** POST /admin/cosmetics/schedule/cancel — a scheduled gift that will not be given. */
    public static function cancelScheduled(): void
    {
        Auth::requireAdmin();
        Csrf::verify();

        $game = (string) ($_POST['game'] ?? '');
        $cancelled = LookGifts::cancelScheduled((int) ($_POST['id'] ?? 0));
        flash($cancelled ? 'success' : 'error', __($cancelled ? 'ui.cosmetics.schedule_cancelled' : 'ui.cosmetics.schedule_not_waiting'));

        redirect('/admin/cosmetics?' . http_build_query(['tab' => 'everybody', 'game' => $game]));
    }

    /** GET /admin/cosmetics/code?id= — a code's history. */
    public static function code(): void
    {
        Auth::requireAdmin();

        $id   = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT) ?: 0;
        $stmt = Database::connection()->prepare('SELECT * FROM cosmetic_codes WHERE id = ?');
        $stmt->execute([$id]);
        $code = $stmt->fetch();

        if ($code === false) {
            error_page(404);
        }

        $game = (string) $code['game'];

        View::render('admin/cosmetic_code', [
            'code'    => $code,
            'history' => Cosmetics::history($id),
            'looks'   => Cosmetics::looks($game),
            'texts'   => Games::texts($game, Lang::locale()),
        ], __('ui.cosmetics.history'));
    }

    /** POST /admin/cosmetics/item — free or not, and how to get it. */
    public static function item(): void
    {
        Auth::requireAdmin();
        Csrf::verify();

        $game = (string) ($_POST['game'] ?? '');
        [$kind, $id] = array_pad(explode(':', (string) ($_POST['item'] ?? ''), 2), 2, '');

        try {
            Cosmetics::configure($game, $kind, $id, !empty($_POST['free']), (string) ($_POST['condition_pt'] ?? ''), (string) ($_POST['condition_en'] ?? ''), (int) Auth::id());
            flash('success', __('ui.message.saved'));
        } catch (UserError $e) {
            flash('error', $e->getMessage());
        }

        redirect('/admin/cosmetics?' . http_build_query(['tab' => 'items', 'game' => $game]) . '#item-' . $kind . '-' . $id);
    }

    /** POST /admin/cosmetics/grant — gives a viewer looks. */
    public static function grant(): void
    {
        Auth::requireAdmin();
        Csrf::verify();

        [$viewer, $game] = self::viewerAndGame();
        $given = 0;

        try {
            foreach ((array) ($_POST['items'] ?? []) as $item) {
                [$kind, $id] = array_pad(explode(':', (string) $item, 2), 2, '');
                $given += Cosmetics::grant((int) $viewer['id'], $game, $kind, $id, 'admin', null, (int) Auth::id()) ? 1 : 0;
            }

            flash('success', sprintf(__('ui.cosmetics.granted'), $given));
        } catch (UserError $e) {
            flash('error', $e->getMessage());
        }

        redirect('/admin/cosmetics/viewer?' . http_build_query(['id' => $viewer['id']]) . '#game-' . $game);
    }

    /** POST /admin/cosmetics/revoke — takes a look back from a viewer. */
    public static function revoke(): void
    {
        Auth::requireAdmin();
        Csrf::verify();

        [$viewer, $game] = self::viewerAndGame();
        [$kind, $id] = array_pad(explode(':', (string) ($_POST['item'] ?? ''), 2), 2, '');
        Cosmetics::revoke((int) $viewer['id'], $game, $kind, $id, (int) Auth::id());

        flash('success', __('ui.cosmetics.revoked'));
        redirect('/admin/cosmetics/viewer?' . http_build_query(['id' => $viewer['id']]) . '#game-' . $game);
    }

    /**
     * POST /admin/cosmetics/codes — makes redeemable codes: shown once,
     * delivered as single-use keys (one per look) into an account's vault,
     * or given from that vault to a Twitch login as prize links.
     */
    public static function createCodes(): void
    {
        Auth::requireAdmin();
        Csrf::verify();

        $game    = (string) ($_POST['game'] ?? '');
        $expires = self::endOfDay(trim((string) ($_POST['expires_at'] ?? '')));

        try {
            if (($_POST['deliver'] ?? '') === 'prize') {
                $links = LookGifts::prizeLinks($game, array_map('strval', (array) ($_POST['items'] ?? [])), (string) ($_POST['login'] ?? ''),
                    filter_input(INPUT_POST, 'claim_days', FILTER_VALIDATE_INT) ?: 30, $expires, (string) ($_POST['note'] ?? ''), (int) Auth::id(), (string) ($_POST['account'] ?? ''));
                $_SESSION['cosmetic_links_created'] = ['at' => time(), 'login' => ltrim(trim((string) ($_POST['login'] ?? '')), '@'), 'links' => Crypto::encrypt((string) json_encode($links))];
                flash('success', sprintf(__('ui.cosmetics.prizes_made'), count($links)));
                redirect('/admin/cosmetics?' . http_build_query(['tab' => 'codes', 'game' => $game]));
            }

            if (($_POST['deliver'] ?? '') === 'vault') {
                $made = count(Cosmetics::deliverCodes($game, array_map('strval', (array) ($_POST['items'] ?? [])), max(1, min(500, (int) ($_POST['count'] ?? 1))),
                    $expires, (string) ($_POST['note'] ?? ''), (int) Auth::id(), (string) ($_POST['account'] ?? '')));
                flash('success', sprintf(__('ui.cosmetics.delivered'), $made, (string) ($_POST['account'] ?? '')));
                redirect('/admin/cosmetics?' . http_build_query(['tab' => 'codes', 'game' => $game]));
            }

            $codes = Cosmetics::createCodes($game, array_map('strval', (array) ($_POST['items'] ?? [])),
                (int) ($_POST['count'] ?? 1), (int) ($_POST['max_uses'] ?? 1), $expires,
                (string) ($_POST['note'] ?? ''), (int) Auth::id());
            $_SESSION['cosmetic_codes_created'] = ['at' => time(), 'codes' => Crypto::encrypt((string) json_encode($codes))];
            flash('success', sprintf(__('ui.cosmetics.codes_created'), count($codes)));
        } catch (VaultLocked) {
            flash('error', __('ui.cosmetics.error_private_vault'));
        } catch (UserError $e) {
            flash('error', $e->getMessage());
        }

        redirect('/admin/cosmetics?' . http_build_query(['tab' => 'codes', 'game' => $game]));
    }

    /** POST /admin/cosmetics/background-remove — takes down a viewer's public page background. */
    public static function removeBackground(): void
    {
        Auth::requireAdmin();
        Csrf::verify();

        [$viewer, $game] = self::viewerAndGame();
        ViewerBackgrounds::remove($viewer);

        flash('success', __('ui.viewer_public.background_removed'));
        redirect('/admin/cosmetics/viewer?' . http_build_query(['id' => $viewer['id']]));
    }

    /** POST /admin/cosmetics/codes/disable */
    public static function disableCode(): void
    {
        Auth::requireAdmin();
        Csrf::verify();

        $ok = Cosmetics::disableCode(filter_input(INPUT_POST, 'id', FILTER_VALIDATE_INT) ?: 0);
        flash($ok ? 'success' : 'error', __($ok ? 'ui.cosmetics.code_disabled' : 'ui.message.not_found'));
        redirect('/admin/cosmetics?tab=codes');
    }

    /**
     * A code's last day (Y-m-d from the form) as its last second in the
     * admin's own timezone, so it ends at their midnight; null without one,
     * text that is not a date (refused) when it is not one.
     */
    private static function endOfDay(string $date): ?string
    {
        if ($date === '') {
            return null;
        }

        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
            return 'not a date';
        }

        $zone = new DateTimeZone((string) (Auth::user()['timezone'] ?? Config::get('app.timezone', 'UTC')));

        return (new DateTimeImmutable($date . ' 23:59:59', $zone))->format(DATE_ATOM);
    }

    /**
     * The codes just made, to show once: kept encrypted in the session
     * until the page shows them, and dropped unshown after ten minutes.
     *
     * @return ?list<string>
     */
    private static function takeCreated(): ?array
    {
        $kept = $_SESSION['cosmetic_codes_created'] ?? null;
        unset($_SESSION['cosmetic_codes_created']);

        if (!is_array($kept) || time() - (int) ($kept['at'] ?? 0) > 600) {
            return null;
        }

        $codes = json_decode((string) Crypto::decrypt((string) ($kept['codes'] ?? '')), true);

        return is_array($codes) ? array_values(array_map('strval', $codes)) : null;
    }

    /**
     * The prize links just made, to show once (like the codes).
     *
     * @return ?array{login: string, links: list<array{item: string, link: string}>}
     */
    private static function takeLinks(): ?array
    {
        $kept = $_SESSION['cosmetic_links_created'] ?? null;
        unset($_SESSION['cosmetic_links_created']);

        if (!is_array($kept) || time() - (int) ($kept['at'] ?? 0) > 600) {
            return null;
        }

        $links = json_decode((string) Crypto::decrypt((string) ($kept['links'] ?? '')), true);

        return is_array($links) ? ['login' => (string) ($kept['login'] ?? ''), 'links' => $links] : null;
    }

    private static function viewerByLogin(string $login): ?array
    {
        $stmt = Database::connection()->prepare('SELECT * FROM viewers WHERE lower(twitch_login) = ? ORDER BY last_login_at DESC NULLS LAST LIMIT 1');
        $stmt->execute([$login]);

        return $stmt->fetch() ?: null;
    }

    /** @return array{0: array, 1: string} the viewer and game a grant form is about */
    private static function viewerAndGame(): array
    {
        $stmt = Database::connection()->prepare('SELECT * FROM viewers WHERE id = ?');
        $stmt->execute([filter_input(INPUT_POST, 'viewer_id', FILTER_VALIDATE_INT) ?: 0]);
        $viewer = $stmt->fetch();
        $game   = (string) ($_POST['game'] ?? '');

        if ($viewer === false || !in_array($game, GameProfiles::games(), true)) {
            flash('error', __('ui.message.not_found'));
            redirect('/admin/cosmetics?tab=grants');
        }

        return [$viewer, $game];
    }
}
