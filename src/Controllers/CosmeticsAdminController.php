<?php
declare(strict_types=1);

/**
 * Administration → Game looks: how each look of a hosted game is had (free
 * for everybody or not, and how to get it), giving looks to a viewer and
 * taking them back, and codes that give looks when redeemed.
 */
final class CosmeticsAdminController
{
    /** GET /admin/cosmetics?tab=items|grants|codes[&u=login] */
    public static function index(): void
    {
        Auth::requireAdmin();

        $games  = GameProfiles::games();
        $game   = in_array($_GET['game'] ?? '', $games, true) ? (string) $_GET['game'] : ($games[0] ?? '');
        $login  = mb_strtolower(trim((string) ($_GET['u'] ?? ''), " @\t"));
        $viewer = null;

        if ($login !== '') {
            $stmt = Database::connection()->prepare('SELECT * FROM viewers WHERE lower(twitch_login) = ? ORDER BY last_login_at DESC NULLS LAST LIMIT 1');
            $stmt->execute([$login]);
            $viewer = $stmt->fetch() ?: null;
        }

        View::render('admin/cosmetics', [
            'games'    => $games,
            'game'     => $game,
            'tab'      => in_array($_GET['tab'] ?? '', ['items', 'grants', 'codes'], true) ? (string) $_GET['tab'] : ($login !== '' ? 'grants' : 'items'),
            'looks'    => $game === '' ? [] : Cosmetics::looks($game),
            'settings' => $game === '' ? [] : Cosmetics::settings($game),
            'texts'    => $game === '' ? [] : Games::texts($game, Lang::locale()),
            'login'    => $login,
            'viewer'   => $viewer,
            'grants'   => $viewer === null ? [] : Cosmetics::grantsOf((int) $viewer['id']),
            'owned'    => $viewer === null || $game === '' ? null : Cosmetics::owned((int) $viewer['id'], $game),
            'codes'    => Cosmetics::codes(),
            'created'  => self::takeCreated(),
        ], __('ui.cosmetics.title'));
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

        redirect('/admin/cosmetics?' . http_build_query(['tab' => 'grants', 'game' => $game, 'u' => $viewer['twitch_login']]));
    }

    /** POST /admin/cosmetics/revoke — takes a look back from a viewer. */
    public static function revoke(): void
    {
        Auth::requireAdmin();
        Csrf::verify();

        [$viewer, $game] = self::viewerAndGame();
        [$kind, $id] = array_pad(explode(':', (string) ($_POST['item'] ?? ''), 2), 2, '');
        Cosmetics::revoke((int) $viewer['id'], $game, $kind, $id);

        flash('success', __('ui.cosmetics.revoked'));
        redirect('/admin/cosmetics?' . http_build_query(['tab' => 'grants', 'game' => $game, 'u' => $viewer['twitch_login']]));
    }

    /**
     * POST /admin/cosmetics/codes — makes redeemable codes: shown once, or
     * delivered as single-use keys (one per look) into an account's vault.
     */
    public static function createCodes(): void
    {
        Auth::requireAdmin();
        Csrf::verify();

        $game    = (string) ($_POST['game'] ?? '');
        $expires = self::endOfDay(trim((string) ($_POST['expires_at'] ?? '')));

        try {
            if (($_POST['deliver'] ?? '') === 'vault') {
                $made = Cosmetics::deliverCodes($game, array_map('strval', (array) ($_POST['items'] ?? [])), max(1, min(500, (int) ($_POST['count'] ?? 1))),
                    $expires, (string) ($_POST['note'] ?? ''), (int) Auth::id(), (string) ($_POST['account'] ?? ''));
                flash('success', sprintf(__('ui.cosmetics.delivered'), $made, (string) ($_POST['account'] ?? '')));
                redirect('/admin/cosmetics?' . http_build_query(['tab' => 'codes', 'game' => $game]));
            }

            $codes = Cosmetics::createCodes($game, array_map('strval', (array) ($_POST['items'] ?? [])),
                (int) ($_POST['count'] ?? 1), (int) ($_POST['max_uses'] ?? 1), $expires,
                (string) ($_POST['note'] ?? ''), (int) Auth::id());
            $_SESSION['cosmetic_codes_created'] = ['at' => time(), 'codes' => Crypto::encrypt((string) json_encode($codes))];
            flash('success', sprintf(__('ui.cosmetics.codes_created'), count($codes)));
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
        redirect('/admin/cosmetics?' . http_build_query(['tab' => 'grants', 'game' => $game, 'u' => $viewer['twitch_login']]));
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
