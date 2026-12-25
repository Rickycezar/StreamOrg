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
        foreach (['/wp-login.php', '/.env', '/.git/config', '/phpmyadmin/', '/backup.sql', '/cgi-bin/luci', '/vendor/phpunit/x', '/admin.php'] as $path) {
            self::assertTrue(SecurityLog::isProbe($path), $path);
        }

        foreach (['/', '/login', '/content/calendar', '/admin/usage/security', '/games/boss-draw/profiles', '/me/game'] as $path) {
            self::assertFalse(SecurityLog::isProbe($path), $path);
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
        self::assertSame([['bot', 'Bingbot', 2], ['scanner', '', 1]], $days, 'The health check is not a visit.');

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
        self::assertSame(['failed', 'login', 'phpunit-nobody'], $row);

        AuthThrottle::record('signup', 'phpunit-new', false);
        AuthThrottle::record('reset', 'reset:phpunit-lost', false);
        self::assertSame(1, (int) $this->pdo->query("SELECT count(*) FROM security_events WHERE ip = '203.0.113.20'")->fetchColumn(), 'Signing up or asking for a new password is not a failed sign-in.');
    }

    public function testFlagsAndUnknownPlaces(): void
    {
        self::assertSame('🇧🇷', GeoIp::flag('BR'));
        self::assertSame('🌐', GeoIp::flag(''));
        self::assertSame(['country' => '', 'asn' => ''], GeoIp::lookup('192.168.0.10'), 'Private addresses have no place.');
    }
}
