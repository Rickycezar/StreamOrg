<?php
declare(strict_types=1);

/**
 * Per-session CSRF token. One token for the whole session, compared with
 * hash_equals so the check is not timing-sensitive.
 */
final class Csrf
{
    private const KEY = 'streamorg_csrf';

    public static function token(): string
    {
        if (empty($_SESSION[self::KEY])) {
            $_SESSION[self::KEY] = bin2hex(random_bytes(32));
        }

        return $_SESSION[self::KEY];
    }

    public static function field(): string
    {
        return '<input type="hidden" name="_token" value="' . e(self::token()) . '">';
    }

    public static function valid(?string $token): bool
    {
        return is_string($token)
            && $token !== ''
            && hash_equals(self::token(), $token);
    }

    /** A fresh token, e.g. after sign-in. */
    public static function rotate(): void
    {
        $_SESSION[self::KEY] = bin2hex(random_bytes(32));
    }

    /** Whether the request carries a valid token. */
    public static function passes(): bool
    {
        $token = $_POST['_token'] ?? $_SERVER['HTTP_X_CSRF_TOKEN'] ?? null;

        return self::valid(is_string($token) ? $token : null);
    }

    /**
     * verify() for a sign-in form. A phone can send it twice; the first
     * one signs in and changes the token, so the second is refused though
     * nothing is wrong. Someone signed in by now goes to $home. Without a
     * session there is no token to match, so the browser's word that the
     * form came from this site (Origin, which other sites cannot set) is
     * enough to go on and check the password. Otherwise the sign-in page is
     * shown again, without this answer's session cookie: it could replace
     * the one the first sign-in just gave.
     */
    public static function verifySignIn(bool $signedIn, string $home, string $login): void
    {
        if (self::passes()) {
            return;
        }

        if ($signedIn) {
            redirect($home);
        }

        if (self::fromHere()) {
            return;
        }

        session_write_close();
        header_remove('Set-Cookie');
        redirect($login);
    }

    /** Whether the browser says the form was sent from this very site. */
    private static function fromHere(): bool
    {
        $origin = parse_url((string) ($_SERVER['HTTP_ORIGIN'] ?? '')) ?: [];
        $host   = strtolower(($origin['host'] ?? '') . (isset($origin['port']) ? ':' . $origin['port'] : ''));

        return $host !== '' && $host === strtolower((string) ($_SERVER['HTTP_HOST'] ?? ''));
    }

    /**
     * Rejects the request unless it carries a valid token. Answers JSON for
     * AJAX callers and a plain 419 otherwise.
     */
    public static function verify(bool $json = false): void
    {
        if (self::passes()) {
            return;
        }

        if ($json) {
            json_response(['ok' => false, 'error' => __('ui.message.csrf_failed')], 419);
        }

        error_page(419);
    }
}
