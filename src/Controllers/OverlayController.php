<?php
declare(strict_types=1);

/**
 * The overlay pages OBS loads, and the state they ask for. Served before
 * any session starts: overlays never carry or set a sign-in cookie.
 *
 * GET  /overlay/<type>   the page: the same for every overlay of a type,
 *                        it reads its key from the "#" of the link
 * POST /overlay/state    the overlay's settings and signals, by key
 *                        (a plain form post, answered to any origin)
 * POST /overlay/lookup   a channel's details for a shoutout, by key
 * POST /overlay/avatars  chatters' profile pictures (ids[]), by key
 * POST /overlay/viewers  the channel's live viewer count, by key
 * POST /overlay/speech   a text read aloud with StreamOrg's voice (WAV), by key
 * GET  /overlay/special/<token>   a channel's special sound (OverlaySpecials)
 *
 * Pages run sandboxed (an origin of their own, no access to StreamOrg's
 * pages or sign-in), may be framed only by StreamOrg (the preview), and
 * may reach only StreamOrg, Twitch chat and the emote and font services
 * they need.
 */
final class OverlayController
{
    /** Handles /overlay/… and ends the request; does nothing for other paths. */
    public static function dispatch(string $path, string $method): void
    {
        if ($path === '/overlay/state' && $method === 'POST') {
            self::state();
        }

        if ($path === '/overlay/lookup' && $method === 'POST') {
            self::lookup();
        }

        if ($path === '/overlay/badges' && $method === 'POST') {
            self::badges();
        }
        if ($path === '/overlay/avatars' && $method === 'POST') {
            self::avatars();
        }
        if ($path === '/overlay/viewers' && $method === 'POST') {
            self::viewers();
        }
        if ($path === '/overlay/speech' && $method === 'POST') {
            self::speech();
        }

        if (preg_match('~^/overlay/special/([0-9a-f]{32})$~', $path, $m) && $method === 'GET') {
            self::special($m[1]);
        }

        if (preg_match('~^/overlay/([a-z_]{2,30})$~', $path, $m) && $method === 'GET') {
            self::page($m[1]);
        }

        if (str_starts_with($path, '/overlay/')) {
            http_response_code(404);
            exit;
        }
    }

    private static function page(string $type): never
    {
        $definition = OverlayTypes::get($type);

        if ($definition === null) {
            http_response_code(404);
            exit;
        }

        $live = OverlayConfig::liveUrl();

        header_remove('X-Frame-Options');
        header('X-Frame-Options: SAMEORIGIN');
        header('Referrer-Policy: no-referrer');
        header('Cache-Control: no-cache');
        header('Content-Security-Policy: sandbox allow-scripts; default-src \'none\'; script-src \'self\'; '
            . 'style-src \'self\' \'unsafe-inline\' https://fonts.googleapis.com; font-src \'self\' https://fonts.gstatic.com data:; '
            . 'img-src \'self\' https: data:; media-src \'self\' https: blob:; '
            . 'connect-src \'self\' wss://irc-ws.chat.twitch.tv https://api.betterttv.net https://7tv.io https://api.frankerfacez.com https://api.twitchinsights.net' . ($live !== '' ? ' ' . $live : '') . '; '
            . 'base-uri \'none\'; form-action \'none\'; frame-ancestors \'self\'');

        echo View::partial('overlay/page', ['type' => $type, 'definition' => $definition]);
        exit;
    }

    private static function special(string $token): never
    {
        $file = OverlaySpecials::file($token);

        if ($file === null) {
            http_response_code(404);
            exit;
        }

        header('Content-Type: audio/mpeg');
        header('Content-Length: ' . filesize($file));
        header('Cache-Control: public, max-age=86400');
        header('X-Content-Type-Options: nosniff');
        readfile($file);
        exit;
    }

    private static function lookup(): never
    {
        header('Access-Control-Allow-Origin: *');
        header('Cache-Control: no-store');

        $details = Overlays::lookup(trim((string) ($_POST['k'] ?? '')), (string) ($_POST['login'] ?? ''));

        json_response(['ok' => $details !== null, 'channel' => $details], $details !== null ? 200 : 404);
    }

    private static function badges(): never
    {
        header('Access-Control-Allow-Origin: *');
        header('Cache-Control: no-store');

        $badges = Overlays::badges(trim((string) ($_POST['k'] ?? '')));

        json_response(['ok' => $badges !== null, 'badges' => (object) ($badges ?? [])], $badges !== null ? 200 : 404);
    }

    private static function avatars(): never
    {
        header('Access-Control-Allow-Origin: *');
        header('Cache-Control: no-store');

        $avatars = Overlays::avatars(trim((string) ($_POST['k'] ?? '')), array_map('strval', (array) ($_POST['ids'] ?? [])));

        json_response(['ok' => $avatars !== null, 'avatars' => (object) ($avatars ?? [])], $avatars !== null ? 200 : 404);
    }

    /** A text read aloud (k, text, voice, lang, rate): the WAV, or 503 when StreamOrg's voice cannot read it now. */
    private static function speech(): never
    {
        header('Access-Control-Allow-Origin: *');

        $overlay = Overlays::speaker(trim((string) ($_POST['k'] ?? '')));

        if ($overlay === null) {
            http_response_code(404);
            exit;
        }

        $file = Speech::audio('overlay:' . $overlay, (string) ($_POST['text'] ?? ''), (string) ($_POST['voice'] ?? ''), (string) ($_POST['lang'] ?? ''), (float) ($_POST['rate'] ?? 1));

        self::sendAudio($file);
    }

    /** Sends a reading's WAV, or 503 without one. */
    public static function sendAudio(?string $file): never
    {
        if ($file === null || !is_readable($file)) {
            http_response_code(503);
            exit;
        }

        header('Content-Type: audio/wav');
        header('Content-Length: ' . (string) filesize($file));
        header('Cache-Control: private, max-age=3600');
        readfile($file);
        exit;
    }

    private static function viewers(): never
    {
        header('Access-Control-Allow-Origin: *');
        header('Cache-Control: no-store');

        $count = Overlays::viewers(trim((string) ($_POST['k'] ?? '')));

        json_response(['ok' => $count !== null] + ($count ?? []), $count !== null ? 200 : 404);
    }

    private static function state(): never
    {
        header('Access-Control-Allow-Origin: *');
        header('Cache-Control: no-store');
        header('Referrer-Policy: no-referrer');

        $state = Overlays::state(
            trim((string) ($_POST['k'] ?? '')),
            (int) ($_POST['v'] ?? 0),
            (int) ($_POST['since'] ?? -1)
        );

        json_response($state ?? ['ok' => false, 'state' => 'unknown'], $state === null ? 404 : 200);
    }
}
