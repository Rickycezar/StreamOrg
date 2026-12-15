<?php
declare(strict_types=1);

/**
 * Maintenance mode: an administrator locks the site from Administration →
 * Maintenance. While it is on, visitors only get the home page (and the
 * viewer area, when it is left open); everything else answers 503 with
 * the maintenance page. It changes nothing for:
 *
 * - signed-in administrators, who use the site as usual (with a banner);
 * - the addresses on the allowed list, which see the site exactly as
 *   everyone does when it is not locked (for testing as a normal user);
 * - the machine endpoints handled before this check (games, overlays,
 *   Twitch's notifications, the health check), so lives on air keep
 *   their overlays and Twitch keeps its subscriptions.
 *
 * So an administrator cannot lock themselves out, WAY_IN (linked from
 * nowhere) lets that browser reach the streamer sign-in (password or
 * Twitch) while the site is locked; when it is not, the address does not
 * exist. There is also `php bin/maintenance.php off` on the server.
 */
final class Maintenance
{
    private const PASS = 'maintenance_pass';

    private const PASS_TTL = 3600;

    /** The administrators' way in while locked. */
    public const WAY_IN = '/maintenance/rickaqui/seuxereta';

    /** Paths open to everyone while locked. */
    private const OPEN = ['/', '/language', '/privacy'];

    /** Paths for signing in, open to a browser that came through the secret address. */
    private const SIGN_IN = ['/login', '/logout', '/viewer/login', '/profile/twitch/callback', '/login/twitch',
        '/login/twitch/link', '/login/twitch/link/username', '/login/twitch/link/password', '/login/twitch/link/step'];

    /** The viewer area, open while locked when the administrator leaves it open. */
    private const VIEWER = ['/login', '/claim', '/viewer/login', '/viewer/logout', '/viewer/signin', '/viewer/delete',
        '/viewer/email/verify', '/profile/twitch/callback', '/login/twitch/viewer', '/prizes', '/giveaway'];

    public static function on(): bool
    {
        return Settings::get('maintenance', '0') === '1';
    }

    public static function viewersOpen(): bool
    {
        return Settings::get('maintenance_viewers', '0') === '1';
    }

    public static function message(): string
    {
        return trim((string) Settings::get('maintenance_message', ''));
    }

    /** @return list<string> addresses and ranges (CIDR) that are never locked out */
    public static function allowed(): array
    {
        return self::parseList((string) Settings::get('maintenance_ips', ''));
    }

    /** The way-in address on the domain in use (sessions are kept per domain). */
    public static function wayInUrl(): string
    {
        $host = (string) preg_replace('/[^a-zA-Z0-9.:\-\[\]]/', '', (string) ($_SERVER['HTTP_HOST'] ?? ''));

        return ($host === '' ? rtrim(public_base_url(null), '/') : (request_is_https() ? 'https' : 'http') . '://' . $host)
            . url(self::WAY_IN);
    }

    /**
     * Saves the settings from Administration.
     *
     * @return list<string> the addresses that were not understood
     */
    public static function save(bool $on, bool $viewers, string $ips, string $message, int $userId): array
    {
        $bad  = [];
        $kept = [];

        foreach (preg_split('/[\s,;]+/', $ips) ?: [] as $entry) {
            if ($entry === '') {
                continue;
            }
            if (self::validEntry($entry)) {
                $kept[] = $entry;
            } else {
                $bad[] = $entry;
            }
        }

        Settings::set('maintenance_ips', implode("\n", array_values(array_unique($kept))), $userId);
        Settings::set('maintenance_viewers', $viewers ? '1' : '0', $userId);
        Settings::set('maintenance_message', mb_substr(trim($message), 0, 500), $userId);
        Settings::set('maintenance', $on ? '1' : '0', $userId);

        return $bad;
    }

    /**
     * Runs before routing: lets the request through, or answers with the
     * maintenance page. Also takes the way-in address.
     */
    public static function guard(string $method, string $path): void
    {
        if ($path === self::WAY_IN && $method === 'GET') {
            self::wayIn();
        }

        if (!self::on() || Auth::isAdmin() || self::fromAllowedAddress()) {
            return;
        }

        if (in_array($path, self::OPEN, true)) {
            return;
        }

        if (self::hasPass() && in_array($path, self::SIGN_IN, true)) {
            return;
        }

        $streamerForm = $path === '/login' && in_array($_GET['as'] ?? '', ['streamer', 'creator'], true);

        if (self::viewersOpen() && !Auth::check() && !$streamerForm
            && (in_array($path, self::VIEWER, true) || $path === '/me' || str_starts_with($path, '/me/'))) {
            return;
        }

        self::page();
    }

    /** Whether this request comes from an address on the allowed list. */
    public static function fromAllowedAddress(): bool
    {
        $ip = client_ip();

        return $ip !== null && self::allowed() !== [] && ip_in_ranges($ip, self::allowed());
    }

    /** @return list<string> */
    private static function parseList(string $value): array
    {
        return array_values(array_filter(array_map('trim', preg_split('/[\s,;]+/', $value) ?: []), self::validEntry(...)));
    }

    private static function validEntry(string $entry): bool
    {
        if (filter_var($entry, FILTER_VALIDATE_IP)) {
            return true;
        }

        if (preg_match('#^([0-9a-fA-F:.]+)/(\d{1,3})$#', $entry, $m) !== 1 || !filter_var($m[1], FILTER_VALIDATE_IP)) {
            return false;
        }

        return (int) $m[2] <= (str_contains($m[1], ':') ? 128 : 32);
    }

    private static function hasPass(): bool
    {
        return time() - (int) ($_SESSION[self::PASS] ?? 0) < self::PASS_TTL;
    }

    /** GET WAY_IN: while locked, lets this browser reach the streamer sign-in; otherwise not found. */
    private static function wayIn(): never
    {
        if (!self::on()) {
            error_page(404);
        }

        Auth::start();
        $_SESSION[self::PASS] = time();
        redirect(Auth::isAdmin() ? '/admin/maintenance' : '/login?as=streamer');
    }

    /** The maintenance page, with 503 so search engines come back later. */
    private static function page(): never
    {
        http_response_code(503);
        header('Retry-After: 900');
        header('Cache-Control: no-store');

        echo View::partial('maintenance', [
            'message' => self::message(),
            'viewers' => self::viewersOpen(),
        ]);
        exit;
    }
}
