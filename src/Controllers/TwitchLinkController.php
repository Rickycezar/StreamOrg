<?php
declare(strict_types=1);

/**
 * Signing in with Twitch on the creators' side when that Twitch account
 * is linked to no StreamOrg account yet (Viewers::complete sends here,
 * with the Twitch account in the session for half an hour), one plain
 * question at a time:
 *
 *   1. "Your StreamOrg username?" (the Twitch login written in);
 *   2. found: its password (a reset is only offered with a confirmed
 *      e-mail), then Twitch's screen to connect the channel; Twitch
 *      sign-in is on from then;
 *   3. not found: "there is no account 'x'", with "try another" or one
 *      deliberate CREATE NEW ACCOUNT button and nothing else;
 *   4. creating: e-mail and password, the e-mail confirmed as for any
 *      sign-up; the next Twitch sign-in enters that account and connects
 *      the channel (users.signup_twitch_user_id).
 *
 * "I'm only a viewer" leaves for the viewer area at any step. Looking up
 * usernames counts against the address's sign-in attempts.
 */
final class TwitchLinkController
{
    private const KEY = 'twitch_link';

    private const TTL = 1800;

    /** GET /login/twitch/link — the current step. */
    public static function show(): void
    {
        $link = self::link();

        View::authPage('auth/twitch_link', [
            'link'     => $link,
            'step'     => (string) ($link['step'] ?? 'username'),
            'canReset' => Mailer::ready() && !empty($link['reset']),
            'canSign'  => Mailer::ready(),
            'email'    => (string) ($_SESSION['twitch_link_email'] ?? ''),
        ], __('ui.twitch_link.title'));
        unset($_SESSION['twitch_link_email']);
    }

    /** POST /login/twitch/link/username — finds the account, or says there is none. */
    public static function username(): void
    {
        Csrf::verify();
        $link     = self::link();
        $username = trim((string) ($_POST['username'] ?? ''));
        $subject  = 'ip:' . (client_ip() ?? 'unknown');
        $wait     = AuthThrottle::wait('login', $subject);

        if ($wait > 0) {
            flash('error', AuthThrottle::message($wait));
            self::back($link);
        }

        if (!preg_match('/^[A-Za-z0-9_.-]{3,32}$/', $username)) {
            flash('error', __('ui.message.user_bad_username'));
            self::back($link);
        }

        $stmt = Database::connection()->prepare('SELECT id, username, is_active, signup_status, email_verified_at FROM users WHERE username = ?::citext');
        $stmt->execute([$username]);
        $user = $stmt->fetch();

        if ($user === false) {
            AuthThrottle::record('login', $subject, false);
            self::back(['step' => 'missing', 'wanted' => $username] + $link);
        }

        if ($user['signup_status'] === 'pending') {
            flash('error', __($user['email_verified_at'] === null ? 'ui.message.signup_confirm_first' : 'ui.message.signup_waiting'));
            self::back($link);
        }

        if (!$user['is_active']) {
            flash('error', __('ui.twitch_link.inactive'));
            self::back($link);
        }

        self::back(['step' => 'password', 'username' => (string) $user['username'], 'reset' => $user['email_verified_at'] !== null] + $link);
    }

    /** POST /login/twitch/link/password — signs in, turns Twitch sign-in on and goes to connect the channel. */
    public static function password(): void
    {
        Csrf::verify();
        $link     = self::link();
        $username = (string) ($link['username'] ?? '');
        $subject  = AuthThrottle::loginSubject($username);
        $wait     = AuthThrottle::wait('login', $subject);

        if ($username === '') {
            self::back(['step' => 'username'] + $link);
        }

        if ($wait > 0) {
            flash('error', AuthThrottle::message($wait));
            self::back($link);
        }

        $ok = Auth::attempt($username, (string) ($_POST['password'] ?? ''));
        AuthThrottle::record('login', $subject, $ok);

        if (!$ok) {
            flash('error', __('ui.twitch_link.wrong_password'));
            self::back($link);
        }

        SecurityLog::forgetTyped((string) ($_POST['password'] ?? ''));
        unset($_SESSION[self::KEY], $_SESSION['twitch_viewer']);
        Database::connection()->prepare('UPDATE users SET twitch_signin = true, updated_at = now() WHERE id = ?')->execute([Auth::id()]);
        $connected = TwitchUser::connection((int) Auth::id());

        if ($connected !== null && $connected['twitch_login'] !== null && mb_strtolower((string) $connected['twitch_login']) !== mb_strtolower((string) $link['login'])) {
            flash('error', sprintf(__('ui.twitch_link.other_twitch'), (string) $connected['twitch_login'], (string) $link['login']));
            redirect('/dashboard');
        }

        header('Location: ' . TwitchUser::authorizeUrl(), true, 303);
        exit;
    }

    /** POST /login/twitch/link/step — "try another username" or the deliberate "create new account". */
    public static function step(): void
    {
        Csrf::verify();
        $link = self::link();
        $to   = (string) ($_POST['to'] ?? '');

        self::back(['step' => $to === 'create' && isset($link['wanted']) ? 'create' : 'username'] + $link);
    }

    /** POST /login/twitch/link/create — the new account, waiting for its e-mail to be confirmed. */
    public static function create(): void
    {
        Csrf::verify();
        $link = self::link();

        if (($link['step'] ?? '') !== 'create' || !Mailer::ready()) {
            self::back(['step' => 'username'] + $link);
        }

        $subject = 'ip:' . (client_ip() ?? 'unknown');
        $wait    = AuthThrottle::wait('signup', $subject);

        if ($wait > 0) {
            flash('error', AuthThrottle::message($wait));
            self::back($link);
        }

        AuthThrottle::record('signup', $subject, false);
        $email = (string) ($_POST['email'] ?? '');

        if (empty($_POST['accept_privacy'])) {
            $_SESSION['twitch_link_email'] = $email;
            flash('error', __('ui.message.signup_accept_privacy'));
            self::back($link);
        }

        try {
            $user = Signups::create([
                'username' => (string) $link['wanted'],
                'name'     => (string) $link['name'],
                'email'    => $email,
                'password' => (string) ($_POST['password'] ?? ''),
                'confirm'  => (string) ($_POST['confirm_password'] ?? ''),
                'channel'  => (string) $link['login'],
                'timezone' => (string) ($_POST['timezone'] ?? ''),
            ], Lang::locale());
        } catch (UserError $e) {
            $_SESSION['twitch_link_email'] = $email;
            flash('error', $e->getMessage());
            self::back($link);
        }

        Database::connection()->prepare('UPDATE users SET signup_twitch_user_id = ? WHERE id = ? AND NOT EXISTS (SELECT 1 FROM users WHERE signup_twitch_user_id = ?)')
            ->execute([$link['id'], $user['id'], $link['id']]);

        $_SESSION['twitch_link_email'] = (string) $user['email'];
        self::back(['step' => 'sent'] + $link);
    }

    /** POST /login/twitch/viewer — "I'm only a viewer": the viewer area, as the viewer Twitch just confirmed. */
    public static function viewer(): void
    {
        Csrf::verify();
        $viewerId = (int) ($_SESSION['twitch_viewer'] ?? 0);
        unset($_SESSION[self::KEY], $_SESSION['twitch_first'], $_SESSION['twitch_viewer']);

        if ($viewerId <= 0) {
            redirect('/login?as=viewer');
        }

        Viewers::signIn($viewerId);
        redirect('/prizes');
    }

    /** @return array{id: string, login: string, name: string, at: int, step?: string, username?: string, reset?: bool, wanted?: string} */
    private static function link(): array
    {
        $link = $_SESSION[self::KEY] ?? null;

        if (!is_array($link) || time() - (int) ($link['at'] ?? 0) > self::TTL) {
            unset($_SESSION[self::KEY]);
            flash('error', __('ui.twitch_link.expired'));
            redirect('/login?as=streamer');
        }

        return $link;
    }

    private static function back(array $link): never
    {
        $_SESSION[self::KEY] = $link;
        redirect('/login/twitch/link');
    }
}
