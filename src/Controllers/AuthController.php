<?php
declare(strict_types=1);

final class AuthController
{
    public static function showLogin(): void
    {
        if (Auth::check()) {
            redirect('/dashboard');
        }

        View::authPage('login', [
            'username' => (string) ($_SESSION['login_username'] ?? ''),
            'as'       => ($_GET['as'] ?? '') === 'viewer' ? 'viewer' : 'creator',
            'viewer'   => Viewers::current(),
            'twitch'   => Twitch::isConfigured(),
        ], __('ui.action.login'));
    }

    public static function login(): void
    {
        Csrf::verify();

        $username = trim((string) ($_POST['username'] ?? ''));
        $password = (string) ($_POST['password'] ?? '');
        $back     = isset($_SESSION['twitch_first']) ? '/login/twitch' : '/login';

        if ($username === '' || $password === '') {
            flash('error', __('ui.message.login_required_fields'));
            $_SESSION['login_username'] = $username;
            redirect($back);
        }

        $subject = AuthThrottle::loginSubject($username);
        $wait    = AuthThrottle::wait('login', $subject);

        if ($wait > 0) {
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

        unset($_SESSION['login_username']);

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
            redirect('/login');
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
