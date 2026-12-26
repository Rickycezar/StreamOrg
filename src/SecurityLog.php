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
 *            .git…), whoever sends it, with what it was after as its agent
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

    /** Different names tried by an address in a day that make it suspicious. */
    public const SUSPECT_NAMES = 3;

    /** Failed tries on the same name by an address in a day that make it suspicious. */
    public const SUSPECT_TRIES = 5;

    public const CLASSES = ['person', 'visitor', 'bot', 'tool', 'scanner'];

    /** Addresses that are not visits: the health check, overlays in OBS, Twitch's notifications. */
    private const SKIP = '#^/(healthz|twitch/eventsub|overlay(/|$))#';

    /**
     * Paths StreamOrg never serves, asked for by vulnerability scanners, by
     * what they are after; the first that matches names the probe.
     */
    private const PROBES = [
        'wordpress' => '/wp-|/wordpress|/xmlrpc\.php|/wp/|/wlwmanifest\.xml',
        'source'    => '/\.(git|svn|hg|bzr|DS_Store|vscode|idea)|/(composer|package)(-lock)?\.(json|lock)$',
        'secrets'   => '/\.(env|aws|ssh|docker|kube|npmrc|netrc|htaccess|htpasswd)|\.env(\.|$)|/(id_rsa|credentials|secrets?|config)(\.(json|ya?ml|php|ini|txt|bak))?$|\.(ini|ya?ml|toml|pem|key)$',
        'backup'    => '\.(sql|bak|old|backup|dump|tar|t?gz|zip|rar|7z|log)$|/(backups?|dumps?)(/|$)',
        'dbadmin'   => '/(phpmyadmin|pma|myadmin|mysqladmin|dbadmin|adminer|pgadmin)',
        'framework' => '/(_ignition|telescope|horizon/|_profiler|app_dev\.php|vendor/|storage/logs|laravel|symfony|rails/|_next/|__debug__|debug/|console(/|$)|elmah)',
        'cms'       => '/(administrator(/|$)|joomla|drupal|magento|typo3|umbraco|sitecore|prestashop|opencart|bitrix|components/com_|sites/default|user/register|downloader/)',
        'java'      => '/(actuator|manager/html|jenkins|solr|struts|jmx-console|web-console|invoker/|druid|geoserver|nacos|hudson)|\.(jsp|jspx|do|action)$',
        'microsoft' => '/(owa(/|$)|ecp(/|$)|autodiscover|_vti_|_layouts|aspnet_client|trace\.axd|webdav)|\.(asp|aspx|ashx|asmx|axd)$',
        'device'    => '/(cgi-bin|boaform|hnap1|goform|setup\.cgi|gponform|device\.rsp|sdk($|/)|remote/|dana-na|vpn/|sslvpn|global-protect|\+cscoe|webui|evox)|\.cgi$',
        'server'    => '/(server-status|server-info|phpinfo|nginx_status|metrics$|portainer|grafana|kibana|_cat/|_search$)',
        'php'       => '\.(php\d?|phtml|phar)(/|$)',
    ];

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

    /** What a scanner's probe is after, by its path (a key of PROBES), or '' when it is no probe. */
    public static function probe(string $path): string
    {
        foreach (self::PROBES as $target => $pattern) {
            if (preg_match('#' . $pattern . '#i', $path)) {
                return $target;
            }
        }

        return '';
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

            $probe  = self::probe($path);

            if ($probe !== '') {
                $class          = 'scanner';
                $agent['agent'] = $probe;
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
                            agent = CASE WHEN security_ips.class = \'scanner\' AND excluded.class <> \'scanner\' THEN security_ips.agent ELSE excluded.agent END,
                            last_at = now(), last_path = CASE WHEN security_ips.class = \'scanner\' AND excluded.class <> \'scanner\' THEN security_ips.last_path ELSE excluded.last_path END, last_ua = excluded.last_ua'
                )->execute([$ip, $class, $agent['agent'], $geo['country'], $geo['asn'], $status >= 400 ? 1 : 0, mb_substr($method . ' ' . $path, 0, 200), mb_substr($ua, 0, 300)]);
            }
        } catch (Throwable) {
        }
    }

    /**
     * Records a sign-in event: 'login' (a session began), 'failed' (wrong
     * credentials or code), 'blocked' (refused for too many attempts).
     * $scope is the form (login, viewer, password, vault, cosmetic_code).
     *
     * A typed name is kept when it is an account's. Any other may be a
     * password typed in the wrong box: it waits encrypted for a day and is
     * erased, unless the address proves suspicious (judge()).
     */
    public static function event(string $kind, string $scope = '', ?int $userId = null, string $subject = ''): void
    {
        try {
            $ip     = client_ip();
            $geo    = GeoIp::lookup($ip);
            $pdo    = Database::connection();
            $failed = $kind !== 'login';

            [$subject, $who, $sealed] = $failed ? self::identify($scope, mb_substr($subject, 0, 120)) : ['', '', null];

            $pdo->prepare(
                'INSERT INTO security_events (kind, scope, ip, country, asn, user_id, subject, who, sealed, user_agent) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
            )->execute([$kind, $scope, $ip, $geo['country'], $geo['asn'], $userId, $subject, $who, $sealed, mb_substr((string) ($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 300)]);

            if ($failed && $ip !== null) {
                self::judge($ip);
            }
        } catch (Throwable) {
        }
    }

    /** A keyed code of a typed text: tells equal ones apart from different ones, not what they were. */
    public static function code(string $typed): string
    {
        return substr(hash_hmac('sha256', 'signin-name:' . mb_strtolower(trim($typed)), (string) Config::get('security.app_key', '')), 0, 32);
    }

    /**
     * What to keep of the name in a failed attempt: the text (an account's
     * only), who it stands for (u<id>, v<id>, n:<code> or '') and the
     * unknown name, encrypted.
     *
     * @return array{0:string, 1:string, 2:?string}
     */
    private static function identify(string $scope, string $subject): array
    {
        if ($scope === 'cosmetic_code') {
            return [$subject, '', null];
        }

        if (in_array($scope, ['password', 'vault'], true)) {
            return [$subject, 'u' . $subject, null];
        }

        $pdo = Database::connection();

        if (preg_match('/^viewer#(\d+)$/', $subject, $m)) {
            $owner = $pdo->prepare('SELECT user_id FROM viewers WHERE id = ?');
            $owner->execute([$m[1]]);
            $userId = $owner->fetchColumn();

            return [$subject, $userId ? 'u' . $userId : 'v' . $m[1], null];
        }

        $typed = trim((string) preg_replace('/^viewer:/', '', $subject));

        if ($typed === '') {
            return ['', '', null];
        }

        $found = $pdo->prepare(
            "SELECT 'u' || u.id FROM users u LEFT JOIN twitch_connections tc ON tc.user_id = u.id
              WHERE u.username = CAST(:t AS citext) OR u.email = CAST(:t AS citext) OR lower(tc.twitch_login) = lower(:t)
             UNION ALL
             SELECT CASE WHEN v.user_id IS NULL THEN 'v' || v.id ELSE 'u' || v.user_id END FROM viewers v
              WHERE v.username = CAST(:t AS citext) OR v.email = CAST(:t AS citext) OR lower(v.twitch_login) = lower(:t)
             LIMIT 1"
        );
        $found->execute(['t' => $typed]);
        $who = $found->fetchColumn();

        if ($who !== false) {
            return [$typed, (string) $who, null];
        }

        return Crypto::isReady() ? ['', 'n:' . self::code($typed), Crypto::encrypt($typed)] : ['', '', null];
    }

    /**
     * Whether an address looks suspicious over the last day, marking its
     * attempts and uncovering the names behind it: SUSPECT_NAMES different
     * names (one account's username, e-mail and channel count once) mark
     * all of them; SUSPECT_TRIES on the same name mark that name's only, so
     * someone who forgot a password uncovers nothing else they typed.
     */
    private static function judge(string $ip): void
    {
        $pdo  = Database::connection();
        $mine = "ip = ? AND kind IN ('failed', 'blocked') AND scope <> 'cosmetic_code' AND who <> '' AND at > now() - interval '1 day'";

        $tries = $pdo->prepare("SELECT who, count(*) FROM security_events WHERE $mine GROUP BY who");
        $tries->execute([$ip]);
        $tries = array_map('intval', $tries->fetchAll(PDO::FETCH_KEY_PAIR));

        $names   = count($tries) >= self::SUSPECT_NAMES;
        $suspect = $names ? array_keys($tries) : array_keys(array_filter($tries, static fn (int $n): bool => $n >= self::SUSPECT_TRIES));

        foreach ($suspect as $who) {
            $pdo->prepare("UPDATE security_events SET flag = ? WHERE $mine AND who = ? AND flag NOT IN (?, 'names')")
                ->execute([$names ? 'names' : 'account', $ip, $who, $names ? 'names' : 'account']);

            $hidden = $pdo->prepare("SELECT id, sealed FROM security_events WHERE $mine AND who = ? AND sealed IS NOT NULL");
            $hidden->execute([$ip, $who]);

            foreach ($hidden->fetchAll() as $row) {
                $pdo->prepare('UPDATE security_events SET subject = ?, sealed = NULL WHERE id = ?')->execute([(string) Crypto::decrypt($row['sealed']), $row['id']]);
            }
        }
    }

    /**
     * Someone just signed in with $password: when they had typed it as the
     * name in a failed attempt from the same address in the last day, that
     * name is erased. Compared in memory; nothing about it is stored.
     */
    public static function forgetTyped(#[\SensitiveParameter] string $password): void
    {
        try {
            $ip    = client_ip();
            $typed = trim($password);

            if ($ip === null || $typed === '') {
                return;
            }

            Database::connection()->prepare(
                "UPDATE security_events SET subject = '', sealed = NULL, who = ''
                  WHERE ip = ? AND who = ? AND at > now() - interval '1 day'"
            )->execute([$ip, 'n:' . self::code(mb_substr($typed, 0, 120))]);
        } catch (Throwable) {
        }
    }

    /** Sorts the names recorded before they were sealed (who is NULL), as event() would have. */
    private static function sortOld(): void
    {
        $pdo = Database::connection();
        $ips = [];

        foreach ($pdo->query("SELECT id, scope, ip, subject FROM security_events WHERE who IS NULL AND kind IN ('failed', 'blocked') ORDER BY id LIMIT 5000")->fetchAll() as $row) {
            [$subject, $who, $sealed] = self::identify((string) $row['scope'], (string) $row['subject']);
            $pdo->prepare('UPDATE security_events SET subject = ?, who = ?, sealed = ? WHERE id = ?')->execute([$subject, $who, $sealed, $row['id']]);
            $ips[(string) $row['ip']] = true;
        }

        foreach (array_keys(array_diff_key($ips, ['' => true])) as $ip) {
            self::judge((string) $ip);
        }
    }

    /** Drops what is past its keeping time, and the unknown names whose day passed without their address proving suspicious. */
    public static function prune(): void
    {
        $pdo = Database::connection();
        $pdo->exec('DELETE FROM security_days WHERE day < current_date - ' . self::KEEP_DAYS);
        $pdo->exec('DELETE FROM security_ips WHERE day < current_date - ' . self::KEEP_IPS);
        $pdo->exec("DELETE FROM security_events WHERE at < now() - interval '" . self::KEEP_EVENTS . " days'");

        self::sortOld();
        $pdo->exec("UPDATE security_events SET sealed = NULL, who = '' WHERE sealed IS NOT NULL AND at < now() - interval '1 day'");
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
