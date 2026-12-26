<?php
declare(strict_types=1);

final class AuthController
{
    public static function showLogin(): void
    {
        if (Auth::check()) {
            redirect('/dashboard');
        }

        $as       = is_string($_GET['as'] ?? null) ? $_GET['as'] : '';
        $streamer = $as === 'streamer' || $as === 'creator';

        if (isset($_GET['expired'])) {
            if (!$streamer && Viewers::current() !== null) {
                redirect('/prizes');
            }

            flash('error', __('ui.login.expired'));
        }

        View::authPage('login', [
            'side'     => $streamer ? 'streamer' : 'viewer',
            'username' => (string) ($_SESSION['login_username'] ?? ''),
            'viewer'   => Viewers::current(),
            'twitch'   => Twitch::isConfigured(),
            'signup'   => Mailer::ready(),
            'hero'     => self::hero(),
        ], __($streamer ? 'ui.signin.streamer_title' : 'ui.signin.title'));
    }

    /** The game's default hero, standing in the viewer's card (null when the game is not installed). */
    private static function hero(): ?array
    {
        $look = GameProfiles::defaults('boss-draw');

        return GameProfiles::sprites('boss-draw')['heroes'][$look['melee'] ?? ''] ?? null;
    }

    public static function login(): void
    {
        Csrf::verifySignIn(Auth::check(), '/dashboard', '/login?as=streamer&expired=1');

        $username = trim((string) ($_POST['username'] ?? ''));
        $password = (string) ($_POST['password'] ?? '');
        $back     = isset($_SESSION['twitch_first']) ? '/login/twitch' : '/login?as=streamer';

        if ($username === '' || $password === '') {
            flash('error', __('ui.message.login_required_fields'));
            $_SESSION['login_username'] = $username;
            redirect($back);
        }

        $subject = AuthThrottle::loginSubject($username);
        $wait    = AuthThrottle::wait('login', $subject);

        if ($wait > 0) {
            SecurityLog::event('blocked', 'login', null, $subject);
            flash('error', AuthThrottle::message($wait));
            $_SESSION['login_username'] = $username;
            redirect($back);
        }

        $ok = Auth::attempt($username, $password);
        AuthThrottle::record('login', $subject, $ok);

        if (!$ok) {
            flash('error', Signups::waitingMessage($username, $password) ?? __('ui.message.login_failed'));
            $_SESSION['login_username'] = $username;
            redirect($back);
        }

        SecurityLog::forgetTyped($password);
        unset($_SESSION['login_username']);

        $viewer = Viewers::current();

        if ($viewer !== null && (int) ($viewer['user_id'] ?? 0) !== (int) Auth::id()) {
            Viewers::logout();
        }

        $first = $_SESSION['twitch_first'] ?? null;
        unset($_SESSION['twitch_first']);

        if (is_array($first) && (int) $first['user'] === (int) Auth::id() && empty($first['off'])) {
            Database::connection()->prepare('UPDATE users SET twitch_signin = true, updated_at = now() WHERE id = ?')->execute([Auth::id()]);
            flash('success', __('ui.twitch_first.enabled'));

            if (TwitchUser::missingScopes((int) Auth::id()) !== []) {
                header('Location: ' . TwitchUser::authorizeUrl(), true, 303);
                exit;
            }
        }
        redirect('/dashboard');
    }

    /**
     * GET /login/twitch — a creator signed in with Twitch before turning
     * Twitch sign-in on: this once, their username and password; it turns
     * on right after (unless they had turned it off on purpose).
     */
    public static function twitchFirst(): void
    {
        $first = $_SESSION['twitch_first'] ?? null;

        if (!is_array($first)) {
            redirect('/login?as=streamer');
        }

        $stmt = Database::connection()->prepare('SELECT email_verified_at IS NOT NULL FROM users WHERE id = ?');
        $stmt->execute([(int) $first['user']]);

        View::authPage('auth/twitch_first', [
            'username' => (string) $first['username'],
            'off'      => !empty($first['off']),
            'canReset' => Mailer::ready() && (bool) $stmt->fetchColumn(),
        ], __('ui.twitch_first.title'));
    }

    public static function logout(): void
    {
        Csrf::verify();
        Auth::logout();
        redirect('/login');
    }
}
