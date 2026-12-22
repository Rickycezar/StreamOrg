<?php
declare(strict_types=1);

/** HTML-escapes a value for output. Every echo in a view goes through this. */
function e(?string $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

/** Translates a key. Shorthand for Lang::t(). */
function __(string $key): string
{
    return Lang::t($key);
}

/** Translates a database code. Shorthand for Lang::code(). */
function code_label(string $group, ?string $code): string
{
    return Lang::code($group, $code);
}

/** Builds an absolute path under the app's base URL. */
function url(string $path = '/'): string
{
    $base = rtrim((string) Config::get('app.base_path', ''), '/');

    return $base . '/' . ltrim($path, '/');
}

/**
 * The values of a list filter in the query string, given once (?status=x)
 * or several times (?status[]=x&status[]=y); with $allowed, only those.
 *
 * @param ?list<string> $allowed
 * @return list<string>
 */
function filter_values(string $name, ?array $allowed = null): array
{
    $raw    = $_GET[$name] ?? [];
    $values = [];

    foreach (is_array($raw) ? $raw : [$raw] as $value) {
        $value = is_string($value) ? trim($value) : '';

        if ($value !== '' && ($allowed === null || in_array($value, $allowed, true)) && !in_array($value, $values, true)) {
            $values[] = $value;
        }
    }

    return $values;
}

/** A PostgreSQL text[] literal of $values, for "column = ANY(?::text[])". */
function pg_text_array(array $values): string
{
    return '{' . implode(',', array_map(
        static fn ($v): string => '"' . strtr((string) $v, ['\\' => '\\\\', '"' => '\\"']) . '"',
        $values
    )) . '}';
}

/** A list of integers as a Postgres array literal ("{1,2,3}"). */
function pg_int_array(array $values): string
{
    return '{' . implode(',', array_map('intval', $values)) . '}';
}

/** An action button's content: its icon, and its label (shown as a tooltip in tables, beside the icon in menus). */
function icon_label(string $icon, string $label): string
{
    return Icons::svg($icon) . '<span class="btn-label">' . e($label) . '</span>';
}

/**
 * The attributes that give a table row its game art, faded in behind the
 * start of the row; a game without art gets the "no picture" one.
 */
function row_art(?string $path, ?string $version): string
{
    $src = $path ? GameImages::publicUrl($path, (string) $version) : url('/assets/game-missing.svg');

    return ' data-row-art' . ($path ? '' : '="missing"') . ' style="--row-art: url(&quot;' . e($src) . '&quot;)"';
}

/** Emits JSON and stops. Used by every AJAX endpoint. */
function json_response(array $payload, int $status = 200): never
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

/**
 * Redirects and stops. A form sent in the background (app.js, the forms
 * in pop-up windows, marked by the X-StreamOrg-Form header) gets JSON
 * instead: the error messages this request queued, taken back so they do
 * not show on the next page, and the window stays open with what was
 * typed; or ok with where to go, the success message waiting there. A
 * request that did its work but had a part fail (a winner added whose
 * link the bot could not post) queued a success too: that is ok, with
 * both messages waiting on the next page, so it is not sent again.
 */
function redirect(string $path): never
{
    if (($_SERVER['HTTP_X_STREAMORG_FORM'] ?? '') === '1' && ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
        $queued = is_array($_SESSION['flash'] ?? null) ? $_SESSION['flash'] : [];
        $errors = array_values(array_filter($queued, static fn (array $f): bool => ($f['type'] ?? '') === 'error'));
        $done   = array_filter($queued, static fn (array $f): bool => ($f['type'] ?? '') === 'success') !== [];

        if ($errors !== [] && !$done) {
            $_SESSION['flash'] = array_values(array_filter($queued, static fn (array $f): bool => ($f['type'] ?? '') !== 'error'));
            json_response(['ok' => false, 'error' => implode("\n", array_map(static fn (array $f): string => (string) $f['message'], $errors))], 422);
        }

        json_response(['ok' => true, 'location' => url($path)]);
    }

    $status = ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'GET' ? 302 : 303;

    header('Location: ' . url($path), true, $status);
    exit;
}

/** Queues a one-shot message for the next page render. */
function flash(string $type, string $message): void
{
    $_SESSION['flash'][] = ['type' => $type, 'message' => $message];
}

/** @return list<array{type:string,message:string}> */
function take_flashes(): array
{
    $flashes = $_SESSION['flash'] ?? [];
    unset($_SESSION['flash']);

    return is_array($flashes) ? $flashes : [];
}

/**
 * A date format for a language: written day first (d/m), it turns month
 * first (m/d) in English. Without a language, the one shown now.
 */
function local_date_format(string $format, ?string $locale = null): string
{
    return str_starts_with($locale ?? Lang::locale(), 'en') ? str_replace('d/m', 'm/d', $format) : $format;
}

/**
 * A number for people, in the language's style: 1,234.5 in English,
 * 1.234,5 in Portuguese. Without a language, the one shown now.
 */
function local_number(int|float $value, int $decimals = 0, ?string $locale = null): string
{
    return str_starts_with($locale ?? Lang::locale(), 'en')
        ? number_format($value, $decimals, '.', ',')
        : number_format($value, $decimals, ',', '.');
}

/** Formats a timestamp in the signed-in user's timezone, in the language's date order. */
function fmt_datetime(?string $value, string $format = 'd/m/Y H:i'): string
{
    if ($value === null || $value === '') {
        return '—';
    }

    $tz = Auth::user()['timezone'] ?? Config::get('app.timezone', 'UTC');

    try {
        return (new DateTimeImmutable($value))
            ->setTimezone(new DateTimeZone((string) $tz))
            ->format(local_date_format($format));
    } catch (Throwable) {
        return $value;
    }
}

function fmt_date(?string $value): string
{
    return $value === null || $value === '' ? '—' : fmt_datetime($value, 'd/m/Y');
}

/** Whether an IP address falls inside one of the given IPs or CIDR ranges. */
function ip_in_ranges(string $ip, array $ranges): bool
{
    $packed = @inet_pton($ip);

    if ($packed === false) {
        return false;
    }

    foreach ($ranges as $range) {
        [$subnet, $bits] = array_pad(explode('/', (string) $range, 2), 2, null);
        $net = @inet_pton(trim((string) $subnet));

        if ($net === false || strlen($net) !== strlen($packed)) {
            continue;
        }

        $bits = $bits === null ? strlen($net) * 8 : (int) $bits;
        $bytes = intdiv($bits, 8);
        $rest  = $bits % 8;

        if (substr($packed, 0, $bytes) !== substr($net, 0, $bytes)) {
            continue;
        }

        if ($rest === 0) {
            return true;
        }

        $mask = chr((0xFF << (8 - $rest)) & 0xFF);

        if ((substr($packed, $bytes, 1) & $mask) === (substr($net, $bytes, 1) & $mask)) {
            return true;
        }
    }

    return false;
}

/**
 * The reverse proxies whose X-Forwarded-* headers are believed: loopback
 * always (Caddy on the same machine), plus app.trusted_proxies — on a
 * container platform, the proxy's network, e.g. 10.0.0.0/8.
 *
 * @return list<string>
 */
function trusted_proxies(): array
{
    return array_merge(['127.0.0.1', '::1'], (array) Config::get('app.trusted_proxies', []));
}

/**
 * True when the request comes through a trusted reverse proxy. Only then
 * are its X-Forwarded-* headers used; from anywhere else they could be
 * forged by the client.
 */
function from_trusted_proxy(): bool
{
    return ip_in_ranges((string) ($_SERVER['REMOTE_ADDR'] ?? ''), trusted_proxies());
}

/** Whether the browser reached the app over HTTPS, directly or via a trusted proxy. */
function request_is_https(): bool
{
    if (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') {
        return true;
    }

    if (!from_trusted_proxy() || empty($_SERVER['HTTP_X_FORWARDED_PROTO'])) {
        return false;
    }

    $proto = trim(explode(',', (string) $_SERVER['HTTP_X_FORWARDED_PROTO'])[0]);

    return strtolower($proto) === 'https';
}

/**
 * The browser's IP address. Behind trusted proxies, X-Forwarded-For is read
 * from the right: each proxy appends the address it saw, so the right-most
 * entry that is not itself a trusted proxy is the client. The left-most
 * entries are whatever the client chose to send and cannot be believed.
 */
function client_ip(): ?string
{
    $remote = (string) ($_SERVER['REMOTE_ADDR'] ?? '');

    if ($remote !== '' && from_trusted_proxy() && !empty($_SERVER['HTTP_X_FORWARDED_FOR'])) {
        $chain = array_reverse(array_map('trim', explode(',', (string) $_SERVER['HTTP_X_FORWARDED_FOR'])));

        foreach ($chain as $ip) {
            if (!filter_var($ip, FILTER_VALIDATE_IP)) {
                break;
            }

            if (!ip_in_ranges($ip, trusted_proxies())) {
                return $ip;
            }
        }
    }

    return $remote === '' ? null : $remote;
}

/**
 * A link target that is safe to put in an href: only absolute http(s)
 * URLs pass. Anything else — javascript:, data:, relative paths, garbage —
 * becomes null, so a stored or provider-supplied value can never run
 * script when clicked.
 */
function safe_url(?string $value): ?string
{
    $value = trim((string) $value);

    if ($value === '' || strlen($value) > 2000 || preg_match('/[\x00-\x1F\x7F\s]/', $value)) {
        return null;
    }

    $scheme = strtolower((string) parse_url($value, PHP_URL_SCHEME));
    $host   = (string) parse_url($value, PHP_URL_HOST);

    return in_array($scheme, ['http', 'https'], true) && $host !== '' ? $value : null;
}

/**
 * Security headers for every response the app renders.
 *
 * The CSP allows scripts from this origin only — no inline script, no
 * eval — which also neutralises an injected <script> or javascript: URL
 * should one ever slip through. Inline *styles* stay allowed: a few views
 * use style="", and FullCalendar and Turbo inject <style> elements. Images
 * may come from any HTTPS host (provider art before it is downloaded,
 * Twitch category art).
 */
function send_security_headers(): void
{
    if (headers_sent()) {
        return;
    }

    header_remove('X-Powered-By');

    header("Content-Security-Policy: default-src 'self'; script-src 'self'; style-src 'self' 'unsafe-inline'; "
        . "img-src 'self' data: https:; font-src 'self' data:; connect-src 'self'; object-src 'none'; "
        . "base-uri 'self'; form-action 'self'; frame-ancestors 'none'");
    header('X-Content-Type-Options: nosniff');
    header('X-Frame-Options: DENY');
    header('Referrer-Policy: same-origin');
    header('Permissions-Policy: camera=(), microphone=(), geolocation=(), payment=(), usb=()');
    header('Cross-Origin-Opener-Policy: same-origin');

    if (request_is_https()) {
        header('Strict-Transport-Security: max-age=31536000');
    }
}

/**
 * The public hosts this app answers on: the configured base URL's host and
 * every domain in app.domain_locales (each also with www.). Used where a
 * request's Host header must not be trusted blindly.
 *
 * @return list<string> lower-case host names, without port
 */
function app_hosts(): array
{
    $hosts = [];
    $base  = (string) parse_url((string) Config::get('app.base_url', ''), PHP_URL_HOST);

    if ($base !== '') {
        $hosts[] = strtolower($base);
    }

    foreach (array_keys((array) Config::get('app.domain_locales', [])) as $domain) {
        $hosts[] = strtolower((string) $domain);
        $hosts[] = 'www.' . strtolower((string) $domain);
    }

    return array_values(array_unique($hosts));
}

/**
 * Domains whose language is fixed, with no language switch (Administration
 * → Settings).
 *
 * @return list<string>
 */
function fixed_locale_domains(): array
{
    $value = (string) Settings::get('fixed_locale_domains', '');

    return array_values(array_filter(array_map(static fn (string $d): string => strtolower(trim($d)), explode(',', $value))));
}

/** The public address to give out for something meant for speakers of $locale (see Lang::baseUrlFor()). */
function public_base_url(?string $locale): string
{
    return Lang::baseUrlFor(
        $locale,
        (array) Config::get('app.domain_locales', []),
        fixed_locale_domains(),
        (string) (Config::get('app.base_url', '') ?: rtrim(url('/'), '/'))
    );
}

/** A date or time as a value for sorting a table column (seconds since 1970), empty when there is none. */
function sort_key(?string $date): string
{
    $time = $date !== null && $date !== '' ? strtotime($date) : false;

    return $time === false ? '' : (string) $time;
}

/**
 * Ends the request with an error page: 403 (not allowed), 404 (no such
 * page), 419 (the page expired) or 500 (something broke), with a way back
 * and, for signed-in users, a link to report it (see views/error.php).
 * Falls back to plain text if even the page cannot be drawn. A form sent
 * in the background (see redirect) gets the reason as JSON instead.
 *
 * @param int|null $reference the problem's id in the error log, for a 500
 */
function error_page(int $code, ?int $reference = null): never
{
    if (($_SERVER['HTTP_X_STREAMORG_FORM'] ?? '') === '1' && !headers_sent()) {
        json_response(['ok' => false, 'error' => __($code === 419 ? 'ui.message.csrf_failed' : 'ui.message.server_error')], $code);
    }

    if (!headers_sent()) {
        http_response_code($code);
    }

    try {
        View::render('error', ['code' => $code, 'reference' => $reference], (string) $code);
    } catch (Throwable) {
        echo '<!DOCTYPE html><meta charset="utf-8"><title>' . $code . '</title><h1>' . $code . '</h1>';
    }

    exit;
}

/**
 * The address people write to (landing page, footers, error pages): the
 * one set in Administration → Settings, else the e-mails' reply-to
 * address, else the configured one.
 */
function contact_email(): string
{
    $set     = trim((string) Settings::get('site.contact_email', ''));
    $replies = trim((string) Settings::get('mail.reply_to', ''));

    return $set !== '' ? $set : ($replies !== '' ? $replies : (string) Config::get('app.contact_email', ''));
}

/** The address for privacy questions (the privacy policy): its own, or the contact address. */
function privacy_email(): string
{
    $set = trim((string) Settings::get('site.privacy_email', ''));

    return $set !== '' ? $set : contact_email();
}

/**
 * A person's name or e-mail, escaped and marked so it is blurred while
 * the global "reveal keys" switch is off, so the site is safe to show on
 * stream. Handles stay as they are, and the administration pages show
 * everything plainly.
 */
function pii(?string $text): string
{
    return on_admin_page() ? e((string) $text) : '<span class="pii">' . e((string) $text) . '</span>';
}

/** Whether this request is for a page under Administration. */
function on_admin_page(): bool
{
    $path = (string) parse_url((string) ($_SERVER['REQUEST_URI'] ?? ''), PHP_URL_PATH);
    $base = rtrim((string) Config::get('app.base_path', ''), '/');

    if ($base !== '' && str_starts_with($path, $base)) {
        $path = substr($path, strlen($base));
    }

    return $path === '/admin' || str_starts_with($path, '/admin/');
}

/**
 * A game's name for lists, cards and tables: at most two lines, then
 * "…", with the whole name on hover. Inline, it is one line instead.
 * Some real titles run past 130 characters, and without this they push
 * tables and forms sideways.
 */
function game_name(?string $title, bool $inline = false): string
{
    $title = (string) $title;

    return '<span class="game-name' . ($inline ? ' inline' : '') . '" title="' . e($title) . '">' . e($title) . '</span>';
}

/**
 * A game's name where it can only be plain text (a list option, a
 * picker): cut to $max characters with "…", since a select cannot clip it.
 */
function game_name_text(?string $title, int $max = 60): string
{
    return mb_strimwidth((string) $title, 0, $max, '…');
}

/**
 * A key code shown partly hidden on viewers' pages: the first four and the
 * last two letters or digits stay, every other one becomes "*", and the
 * dashes stay where they are ("J3FT8-DFW7Z-HNEPM" -> "J3FT*-*****-***PM").
 */
function mask_code(string $code): string
{
    $total = (int) preg_match_all('/[A-Za-z0-9]/', $code);
    $seen  = 0;

    return (string) preg_replace_callback('/[A-Za-z0-9]/', static function (array $m) use (&$seen, $total): string {
        $seen++;

        return $seen <= 4 || $seen > $total - 2 ? $m[0] : '*';
    }, $code);
}

/**
 * Whole days from today until a date (0 today, negative once past), in
 * the signed-in user's timezone; null without a date.
 */
function days_until(?string $at): ?int
{
    if ($at === null || $at === '') {
        return null;
    }

    $tz    = new DateTimeZone((string) (Auth::user()['timezone'] ?? Config::get('app.timezone', 'UTC')));
    $today = new DateTimeImmutable('today', $tz);
    $day   = (new DateTimeImmutable($at))->setTimezone($tz)->setTime(0, 0);

    return (int) $today->diff($day)->format('%r%a');
}

/**
 * How close a key's "redeem by" is, for a warning: "Expires in N days"
 * within $soon days, "Expired" once past; null otherwise.
 */
function expiry_warning(?string $at, int $soon = 7): ?string
{
    $days = days_until($at);

    return match (true) {
        $days === null || $days > $soon => null,
        $days < 0                       => __('ui.label.expired_warning'),
        $days === 0                     => __('ui.label.expires_today'),
        default                         => sprintf(__($days === 1 ? 'ui.label.expires_in_day' : 'ui.label.expires_in_days'), $days),
    };
}

