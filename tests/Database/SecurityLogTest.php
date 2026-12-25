<?php
declare(strict_types=1);

/** Administration → Usage → Security: telling robots, scripts and scanners apart, counting requests, and sign-in events. */
final class SecurityLogTest extends DatabaseTestCase
{
    public function testUserAgentsAreToldApart(): void
    {
        self::assertSame(['class' => 'bot', 'agent' => 'Googlebot', 'kind' => 'search'], SecurityLog::agent('Mozilla/5.0 (compatible; Googlebot/2.1; +http://www.google.com/bot.html)'));
        self::assertSame('Other robot', SecurityLog::agent('Mozilla/5.0 (compatible; Some-User/1.0; +https://example.com)')['agent']);
        self::assertSame('browser', SecurityLog::agent('Mozilla/5.0 (compatible; MSIE 10.0; Windows NT 6.1)')['class']);
        self::assertSame('ai', SecurityLog::agent('Mozilla/5.0 (compatible; GPTBot/1.2)')['kind']);
        self::assertSame(['class' => 'tool', 'agent' => 'curl', 'kind' => 'tool'], SecurityLog::agent('curl/8.5.0'));
        self::assertSame('tool', SecurityLog::agent('')['class']);
        self::assertSame('Other script', SecurityLog::agent('SomeLibrary 1.0')['agent']);
        self::assertSame('Other robot', SecurityLog::agent('Mozilla/5.0 (compatible; NewCrawler/0.1)')['agent']);
        self::assertSame('browser', SecurityLog::agent('Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0 Safari/537.36')['class']);
        self::assertSame('search', SecurityLog::kindOf('Bingbot'));
    }

    public function testScannersProbesAreRecognised(): void
    {
        $probes = [
            '/wp-login.php' => 'wordpress', '/blog/wp-content/plugins/x/readme.txt' => 'wordpress', '/xmlrpc.php' => 'wordpress', '/.env' => 'secrets', '/api/.env.production' => 'secrets',
            '/.git/config' => 'source', '/backup.sql' => 'backup', '/phpmyadmin/' => 'dbadmin', '/vendor/phpunit/x' => 'framework', '/_ignition/health-check' => 'framework',
            '/administrator/index.php' => 'cms', '/actuator/env' => 'java', '/owa/auth' => 'microsoft', '/cgi-bin/luci' => 'device', '/phpinfo.php' => 'server', '/shell.php' => 'php',
        ];

        foreach ($probes as $path => $target) {
            self::assertSame($target, SecurityLog::probe($path), $path);
        }

        foreach (['/', '/games/boss-draw/profiles', '/games/boss-draw/texts/overrides/pt-BR.json', '/robots.txt', '/favicon.ico', '/static/logo.png'] as $path) {
            self::assertSame('', SecurityLog::probe($path), $path);
        }
    }

    public function testNoPageOfStreamOrgLooksLikeAProbe(): void
    {
        preg_match_all("#^\s+'(/[^']*)'\s*=>#m", (string) file_get_contents(dirname(__DIR__, 2) . '/public/index.php'), $m);
        self::assertGreaterThan(200, count($m[1]));

        foreach ($m[1] as $path) {
            self::assertSame('', SecurityLog::probe($path), $path);
        }
    }

    public function testRequestsAreCountedByClassAndRobotsByAddress(): void
    {
        $this->pdo->exec('DELETE FROM security_days WHERE day = current_date');
        $this->pdo->exec('DELETE FROM security_ips WHERE day = current_date');
        $_SERVER['REMOTE_ADDR'] = '203.0.113.9';

        $_SERVER['HTTP_USER_AGENT'] = 'Mozilla/5.0 (compatible; bingbot/2.0)';
        SecurityLog::recordRequest('GET', '/', false);
        SecurityLog::recordRequest('GET', '/catalog', false);
        $_SERVER['HTTP_USER_AGENT'] = 'Mozilla/5.0 (X11; Linux x86_64) Firefox/133.0';
        SecurityLog::recordRequest('GET', '/wp-login.php', false);
        SecurityLog::recordRequest('GET', '/healthz', false);

        $days = $this->pdo->query('SELECT class, agent, hits FROM security_days WHERE day = current_date ORDER BY class')->fetchAll(PDO::FETCH_NUM);
        self::assertSame([['bot', 'Bingbot', 2], ['scanner', 'wordpress', 1]], $days, 'The health check is not a visit.');

        $ip = $this->pdo->query("SELECT class, hits, last_path FROM security_ips WHERE ip = '203.0.113.9'")->fetch(PDO::FETCH_NUM);
        self::assertSame(['scanner', 3, 'GET /wp-login.php'], $ip, 'An address that probed once stays marked as a scanner.');
    }

    public function testSignInEventsAndNewCountries(): void
    {
        $user = $this->createUser('phpunit_security_user');
        $admin = $this->createUser('phpunit_security_admin');
        $this->pdo->exec("UPDATE users SET role = 'admin' WHERE id = $admin");

        $insert = $this->pdo->prepare("INSERT INTO security_events (at, kind, scope, ip, country, user_id, subject) VALUES (now() - ?::interval, ?, 'login', ?, ?, ?, ?)");
        $insert->execute(['3 days', 'login', '198.51.100.1', 'BR', $user, '']);
        $insert->execute(['1 hour', 'login', '198.51.100.2', 'DE', $user, '']);
        $insert->execute(['2 hours', 'login', '198.51.100.3', 'FR', $admin, '']);
        $insert->execute(['1 day', 'login', '198.51.100.4', 'BR', $admin, '']);
        $insert->execute(['2 hours', 'failed', '198.51.100.9', 'US', null, 'phpunit-guess']);

        $without = (new UsageStats(7, false))->security();
        $unusual = array_column($without['unusual'], 'country', 'id');
        self::assertSame('DE', $unusual[$user] ?? null, 'The first sign-in from Germany after Brazil stands out.');
        self::assertArrayNotHasKey($admin, $unusual, 'Administrators are left out unless asked.');
        self::assertContains('198.51.100.9', array_column($without['attackers'], 'ip'));

        $with = array_column((new UsageStats(7, true))->security()['unusual'], 'country', 'id');
        self::assertSame('FR', $with[$admin] ?? null);
    }

    public function testFailedAttemptsAreLogged(): void
    {
        $_SERVER['REMOTE_ADDR'] = '203.0.113.20';
        AuthThrottle::record('login', 'phpunit-nobody', false);

        $row = $this->pdo->query("SELECT kind, scope, subject FROM security_events WHERE ip = '203.0.113.20'")->fetch(PDO::FETCH_NUM);
        self::assertSame(['failed', 'login', ''], $row, 'A name that is no account\'s is not kept as text.');
        self::assertSame(0, (int) $this->pdo->query("SELECT count(*) FROM auth_attempts WHERE subject LIKE '%phpunit-nobody%'")->fetchColumn());

        AuthThrottle::record('signup', 'phpunit-new', false);
        AuthThrottle::record('reset', 'reset:phpunit-lost', false);
        self::assertSame(1, (int) $this->pdo->query("SELECT count(*) FROM security_events WHERE ip = '203.0.113.20'")->fetchColumn(), 'Signing up or asking for a new password is not a failed sign-in.');
    }

    /** The names kept for an address, oldest first. */
    private function names(string $ip): array
    {
        return $this->pdo->query("SELECT subject FROM security_events WHERE ip = '$ip' AND kind <> 'login' ORDER BY id")->fetchAll(PDO::FETCH_COLUMN);
    }

    private function tryNames(string $ip, string ...$names): void
    {
        $_SERVER['REMOTE_ADDR'] = $ip;

        foreach ($names as $name) {
            SecurityLog::event('failed', 'login', null, $name);
        }
    }

    public function testThreeDifferentNamesUncoverAll(): void
    {
        $this->createUser('phpunit_real_name');
        $this->tryNames('203.0.113.21', 'phpunit_REAL_name', 'phpunit-made-up');
        self::assertSame(['phpunit_REAL_name', ''], $this->names('203.0.113.21'), 'Only an account\'s name shows at first.');

        $this->tryNames('203.0.113.21', 'phpunit-other');
        self::assertSame(['phpunit_REAL_name', 'phpunit-made-up', 'phpunit-other'], $this->names('203.0.113.21'));

        $suspect = array_column((new UsageStats(7, true))->security()['suspects'], null, 'ip')['203.0.113.21'];
        self::assertTrue((bool) $suspect['by_names']);
        self::assertSame(3, (int) $suspect['names_n']);
        self::assertSame('phpunit_real_name', $suspect['names'][0]['account']['name'], 'Real accounts come first.');
        self::assertNull($suspect['names'][1]['account']);
    }

    public function testOneAccountsNamesCountOnce(): void
    {
        $user = $this->createUser('phpunit_same_person');
        $this->pdo->exec("UPDATE users SET email = 'phpunit_same@x.test' WHERE id = $user");
        $this->tryNames('203.0.113.24', 'phpunit_same_person', 'phpunit_same@x.test', 'my secret pass');

        self::assertSame(['phpunit_same_person', 'phpunit_same@x.test', ''], $this->names('203.0.113.24'), 'A slip after two names of the same account stays hidden.');
        self::assertArrayNotHasKey('203.0.113.24', array_column((new UsageStats(7, true))->security()['suspects'], null, 'ip'));
    }

    public function testFiveTriesOnOneNameUncoverOnlyThatName(): void
    {
        $this->createUser('phpunit_forgetful');
        $this->tryNames('203.0.113.25', 'my secret pass', ...array_fill(0, 5, 'phpunit_forgetful'));
        self::assertSame('', $this->names('203.0.113.25')[0]);

        $this->tryNames('203.0.113.26', ...array_fill(0, 4, 'phpunit-ghost'));
        self::assertSame(['', '', '', ''], $this->names('203.0.113.26'));
        $this->tryNames('203.0.113.26', 'phpunit-ghost');
        self::assertSame(array_fill(0, 5, 'phpunit-ghost'), $this->names('203.0.113.26'));

        $suspects = array_column((new UsageStats(7, true))->security()['suspects'], null, 'ip');
        self::assertSame(5, (int) $suspects['203.0.113.25']['same']);
        self::assertFalse((bool) $suspects['203.0.113.25']['by_names']);
        self::assertSame(5, (int) $suspects['203.0.113.26']['same']);
    }

    public function testUnknownNamesAreErasedAfterADay(): void
    {
        $this->tryNames('203.0.113.27', 'my secret pass');
        $this->pdo->exec("UPDATE security_events SET at = now() - interval '25 hours' WHERE ip = '203.0.113.27'");
        $this->pdo->exec("INSERT INTO security_events (at, kind, scope, ip, subject) VALUES (now() - interval '2 days', 'failed', 'login', '203.0.113.27', 'typed before 105')");
        SecurityLog::prune();

        self::assertSame([['', '', null], ['', '', null]], $this->pdo->query("SELECT subject, who, sealed FROM security_events WHERE ip = '203.0.113.27'")->fetchAll(PDO::FETCH_NUM));
    }

    public function testAPasswordTypedAsTheNameIsErasedOnSignIn(): void
    {
        $this->tryNames('203.0.113.22', 'My Secret Pass', 'someone', 'someone else');
        $this->tryNames('203.0.113.23', 'My Secret Pass', 'someone', 'someone else');

        $_SERVER['REMOTE_ADDR'] = '203.0.113.22';
        SecurityLog::forgetTyped(' my secret pass');

        self::assertSame(['', 'someone', 'someone else'], $this->names('203.0.113.22'));
        self::assertSame(['My Secret Pass', 'someone', 'someone else'], $this->names('203.0.113.23'), 'Another address keeps its own.');
    }

    public function testFlagsAndUnknownPlaces(): void
    {
        self::assertSame('🇧🇷', GeoIp::flag('BR'));
        self::assertSame('🌐', GeoIp::flag(''));
        self::assertSame(['country' => '', 'asn' => ''], GeoIp::lookup('192.168.0.10'), 'Private addresses have no place.');
    }
}
