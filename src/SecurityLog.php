<?php
declare(strict_types=1);

/**
 * Records who reaches StreamOrg, for Administration → Usage → Security.
 *
 * Every request the application answers (Apache serves files on its own)
 * is counted per day by class, robot and country (security_days):
 *   person   someone signed in (streamer or viewer)
 *   visitor  anyone else with a browser
 *   bot      a crawler that says what it is (search engines, AI, SEO tools…)
 *   tool     a script or library (curl, python-requests, an empty agent…)
 *   scanner  a request for things StreamOrg never has (wp-login.php, .env,
 *            .git…), whoever sends it
 * People's and visitors' calls to the application's own endpoints (not
 * pages) are left out, so the numbers are pages and robots' requests.
 * Robots, scripts and scanners are also kept per address for 30 days
 * (security_ips); sign-ins and failed or blocked attempts for 90 days
 * (security_events). Recording never gets in the way of a request.
 */
final class SecurityLog
{
    /** Days the per-day counts are kept. */
    public const KEEP_DAYS = 400;

    /** Days the robots' addresses are kept. */
    public const KEEP_IPS = 30;

    /** Days sign-in events are kept. */
    public const KEEP_EVENTS = 90;

    public const CLASSES = ['person', 'visitor', 'bot', 'tool', 'scanner'];

    /** Addresses that are not visits: the health check, overlays in OBS, Twitch's notifications. */
    private const SKIP = '#^/(healthz|twitch/eventsub|overlay(/|$))#';

    /** Paths StreamOrg never serves, asked for by vulnerability scanners. */
    private const PROBE = '#(^/(wp-|wordpress|xmlrpc|phpmyadmin|pma|myadmin|cgi-bin|boaform|hnap1|actuator|solr|owa/|autodiscover|vendor/|server-status|telescope|_ignition|debug/|console/|admin\.php|setup\.php|shell|webdav|remote/|sdk$|geoserver|\.vscode))|\.(php\d?|asp|aspx|jsp|cgi|env|git|sql|bak|old|ini|ya?ml|log|tar|gz|zip|rar|7z)(/|$)|/\.(env|git|aws|ssh|svn|hg|DS_Store|htaccess|htpasswd)#i';

    /**
     * Robots by the name in their user agent: the pattern, the name shown,
     * and their kind (search, ai, seo, social, monitor, tool, other).
     */
    private const ROBOTS = [
        ['googlebot|google-inspectiontool|storebot-google', 'Googlebot', 'search'],
        ['bingbot|bingpreview|msnbot', 'Bingbot', 'search'],
        ['yandex', 'Yandex', 'search'],
        ['duckduckbot|duckassistbot', 'DuckDuckGo', 'search'],
        ['baiduspider', 'Baidu', 'search'],
        ['applebot', 'Applebot', 'search'],
        ['petalbot', 'PetalBot', 'search'],
        ['seznambot', 'Seznam', 'search'],
        ['qwant', 'Qwant', 'search'],
        ['gptbot|chatgpt-user|oai-searchbot', 'OpenAI', 'ai'],
        ['perplexity', 'Perplexity', 'ai'],
        ['bytespider|tiktokspider', 'ByteDance', 'ai'],
        ['ccbot', 'Common Crawl', 'ai'],
        ['google-extended|googleother|google-cloudvertexbot', 'Google AI', 'ai'],
        ['meta-externalagent|meta-externalfetcher|facebookbot', 'Meta AI', 'ai'],
        ['amazonbot', 'Amazonbot', 'ai'],
        ['cohere-ai|cohere-training', 'Cohere', 'ai'],
        ['diffbot', 'Diffbot', 'ai'],
        ['youbot', 'You.com', 'ai'],
        ['mistralai-user', 'Mistral', 'ai'],
        ['ahrefsbot|ahrefssiteaudit', 'Ahrefs', 'seo'],
        ['semrushbot|siteauditbot', 'Semrush', 'seo'],
        ['mj12bot', 'Majestic', 'seo'],
        ['dotbot|rogerbot', 'Moz', 'seo'],
        ['dataforseobot', 'DataForSEO', 'seo'],
        ['blexbot', 'BLEXBot', 'seo'],
        ['serpstatbot', 'Serpstat', 'seo'],
        ['barkrowler', 'Babbar', 'seo'],
        ['censysinspect|censys', 'Censys', 'seo'],
        ['expanse|paloalto', 'Palo Alto Expanse', 'seo'],
        ['internet-measurement|internetmeasurement', 'Driftnet', 'seo'],
        ['facebookexternalhit|facebookcatalog', 'Facebook preview', 'social'],
        ['twitterbot', 'X preview', 'social'],
        ['discordbot', 'Discord preview', 'social'],
        ['telegrambot', 'Telegram preview', 'social'],
        ['whatsapp', 'WhatsApp preview', 'social'],
        ['slackbot|slack-imgproxy', 'Slack preview', 'social'],
        ['linkedinbot', 'LinkedIn preview', 'social'],
        ['redditbot', 'Reddit preview', 'social'],
        ['skypeuripreview', 'Skype preview', 'social'],
        ['iframely|embedly', 'Link preview', 'social'],
        ['uptimerobot', 'UptimeRobot', 'monitor'],
        ['pingdom', 'Pingdom', 'monitor'],
        ['statuscake', 'StatusCake', 'monitor'],
        ['betteruptime|better stack', 'Better Stack', 'monitor'],
        ['curl/', 'curl', 'tool'],
        ['wget', 'Wget', 'tool'],
        ['python-requests|python-urllib|aiohttp|httpx|python/', 'Python', 'tool'],
        ['go-http-client', 'Go', 'tool'],
        ['okhttp', 'OkHttp', 'tool'],
        ['java/|apache-httpclient', 'Java', 'tool'],
        ['node-fetch|axios|undici|node\.js', 'Node.js', 'tool'],
        ['libwww-perl|lwp::', 'Perl', 'tool'],
        ['scrapy', 'Scrapy', 'tool'],
        ['headlesschrome|phantomjs|puppeteer|playwright|selenium', 'Headless browser', 'tool'],
        ['zgrab|masscan|nmap|nuclei|nikto|sqlmap|gobuster|dirbuster|wpscan', 'Scanner tool', 'tool'],
        ['bot\b|bot/|crawler|spider|crawl|slurp|fetcher|scraper|preview|compatible; [a-z-]+/', 'Other robot', 'other'],
    ];

    /**
     * What a user agent is: its class (person and visitor are decided
     * later; here "browser"), the robot's name and kind.
     *
     * @return array{class:string, agent:string, kind:string}
     */
    public static function agent(string $userAgent): array
    {
        $ua = trim($userAgent);

        if ($ua === '' || $ua === '-') {
            return ['class' => 'tool', 'agent' => 'No user agent', 'kind' => 'tool'];
        }

        foreach (self::ROBOTS as [$pattern, $name, $kind]) {
            if (preg_match('#' . $pattern . '#i', $ua)) {
                return ['class' => $kind === 'tool' ? 'tool' : 'bot', 'agent' => $name, 'kind' => $kind];
            }
        }

        if (!preg_match('#^Mozilla/|^Opera/#', $ua)) {
            return ['class' => 'tool', 'agent' => 'Other script', 'kind' => 'tool'];
        }

        return ['class' => 'browser', 'agent' => '', 'kind' => ''];
    }

    /** The kind of a robot by its name, for the screens ('' when not a robot). */
    public static function kindOf(string $agent): string
    {
        foreach (self::ROBOTS as [, $name, $kind]) {
            if ($name === $agent) {
                return $kind;
            }
        }

        return in_array($agent, ['No user agent', 'Other script'], true) ? 'tool' : '';
    }

    /** Whether a path is a scanner's probe. */
    public static function isProbe(string $path): bool
    {
        return (bool) preg_match(self::PROBE, $path);
    }

    /**
     * Counts this request, after it was answered (see the class). $session
     * says whether a session cookie came with it; without one, nobody can
     * be signed in and no session is started.
     */
    public static function recordRequest(string $method, string $path, bool $session): void
    {
        try {
            if (preg_match(self::SKIP, $path)) {
                return;
            }

            $status = http_response_code() ?: 200;
            $ua     = (string) ($_SERVER['HTTP_USER_AGENT'] ?? '');
            $agent  = self::agent($ua);
            $class  = $agent['class'];

            if (self::isProbe($path)) {
                $class = 'scanner';
            } elseif ($class === 'browser') {
                $class = $session && (Auth::id() !== null || Viewers::current() !== null) ? 'person' : 'visitor';

                if (!self::isPage($method)) {
                    return;
                }
            }

            $ip  = client_ip();
            $geo = GeoIp::lookup($ip);
            $pdo = Database::connection();

            $pdo->prepare(
                'INSERT INTO security_days (day, class, agent, country, status, hits) VALUES (current_date, ?, ?, ?, ?, 1)
                 ON CONFLICT (day, class, agent, country, status) DO UPDATE SET hits = security_days.hits + 1'
            )->execute([$class, $agent['agent'], $geo['country'], intdiv($status, 100) * 100]);

            if (in_array($class, ['bot', 'tool', 'scanner'], true) && $ip !== null) {
                $pdo->prepare(
                    'INSERT INTO security_ips (day, ip, class, agent, country, asn, hits, errors, last_path, last_ua) VALUES (current_date, ?, ?, ?, ?, ?, 1, ?, ?, ?)
                     ON CONFLICT (day, ip) DO UPDATE SET hits = security_ips.hits + 1, errors = security_ips.errors + excluded.errors,
                            class = CASE WHEN excluded.class = \'scanner\' THEN \'scanner\' ELSE security_ips.class END,
                            agent = excluded.agent, last_at = now(), last_path = excluded.last_path, last_ua = excluded.last_ua'
                )->execute([$ip, $class, $agent['agent'], $geo['country'], $geo['asn'], $status >= 400 ? 1 : 0, mb_substr($method . ' ' . $path, 0, 200), mb_substr($ua, 0, 300)]);
            }
        } catch (Throwable) {
        }
    }

    /**
     * Records a sign-in event: 'login' (a session began), 'failed' (wrong
     * credentials or code), 'blocked' (refused for too many attempts).
     * $scope is the form (login, signup, reset, viewer, cosmetic_code…).
     */
    public static function event(string $kind, string $scope = '', ?int $userId = null, string $subject = ''): void
    {
        try {
            $ip  = client_ip();
            $geo = GeoIp::lookup($ip);

            Database::connection()->prepare(
                'INSERT INTO security_events (kind, scope, ip, country, asn, user_id, subject, user_agent) VALUES (?, ?, ?, ?, ?, ?, ?, ?)'
            )->execute([$kind, $scope, $ip, $geo['country'], $geo['asn'], $userId, mb_substr($subject, 0, 120), mb_substr((string) ($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 300)]);
        } catch (Throwable) {
        }
    }

    /** Drops what is past its keeping time. */
    public static function prune(): void
    {
        $pdo = Database::connection();
        $pdo->exec('DELETE FROM security_days WHERE day < current_date - ' . self::KEEP_DAYS);
        $pdo->exec('DELETE FROM security_ips WHERE day < current_date - ' . self::KEEP_IPS);
        $pdo->exec("DELETE FROM security_events WHERE at < now() - interval '" . self::KEEP_EVENTS . " days'");
    }

    /** Whether the answer was a page (HTML) to a GET, rather than a call from a page. */
    private static function isPage(string $method): bool
    {
        if ($method !== 'GET' || !empty($_SERVER['HTTP_TURBO_FRAME'])) {
            return false;
        }

        foreach (headers_list() as $header) {
            if (stripos($header, 'content-type:') === 0) {
                return stripos($header, 'text/html') !== false;
            }
        }

        return true;
    }
}
