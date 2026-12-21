<?php
declare(strict_types=1);

/**
 * The viewer side: claim links, Twitch sign-in for viewers, "My prizes",
 * deleting a viewer profile, and the privacy page. None of this needs a
 * StreamOrg account; see Viewers and Giveaways.
 */
final class ViewerController
{
    /** GET /claim?t=… — the page behind a winner's link. */
    public static function claim(): void
    {
        $token = (string) ($_GET['t'] ?? '');
        $claim = Giveaways::claimByToken($token);

        if ($claim !== null) {
            $private = Giveaways::needsCopies((int) $claim['giveaway']['user_id']);

            $claim['reserved'] = Giveaways::reservedPrize($claim['giveaway'], $claim['winner']);
            $claim['locked']   = $private && array_filter($claim['prizes'], static fn (array $p): bool => !$p['ready']) !== [];
            $claim['why']      = $claim['giveaway']['copies_taken_back_at'] !== null ? 'protected' : 'preparing';
        }

        $viewer = self::viewer();

        if ($claim !== null) {
            $claim['vault'] = $viewer !== null && (string) $viewer['twitch_user_id'] === (string) $claim['winner']['twitch_user_id']
                && Giveaways::vaultFor(Auth::user(), $claim['winner']);
        }

        if ($claim !== null && $claim['winner']['claimed_at'] !== null && $viewer !== null
            && (string) $viewer['twitch_user_id'] === (string) $claim['winner']['twitch_user_id']) {
            $claim['claimed'] = Giveaways::claimedPrize($claim['winner']);
        }

        View::publicPage('viewer/claim', [
            'token'      => $token,
            'claim'      => $claim,
            'viewer'     => $viewer,
            'celebrate'  => self::takeCelebration($token),
        ], __('ui.viewer.claim_title'));
    }

    /** POST /claim — redeems the prize (the chosen one in "winner picks" mode). */
    public static function redeem(): void
    {
        Csrf::verify();

        $token  = (string) ($_POST['t'] ?? '');
        $back   = '/claim?t=' . rawurlencode($token);
        $viewer = self::viewer();

        if ($viewer === null) {
            redirect('/viewer/login?back=' . rawurlencode($back));
        }

        try {
            $code = Giveaways::claim($token, $viewer, filter_input(INPUT_POST, 'prize_id', FILTER_VALIDATE_INT) ?: null);
        } catch (UserError $e) {
            flash('error', $e->getMessage());
            redirect($back);
        }

        if ($code === null) {
            flash('success', __('ui.viewer.reserved_flash'));
            redirect($back);
        }

        $_SESSION['claim_celebrate'] = hash('sha256', $token);

        redirect($back);
    }

    /**
     * POST /claim/answer — the winner's answer to a custom prize's
     * question, kept sealed for the streamer, who gets a notice (never the
     * answer itself: notices are stored as plain text).
     */
    public static function answer(): void
    {
        Csrf::verify();

        $token  = (string) ($_POST['t'] ?? '');
        $back   = '/claim?t=' . rawurlencode($token);
        $viewer = self::viewer();

        if ($viewer === null) {
            redirect('/viewer/login?back=' . rawurlencode($back));
        }

        try {
            $told = Giveaways::answer($token, $viewer, (string) ($_POST['answer'] ?? ''));
        } catch (UserError $e) {
            flash('error', $e->getMessage());
            redirect($back);
        }

        Notifications::systemOnce(
            [$told['user_id']],
            $told['is_direct'] ? '/keys/given' : '/giveaways/show?id=' . $told['giveaway_id'],
            'prize_answered',
            [$told['login'], $told['title']],
            'info',
            'prize_answers_news',
            [$told['is_direct'] ? __('ui.label.direct_gift') : $told['giveaway']]
        );

        flash('success', __('ui.viewer.answer_saved'));
        redirect($back);
    }

    /**
     * POST /claim/vault — claims the prize into the winner's own StreamOrg
     * vault instead of showing its code: only for a creator signed in with
     * the winner's Twitch account connected and keys in their vault, with
     * the vault open. The codes arrive sealed, and no copy stays here.
     */
    public static function toVault(): void
    {
        Csrf::verify();

        $token  = (string) ($_POST['t'] ?? '');
        $back   = '/claim?t=' . rawurlencode($token);
        $viewer = self::viewer();
        $user   = Auth::user();

        if ($viewer === null) {
            redirect('/viewer/login?back=' . rawurlencode($back));
        }

        $claim = Giveaways::claimByToken($token);

        if ($claim === null || $user === null || !Giveaways::vaultFor($user, $claim['winner'])) {
            flash('error', __('ui.message.prize_vault_not_yours'));
            redirect($back);
        }

        if (!Vault::isUnlocked((int) $user['id'])) {
            flash('error', __('ui.message.prize_vault_locked'));
            redirect($back);
        }

        try {
            $code = Giveaways::claim($token, $viewer, filter_input(INPUT_POST, 'prize_id', FILTER_VALIDATE_INT) ?: null, (int) $user['id']);
        } catch (UserError $e) {
            flash('error', $e->getMessage());
            redirect($back);
        }

        flash('success', __($code === null ? 'ui.viewer.reserved_flash' : 'ui.message.prize_vault_done'));
        redirect($back);
    }

    /** GET /viewer/login — "Sign in with Twitch" for viewers. */
    public static function login(): void
    {
        if (!Twitch::isConfigured()) {
            flash('error', __('ui.message.twitch_not_configured'));
            redirect('/login?as=viewer');
        }

        header('Location: ' . Viewers::authorizeUrl((string) ($_GET['back'] ?? '/prizes')));
        exit;
    }

    /** Twitch's answer for a viewer sign-in, handed over by the shared callback. */
    public static function callback(string $code): void
    {
        if ($code === '') {
            flash('error', __('ui.viewer.signin_declined'));
            redirect('/login?as=viewer');
        }

        try {
            $back = Viewers::complete($code);
        } catch (UserError $e) {
            ErrorLog::note('viewer sign-in: ' . TwitchUser::lastError());
            flash('error', $e->getMessage());
            redirect('/login?as=viewer');
        }

        if (str_starts_with($back, 'https://')) {
            header('Location: ' . $back, true, 302);
            exit;
        }

        redirect($back);
    }

    public static function logout(): void
    {
        Csrf::verify();
        Viewers::logout();
        redirect('/');
    }

    /** GET /prizes — the keys a viewer (or a creator, through their Twitch) has won. */
    public static function prizes(): void
    {
        $viewer = self::viewer();

        if ($viewer === null) {
            redirect('/login?as=viewer');
        }

        View::publicPage('viewer/prizes', [
            'viewer'  => $viewer,
            'prizes'  => Giveaways::prizesOf($viewer),
            'pending' => Giveaways::pendingFor($viewer),
            'creator' => Auth::check(),
        ], __('ui.viewer.prizes_title'));
    }

    /** POST /viewer/delete — removes the viewer profile (not a creator's account). */
    public static function delete(): void
    {
        Csrf::verify();

        $viewer = Viewers::current();

        if ($viewer === null) {
            redirect('/login?as=viewer');
        }

        Viewers::delete($viewer);

        flash('success', __('ui.viewer.deleted'));
        redirect('/');
    }

    /** GET /giveaway?g=… — a giveaway's public prize page, the link the chat bot gives. */
    public static function giveaway(): void
    {
        $view = Giveaways::publicView((string) ($_GET['g'] ?? ''));

        if ($view === null) {
            error_page(404);
        }

        $g    = $view['giveaway'];
        $open = $g['status'] === 'open' && $g['entry_method'] === 'chat' && !empty($g['keyword'])
            && ($g['starts_at'] === null || strtotime((string) $g['starts_at']) <= time())
            && ($g['ends_at'] === null || strtotime((string) $g['ends_at']) > time());

        View::publicPage('viewer/giveaway', $view + [
            'join' => $open ? ChatBot::joinCommand((int) $g['user_id'], (string) $g['keyword']) : null,
        ], $g['title']);
    }

    /** GET /privacy */
    public static function privacy(): void
    {
        View::publicPage('privacy', ['email' => privacy_email()], __('ui.privacy.title'));
    }

    /**
     * Who is redeeming: a signed-in viewer, or a signed-in creator through
     * the Twitch account they connected.
     */
    private static function viewer(): ?array
    {
        $viewer = Viewers::current();

        if ($viewer === null && Auth::check()) {
            $viewer = Viewers::forCreator((int) Auth::id());
        }

        return $viewer;
    }

    /** Whether the prize behind this token was claimed just now: the page celebrates once. */
    private static function takeCelebration(string $token): bool
    {
        $just = $_SESSION['claim_celebrate'] ?? null;
        unset($_SESSION['claim_celebrate']);

        return is_string($just) && hash_equals($just, hash('sha256', $token));
    }
}
