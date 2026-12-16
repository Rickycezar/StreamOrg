<?php
declare(strict_types=1);

/**
 * Accounts near each other on Administration → Users: linked by a shared
 * public network (an IPv4 address, an IPv6 /64), never by a private or
 * reserved address such as a proxy's.
 */
final class UserInsightsTest extends DatabaseTestCase
{
    private function session(int $userId, string $ip, string $agent = 'Mozilla/5.0 (X11; Linux x86_64) Firefox/133.0'): void
    {
        $this->pdo->prepare('INSERT INTO user_sessions (user_id, token_hash, ip, user_agent) VALUES (?, ?, ?, ?)')
            ->execute([$userId, bin2hex(random_bytes(16)), $ip, $agent]);
    }

    public function testASharedPublicNetworkLinksAccountsAndAPrivateOneDoesNot(): void
    {
        $ana  = $this->createUser('phpunit_ana');
        $bia  = $this->createUser('phpunit_bia');
        $caio = $this->createUser('phpunit_caio');

        $this->session($ana, '189.4.2.77');
        $this->session($bia, '189.4.2.77');
        $this->session($ana, '2804:14c:aaaa:1::5');
        $this->session($caio, '2804:14c:aaaa:1::99');
        $this->session($bia, '10.0.0.2');
        $this->session($caio, '10.0.0.2');

        $group = array_values(array_filter(UserInsights::groups(), static fn (array $g): bool => in_array($ana, array_column($g['users'], 'id'), true)));

        self::assertCount(1, $group, 'One group, linked through Ana.');
        self::assertEqualsCanonicalizing([$ana, $bia, $caio], array_column($group[0]['users'], 'id'));
        self::assertNotContains('10.0.0.2', array_column($group[0]['networks'], 'network'), 'A private address links nobody.');

        $near = UserInsights::totals();
        self::assertSame(2, $near[$ana]['near']);
        self::assertSame(1, $near[$bia]['near'], 'Bia and Caio only share a private address.');

        $access = UserInsights::profile($caio)['access'];
        self::assertSame(['phpunit_ana'], array_column($access['near'], 'username'));
        self::assertTrue($access['near'][0]['same_agent']);
        self::assertCount(2, $access['sessions'], 'Every sign-in is listed, private ones too.');
    }

    public function testAdministratorsAreNeverCompared(): void
    {
        $dani  = $this->createUser('phpunit_dani');
        $admin = $this->createUser('phpunit_boss');
        $this->pdo->prepare("UPDATE users SET role = 'admin' WHERE id = ?")->execute([$admin]);

        $this->session($dani, '189.4.2.88');
        $this->session($admin, '189.4.2.88');

        $totals = UserInsights::totals();
        self::assertSame(0, $totals[$dani]['near']);
        self::assertSame(0, $totals[$admin]['near']);
        self::assertSame(1, $totals[$admin]['networks'], 'The administrator\'s own networks still count.');

        foreach (UserInsights::groups() as $group) {
            self::assertNotContains($admin, array_column($group['users'], 'id'));
        }

        self::assertSame([], UserInsights::profile($dani)['access']['near']);
        self::assertSame([], UserInsights::profile($admin)['access']['near']);
        self::assertSame([], UserInsights::profile($admin)['access']['networks'][0]['others']);
    }

    public function testAddressesAndBrowsersInShort(): void
    {
        self::assertSame('2804:14c:aaaa:1::/64', UserInsights::network('2804:14c:aaaa:1:2:3:4:5'));
        self::assertNull(UserInsights::network('127.0.0.1'));
        self::assertNull(UserInsights::network('not an address'));
        self::assertSame('Vivaldi · Linux', UserInsights::agent('Mozilla/5.0 (X11; Linux x86_64) AppleWebKit/537.36 Chrome/130.0 Safari/537.36 Vivaldi/7.0'));
        self::assertSame('Safari · iOS', UserInsights::agent('Mozilla/5.0 (iPhone; CPU iPhone OS 18_0 like Mac OS X) Version/18.0 Mobile Safari/604.1'));
        self::assertSame('—', UserInsights::agent(''));
    }
}
