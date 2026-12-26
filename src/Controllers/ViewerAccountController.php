<?php
declare(strict_types=1);

/**
 * The viewer area beyond prizes: the profile (picture, name, e-mail and
 * its confirmation, username and password, deleting the profile), signing in
 * with a password, and the game profile. A creator sees their own viewer
 * side here too: their name, e-mail and password belong to their creator
 * account, so the profile only points there.
 */
final class ViewerAccountController
{
    /** GET /me */
    public static function profile(): void
    {
        $viewer = self::viewer();

        View::publicPage('viewer/profile', [
            'viewer'  => $viewer,
            'creator' => Auth::check(),
            'mailOn'  => Mailer::ready(),
        ], __('ui.viewer.nav_profile'));
    }

    /** GET /me/game — how the viewer looks in the games, and choosing it. */
    public static function game(): void
    {
        $viewer = self::viewer();
        $games  = [];

        foreach (GameProfiles::games() as $game) {
            $games[] = [
                'name'    => $game,
                'catalog' => GameProfiles::catalog($game),
                'look'    => GameProfiles::lookOf((int) $viewer['id'], $game),
                'chosen'  => GameProfiles::chosen((int) $viewer['id'], $game),
                'owned'   => Cosmetics::owned((int) $viewer['id'], $game),
                'finalePreview' => GameProfiles::previewUrl($game, 'finale'),
                'texts'   => Games::texts($game, Lang::locale()),
                'sprites' => GameProfiles::sprites($game),
            ];
        }

        View::publicPage('viewer/game', ['viewer' => $viewer, 'games' => $games], __('ui.viewer.nav_game'));
    }

    /**
     * POST /me/game — saves how the viewer looks in a game (a creator's
     * own viewer side too: their Twitch login plays in chat like anyone's).
     * "reset" goes back to the game's defaults.
     */
    public static function gameSave(): void
    {
        Csrf::verify();

        $viewer = self::viewer();
        $game   = (string) ($_POST['game'] ?? '');

        if (!in_array($game, GameProfiles::games(), true)) {
            flash('error', __('ui.message.not_found'));
            redirect('/me/game');
        }

        if (!empty($_POST['reset'])) {
            GameProfiles::forget((int) $viewer['id'], $game);
            flash('success', __('ui.viewer_game.reset_done'));
            redirect('/me/game#' . $game);
        }

        $look = [];

        foreach (['melee', 'ranged', 'effect', 'finale_melee', 'finale_ranged', 'scene'] as $slot) {
            if (is_string($_POST[$slot] ?? null) && $_POST[$slot] !== '') {
                $look[$slot] = $_POST[$slot];
            }
        }

        $look += array_intersect_key(GameProfiles::chosen((int) $viewer['id'], $game), ['scene' => true]);
        GameProfiles::save((int) $viewer['id'], $game, $look);
        flash('success', __('ui.viewer_game.saved'));
        redirect('/me/game#' . $game);
    }

    /**
     * GET /me/game/redeem?code=… (or ?key=<vault key> for a creator's own
     * key): what a code holds and whether it can be redeemed, before
     * redeeming it. Anyone can check; redeeming needs a viewer profile,
     * made through Twitch. Failed checks count against guessing.
     */
    public static function check(): void
    {
        $viewer = Viewers::current() ?? (Auth::check() ? Viewers::forCreator((int) Auth::id()) : null);
        $keyId  = filter_input(INPUT_GET, 'key', FILTER_VALIDATE_INT) ?: null;
        $code   = $keyId !== null ? self::keyCode($keyId) : trim((string) ($_GET['code'] ?? ''));
        $back   = '/me/game/redeem?' . ($keyId !== null ? 'key=' . $keyId : 'code=' . rawurlencode($code));
        $result = ['state' => 'invalid', 'game' => null, 'items' => []];
        $wait   = AuthThrottle::wait('cosmetic_code', self::guessSubject($viewer));

        if ($code !== '' && $wait === 0) {
            $result = Cosmetics::inspect($code, $viewer);

            if ($result['state'] === 'invalid') {
                AuthThrottle::record('cosmetic_code', self::guessSubject($viewer), false);
            }
        }

        $game  = $result['game'];
        $items = [];

        foreach ($game === null ? [] : $result['items'] as $item) {
            $look    = Cosmetics::looks($game)[$item['kind']][$item['id']];
            $catalog = Cosmetics::catalogGameIfAny($game, $item['kind'], $item['id']);
            $art     = $catalog === null ? [] : GameImages::artFor(Database::connection(), [$catalog]);
            $items[] = $item + [
                'look'  => $look,
                'art'   => $art !== [] ? GameImages::publicUrl(reset($art)['path'], reset($art)['updated_at'])
                    : ($look['preview'] !== null ? url('/games/' . $game . '/' . $look['preview']) : null),
                'owned' => $viewer !== null && isset(Cosmetics::owned((int) $viewer['id'], $game)[$item['kind']][$item['id']]),
            ];
        }

        View::publicPage('viewer/redeem', [
            'code'      => $keyId !== null ? null : $code,
            'keyId'     => $keyId,
            'state'     => $code === '' ? ($keyId !== null ? 'key_unavailable' : 'empty') : ($wait > 0 ? 'throttled' : $result['state']),
            'wait'      => $wait,
            'game'      => $game,
            'items'     => $items,
            'texts'     => $game === null ? [] : Games::texts($game, Lang::locale()),
            'viewer'    => $viewer,
            'look'      => $viewer !== null && $game !== null ? GameProfiles::lookOf((int) $viewer['id'], $game) : ($game !== null ? GameProfiles::defaults($game) : []),
            'preview'   => $game === null ? null : GameProfiles::previewUrl($game, 'finale'),
            'signIn'    => '/viewer/login?back=' . rawurlencode($back),
            'twitchOff' => $viewer === null && Auth::check(),
        ], __('ui.viewer_game.redeem_title'));
    }

    /**
     * POST /me/game/redeem — redeems, after the check page: the code, or
     * the creator's own vault key (which then counts as used).
     */
    public static function redeem(): void
    {
        Csrf::verify();

        $viewer  = self::viewer();
        $keyId   = filter_input(INPUT_POST, 'key', FILTER_VALIDATE_INT) ?: null;
        $code    = $keyId !== null ? self::keyCode($keyId) : (string) ($_POST['code'] ?? '');
        $subject = self::guessSubject($viewer);

        if ($keyId !== null && $code === '') {
            flash('error', __('ui.viewer_game.state_key_unavailable'));
            redirect('/keys');
        }
        $wait    = AuthThrottle::wait('cosmetic_code', $subject);

        if ($wait > 0) {
            flash('error', AuthThrottle::message($wait));
            redirect('/me/game/redeem');
        }

        try {
            $items = Cosmetics::redeem($viewer, $code);
            AuthThrottle::record('cosmetic_code', $subject, true);

            if ($keyId !== null) {
                Database::connection()->prepare("UPDATE game_keys SET status = 'used', updated_at = now() WHERE id = ? AND user_id = ? AND transfer_item_id IS NULL")->execute([$keyId, Auth::id()]);
            }

            flash('success', sprintf(__('ui.viewer_game.redeemed'), count($items)));
        } catch (UserError $e) {
            AuthThrottle::record('cosmetic_code', $subject, false);
            flash('error', $e->getMessage());
            redirect($keyId !== null ? '/keys' : '/me/game/redeem');
        }

        redirect('/me/game');
    }

    /** Who a code guess counts against: the viewer, else the address. */
    private static function guessSubject(?array $viewer): string
    {
        return $viewer !== null ? 'viewer:' . $viewer['id'] : 'ip:' . client_ip();
    }

    /**
     * The code a creator's own vault key holds, or '' (the check page then
     * says it is not valid): only a cosmetic key not yet spent, not on its
     * way in a transfer, not a giveaway prize and not part of a bundle. A
     * code still sealed from a transfer is revealed (and recorded) as the
     * vault would.
     */
    private static function keyCode(int $keyId): string
    {
        if (!Auth::check()) {
            return '';
        }

        $stmt = Database::connection()->prepare(
            "SELECT k.key_code, k.code_seen FROM game_keys k
              WHERE k.id = ? AND k.user_id = ? AND k.cosmetic_code_id IS NOT NULL AND k.status IN ('available', 'for_giveaway')
                AND k.transfer_item_id IS NULL AND k.bundle_id IS NULL
                AND NOT " . Giveaways::inPrizeSql('k') . " AND NOT " . Cosmetics::redeemedSql('k')
        );
        $stmt->execute([$keyId, Auth::id()]);
        $key = $stmt->fetch();

        try {
            if ($key === false) {
                return '';
            }

            return (string) ($key['code_seen'] ? Vault::decryptCode((int) Auth::id(), (string) $key['key_code']) : KeyTransfers::revealSealed((int) Auth::id(), $keyId));
        } catch (VaultLocked) {
            flash('error', __('ui.message.gift_vault_locked'));
            redirect('/keys');
        }
    }

    /** POST /me/game/public — turns the public profile (/player?u=login) on or off. */
    public static function publicProfile(): void
    {
        Csrf::verify();

        $viewer = self::viewer();
        $on     = ($_POST['public'] ?? '') === '1';
        Database::connection()->prepare('UPDATE viewers SET public_profile = ? WHERE id = ?')->execute([$on ? 'true' : 'false', $viewer['id']]);

        flash('success', __($on ? 'ui.viewer_game.public_enabled' : 'ui.viewer_game.public_disabled'));
        redirect('/me/public');
    }

    /** GET /me/clips — making clips with !clip: the permission on Twitch, the channels, the latest clips. */
    public static function clips(): void
    {
        if (!ViewerClips::enabled()) {
            error_page(404);
        }

        $viewer = self::viewer();

        View::publicPage('viewer/clips', [
            'viewer'   => $viewer,
            'auth'     => ViewerClips::authorization($viewer),
            'channels' => ViewerClips::channels($viewer),
            'recent'   => ViewerClips::recent($viewer),
            'twitch'   => Twitch::isConfigured(),
        ], __('ui.viewer_clips.title'));
    }

    /** GET /me/clips/authorize — to Twitch, to allow StreamOrg to create clips as the viewer. */
    public static function clipsAuthorize(): void
    {
        if (!ViewerClips::enabled()) {
            error_page(404);
        }

        self::viewer();

        if (!Twitch::isConfigured()) {
            flash('error', __('ui.message.twitch_not_configured'));
            redirect('/me/clips');
        }

        header('Location: ' . ViewerClips::authorizeUrl());
        exit;
    }

    /** Twitch's answer to the clip permission, handed over by the shared callback. */
    public static function clipsCallback(string $code): never
    {
        $viewer = self::viewer();

        try {
            ViewerClips::complete($viewer, $code);
            flash('success', __('ui.viewer_clips.authorized'));
        } catch (UserError $e) {
            flash('error', $e->getMessage());
        }

        redirect('/me/clips');
    }

    /** POST /me/clips/revoke — takes the clip permission back. */
    public static function clipsRevoke(): void
    {
        Csrf::verify();
        ViewerClips::revoke(self::viewer());
        flash('success', __('ui.viewer_clips.revoked'));
        redirect('/me/clips');
    }

    /** GET /me/public — the public page's settings: on or off, its link, the background. */
    public static function publicEditor(): void
    {
        $viewer = self::viewer();

        View::publicPage('viewer/public_edit', [
            'viewer'     => $viewer,
            'background' => ViewerBackgrounds::of($viewer),
        ], __('ui.viewer_public.title'));
    }

    /** POST /me/public/background — a new image (with where it sits), or moving the one there. */
    public static function background(): void
    {
        Csrf::verify();

        $viewer = self::viewer();
        $x      = (float) ($_POST['x'] ?? 50);
        $y      = (float) ($_POST['y'] ?? 50);
        $zoom   = (float) ($_POST['zoom'] ?? 1);

        try {
            if (!empty($_POST['remove'])) {
                ViewerBackgrounds::remove($viewer);
                flash('success', __('ui.viewer_public.background_removed'));
            } elseif (isset($_FILES['image']) && ($_FILES['image']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
                ViewerBackgrounds::store($viewer, $_FILES['image'], $x, $y, $zoom);
                flash('success', __('ui.viewer_public.background_saved'));
            } else {
                ViewerBackgrounds::adjust($viewer, $x, $y, $zoom);
                flash('success', __('ui.message.saved'));
            }
        } catch (UserError $e) {
            flash('error', $e->getMessage());
        }

        redirect('/me/public#background');
    }

    /** GET /player?u=login — a viewer's public profile, when they turned it on. */
    public static function player(): void
    {
        $login = mb_strtolower(trim((string) ($_GET['u'] ?? ''), " @\t"));
        $stmt  = Database::connection()->prepare(
            'SELECT * FROM viewers WHERE lower(twitch_login) = ? AND public_profile ORDER BY last_login_at DESC NULLS LAST LIMIT 1'
        );
        $stmt->execute([$login]);
        $viewer = preg_match('/^[a-z0-9_]{1,25}$/', $login) ? $stmt->fetch() : false;

        if ($viewer === false) {
            error_page(404);
        }

        $games = [];

        foreach (GameProfiles::games() as $game) {
            $games[] = [
                'name'     => $game,
                'catalog'  => GameProfiles::catalog($game),
                'owned'    => Cosmetics::owned((int) $viewer['id'], $game),
                'settings' => Cosmetics::settings($game),
                'finalePreview' => GameProfiles::previewUrl($game, 'finale'),
                'look'     => GameProfiles::lookOf((int) $viewer['id'], $game),
                'texts'    => Games::texts($game, Lang::locale()),
                'sprites'  => GameProfiles::sprites($game),
            ];
        }

        View::publicPage('viewer/player', ['viewer' => $viewer, 'games' => $games], ViewerAccounts::nameOf($viewer));
    }

    /** POST /me/name */
    public static function name(): void
    {
        $viewer = self::ownViewer();

        try {
            ViewerAccounts::rename($viewer, (string) ($_POST['name'] ?? ''));
            flash('success', __('ui.message.saved'));
        } catch (UserError $e) {
            flash('error', $e->getMessage());
        }

        redirect('/me');
    }

    /** POST /me/avatar — uploads the viewer's picture. */
    public static function avatar(): void
    {
        $viewer = self::ownViewer();
        $file   = $_FILES['avatar'] ?? null;

        if (!is_array($file) || ($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK || !is_uploaded_file($file['tmp_name'])) {
            flash('error', __(($file['error'] ?? null) === UPLOAD_ERR_INI_SIZE || ($file['error'] ?? null) === UPLOAD_ERR_FORM_SIZE
                ? 'ui.message.avatar_too_big' : 'ui.message.avatar_not_image'));
            redirect('/me');
        }

        try {
            Avatars::storeViewer((int) $viewer['id'], (string) file_get_contents($file['tmp_name']));
            flash('success', __('ui.message.avatar_saved'));
        } catch (UserError $e) {
            flash('error', $e->getMessage());
        }

        redirect('/me');
    }

    /** POST /me/avatar/twitch — copies the viewer's Twitch picture. */
    public static function avatarFromTwitch(): void
    {
        $viewer = self::ownViewer();

        try {
            Avatars::viewerFromTwitch($viewer);
            flash('success', __('ui.message.avatar_from_twitch'));
        } catch (UserError $e) {
            flash('error', $e->getMessage());
        }

        redirect('/me');
    }

    /** POST /me/avatar/remove */
    public static function avatarRemove(): void
    {
        $viewer = self::ownViewer();

        Avatars::removeViewer((int) $viewer['id']);
        flash('success', __('ui.message.avatar_removed'));
        redirect('/me');
    }

    /** POST /me/email — sets or changes the e-mail and sends its confirmation. */
    public static function email(): void
    {
        $viewer = self::ownViewer();

        try {
            $sent = ViewerAccounts::setEmail($viewer, (string) ($_POST['email'] ?? ''));
            flash('success', __($sent ? 'ui.viewer_account.email_sent' : 'ui.message.saved'));
        } catch (UserError $e) {
            flash('error', $e->getMessage());
        }

        redirect('/me');
    }

    /** POST /me/email/resend */
    public static function resend(): void
    {
        $viewer = self::ownViewer();
        $sent   = $viewer['email_verified_at'] === null && ViewerAccounts::sendConfirmation($viewer);
        $why    = Mailer::ready() && !ViewerAccounts::maySend((int) $viewer['id']) ? 'ui.viewer_account.error_too_many' : 'ui.message.email_not_queued';

        flash($sent ? 'success' : 'error', __($sent ? 'ui.viewer_account.email_sent' : $why));
        redirect('/me');
    }

    /** GET /viewer/email/verify?t= — the link from the confirmation e-mail. */
    public static function verify(): void
    {
        $viewerId = ViewerAccounts::confirm((string) ($_GET['t'] ?? ''));

        if ($viewerId === null) {
            flash('error', __('ui.message.email_link_invalid'));
            redirect(Viewers::current() !== null ? '/me' : '/login?as=viewer');
        }

        flash('success', __('ui.viewer_account.email_confirmed'));
        redirect(Viewers::current() !== null ? '/me#login' : '/login?as=viewer');
    }

    /** POST /me/login — username and password for signing in without Twitch. */
    public static function login(): void
    {
        $viewer = self::ownViewer();

        try {
            if (!empty($_POST['remove'])) {
                ViewerAccounts::clearLogin($viewer);
                flash('success', __('ui.viewer_account.login_removed'));
            } else {
                ViewerAccounts::setLogin($viewer, (string) ($_POST['username'] ?? ''), (string) ($_POST['password'] ?? ''), (string) ($_POST['confirm_password'] ?? ''));
                flash('success', __('ui.viewer_account.login_saved'));
            }
        } catch (UserError $e) {
            flash('error', $e->getMessage());
        }

        redirect('/me#login');
    }

    /** POST /viewer/signin — a viewer signs in with their username (or e-mail) and password. */
    public static function signIn(): void
    {
        Csrf::verifySignIn(Viewers::current() !== null, '/prizes', '/login?as=viewer&expired=1');

        $who     = trim((string) ($_POST['who'] ?? ''));
        $subject = ViewerAccounts::guessSubject($who);
        $wait    = AuthThrottle::wait('viewer', $subject);

        if ($wait > 0) {
            flash('error', AuthThrottle::message($wait));
            redirect('/login?as=viewer');
        }

        $viewer = ViewerAccounts::check($who, (string) ($_POST['password'] ?? ''));
        AuthThrottle::record('viewer', $subject, $viewer !== null);

        if ($viewer === null) {
            flash('error', __('ui.message.login_failed'));
            redirect('/login?as=viewer');
        }

        SecurityLog::forgetTyped((string) ($_POST['password'] ?? ''));
        Viewers::signIn((int) $viewer['id']);
        redirect('/prizes');
    }

    /** The viewer whose area this is: a signed-in viewer, or a creator's own viewer side. */
    private static function viewer(): array
    {
        $viewer = Viewers::current();

        if ($viewer === null && Auth::check()) {
            $viewer = Viewers::forCreator((int) Auth::id());
        }

        if ($viewer === null) {
            redirect(Auth::check() ? '/profile' : '/login?as=viewer');
        }

        return $viewer;
    }

    /** A signed-in viewer (not a creator: their account is managed in their creator profile), for changes. */
    private static function ownViewer(): array
    {
        Csrf::verify();

        $viewer = Viewers::current();

        if ($viewer === null) {
            redirect(Auth::check() ? '/profile' : '/login?as=viewer');
        }

        return $viewer;
    }
}
