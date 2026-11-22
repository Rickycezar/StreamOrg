<?php
declare(strict_types=1);

/**
 * Key bundles: grouping keys after adding them, one status for all, and a
 * bundle handed out as one prize whose winner gets every code, from a
 * recoverable or a private vault.
 */
final class KeyBundlesTest extends DatabaseTestCase
{
    private int $user;
    private int $game;
    private int $dlc;

    protected function setUp(): void
    {
        parent::setUp();

        $this->user = $this->createUser('phpunit_bundles');
        $stmt = $this->pdo->prepare('INSERT INTO games (title, slug) VALUES (?, ?) RETURNING id');
        $stmt->execute(['PHPUnit Base Game', 'phpunit-base-' . bin2hex(random_bytes(3))]);
        $this->game = (int) $stmt->fetchColumn();
        $stmt->execute(['PHPUnit Other Game', 'phpunit-other-' . bin2hex(random_bytes(3))]);
        $this->dlc = (int) $stmt->fetchColumn();
    }

    private function key(string $code, ?int $game = null, string $content = 'game', string $platform = 'pc_steam'): int
    {
        $stmt = $this->pdo->prepare(
            "INSERT INTO game_keys (user_id, game_id, key_platform_id, game_platform_id, key_code, key_hash, status, content_type)
             VALUES (?, ?, (SELECT id FROM key_platforms ORDER BY id LIMIT 1), coalesce((SELECT id FROM game_platforms WHERE code = ?), (SELECT id FROM game_platforms ORDER BY id LIMIT 1)), ?, ?, 'available', ?)
             RETURNING id"
        );
        $stmt->execute([$this->user, $game ?? $this->game, $platform, Vault::encryptCode($this->user, $code), Vault::hashCode($this->user, $code), $content]);

        return (int) $stmt->fetchColumn();
    }

    private function giveaway(): int
    {
        $stmt = $this->pdo->prepare("INSERT INTO giveaways (user_id, title, keyword, winner_mode, claim_days, status) VALUES (?, 'Bundle test', ?, 'pick', 30, 'open') RETURNING id");
        $stmt->execute([$this->user, 'b' . bin2hex(random_bytes(3))]);

        return (int) $stmt->fetchColumn();
    }

    private function winner(int $giveawayId, string $twitchId): array
    {
        $giveaway = Giveaways::find($this->user, $giveawayId);
        $token    = (new ReflectionMethod(Giveaways::class, 'recordWinner'))->invoke(null, $giveaway, $twitchId, 'user' . $twitchId, null, 'manual', null);
        $stmt     = $this->pdo->prepare('INSERT INTO viewers (twitch_user_id, twitch_login) VALUES (?, ?) RETURNING *');
        $stmt->execute([$twitchId, 'user' . $twitchId]);

        return ['token' => $token, 'viewer' => $stmt->fetch()];
    }

    private function keyStatus(int $keyId): string
    {
        return (string) $this->pdo->query("SELECT status FROM game_keys WHERE id = {$keyId}")->fetchColumn();
    }

    public function testKeysOfDifferentGamesAndPlatformsMakeABundle(): void
    {
        $a = $this->key('BASE-0001');
        $b = $this->key('DLC-0001', $this->dlc, 'dlc', 'pc_gog');

        $id = KeyBundles::create($this->user, [$a, $b], '  Base + DLC  ');
        $bundles = KeyBundles::forUser($this->user);

        self::assertSame($id, $bundles[0]['id']);
        self::assertSame('Base + DLC', $bundles[0]['label']);
        self::assertSame([$a, $b], array_map('intval', array_column($bundles[0]['keys'], 'id')), 'The game first, then the DLC.');

        KeyBundles::rename($this->user, $id, '');
        self::assertSame(sprintf(__('ui.bundle.label_auto'), 'PHPUnit Base Game', 1), KeyBundles::forUser($this->user)[0]['label']);

        try {
            KeyBundles::create($this->user, [$a, $this->key('BASE-0002')]);
            self::fail('A key joined two bundles.');
        } catch (UserError) {
        }

        $this->expectException(UserError::class);
        KeyBundles::create($this->user, [$this->key('ALONE-0001')]);
    }

    public function testABundleIsOnePrizeAndItsWinnerGetsEveryCode(): void
    {
        $a = $this->key('BASE-0001');
        $b = $this->key('DLC-0001', $this->dlc, 'dlc');
        $c = $this->key('DLC-0002', $this->dlc, 'dlc');
        KeyBundles::create($this->user, [$a, $b, $c]);
        $single = $this->key('SINGLE-0001');

        $g = $this->giveaway();
        $result = Giveaways::addPrizes($this->user, $g, [$b, $a, $single]);

        self::assertSame(2, $result['added'], 'The bundle is one prize however many of its keys were picked.');
        self::assertSame('for_giveaway', $this->keyStatus($c));
        self::assertSame(2, (int) $this->pdo->query("SELECT count(*) FROM giveaway_prize_extras x JOIN giveaway_prizes p ON p.id = x.prize_id WHERE p.giveaway_id = {$g}")->fetchColumn());
        self::assertNotContains($c, array_map('intval', array_column(Giveaways::giftableKeys($this->user), 'id')), 'An extra is not offered again.');

        $bundlePrize = (int) $this->pdo->query("SELECT p.id FROM giveaway_prizes p WHERE p.giveaway_id = {$g} AND p.id IN (SELECT prize_id FROM giveaway_prize_extras)")->fetchColumn();
        $w = $this->winner($g, '2001');

        self::assertSame('DLC-0001', Giveaways::claim($w['token'], $w['viewer'], $bundlePrize), 'The main key is the one picked first.');
        self::assertSame(['given_away', 'given_away', 'given_away'], [$this->keyStatus($a), $this->keyStatus($b), $this->keyStatus($c)]);

        $winner  = $this->pdo->query("SELECT * FROM giveaway_winners WHERE giveaway_id = {$g}")->fetch();
        $claimed = Giveaways::claimedPrize($winner);
        self::assertSame(['BASE-0001', 'DLC-0002'], array_column($claimed['extras'], 'code'));
        self::assertSame(['BASE-0001', 'DLC-0002'], array_column(Giveaways::prizesOf($w['viewer'])[0]['extras'], 'code'));
    }

    public function testAPrivateVaultsBundleIsSealedWholeAndReturnedWhole(): void
    {
        $a = $this->key('PRIV-BASE');
        $b = $this->key('PRIV-DLC', $this->dlc, 'dlc');
        KeyBundles::create($this->user, [$a, $b]);
        Vault::makePrivate($this->user, 'phpunit-password-1');

        $g = $this->giveaway();
        Giveaways::addPrizes($this->user, $g, [$a]);
        Giveaways::makeClaimable($this->user, $g);
        self::assertNotNull($this->pdo->query("SELECT x.sealed_code FROM giveaway_prize_extras x JOIN giveaway_prizes p ON p.id = x.prize_id WHERE p.giveaway_id = {$g}")->fetchColumn(), 'The extra is sealed too.');

        $this->newRequest();
        $_SESSION = [];
        $_COOKIE  = [];

        $w = $this->winner($g, '2002');
        $prize = (int) $this->pdo->query("SELECT id FROM giveaway_prizes WHERE giveaway_id = {$g}")->fetchColumn();
        self::assertSame('PRIV-BASE', Giveaways::claim($w['token'], $w['viewer'], $prize));
        $winner = $this->pdo->query("SELECT * FROM giveaway_winners WHERE giveaway_id = {$g}")->fetch();
        self::assertSame(['PRIV-DLC'], array_column(Giveaways::claimedPrize($winner)['extras'], 'code'));
    }

    public function testATakenBackBundleIsReservedNotHalfGiven(): void
    {
        $a = $this->key('HALF-BASE');
        $b = $this->key('HALF-DLC', $this->dlc, 'dlc');
        KeyBundles::create($this->user, [$a, $b]);
        Vault::makePrivate($this->user, 'phpunit-password-1');

        $g = $this->giveaway();
        Giveaways::addPrizes($this->user, $g, [$a]);
        Giveaways::makeClaimable($this->user, $g);
        $this->pdo->exec("UPDATE giveaway_prize_extras x SET sealed_code = NULL FROM giveaway_prizes p WHERE p.id = x.prize_id AND p.giveaway_id = {$g}");
        $this->newRequest();
        $_SESSION = [];
        $_COOKIE  = [];

        $w = $this->winner($g, '2003');
        $prize = (int) $this->pdo->query("SELECT id FROM giveaway_prizes WHERE giveaway_id = {$g}")->fetchColumn();
        self::assertNull(Giveaways::claim($w['token'], $w['viewer'], $prize), 'Without every copy the bundle is reserved, not given in part.');
        self::assertSame(['for_giveaway', 'for_giveaway'], [$this->keyStatus($a), $this->keyStatus($b)]);
    }

    public function testFinishingReturnsTheWholeBundleAndItCanBeUndoneThen(): void
    {
        $a = $this->key('FIN-BASE');
        $b = $this->key('FIN-DLC', $this->dlc, 'dlc');
        $id = KeyBundles::create($this->user, [$a, $b]);

        $g = $this->giveaway();
        Giveaways::addPrizes($this->user, $g, [$a]);

        try {
            KeyBundles::dissolve($this->user, $id);
            self::fail('A bundle waiting in a giveaway was undone.');
        } catch (UserError) {
        }

        Giveaways::finish($this->user, $g);
        self::assertSame(0, (int) $this->pdo->query("SELECT count(*) FROM giveaway_prize_extras WHERE game_key_id IN ({$a}, {$b})")->fetchColumn());
        self::assertContains($b, array_map('intval', array_column(Giveaways::giftableKeys($this->user), 'id')), 'Back in the vault, ready again.');
        self::assertTrue(KeyBundles::dissolve($this->user, $id));
        self::assertNull($this->pdo->query("SELECT bundle_id FROM game_keys WHERE id = {$b}")->fetchColumn());
    }

    public function testADirectGiftOfABundledKeyGivesTheBundle(): void
    {
        $a = $this->key('GIFT-BASE');
        $b = $this->key('GIFT-DLC', $this->dlc, 'dlc');
        KeyBundles::create($this->user, [$a, $b], 'Gift pack');

        $group = (new ReflectionMethod(Giveaways::class, 'prizeGroup'))->invoke(null, $this->pdo, $this->user, $a);

        self::assertTrue($group['ok']);
        self::assertSame([$a, $b], array_map('intval', array_column($group['keys'], 'id')));

        $this->pdo->exec("UPDATE game_keys SET status = 'used' WHERE id = {$b}");
        $group = (new ReflectionMethod(Giveaways::class, 'prizeGroup'))->invoke(null, $this->pdo, $this->user, $a);
        self::assertFalse($group['ok'], 'A bundle goes whole or not at all.');
    }

    public function testABundleTravelsWholeAndArrivesAsTheSameBundle(): void
    {
        $bob = $this->createUser('phpunit_bundle_bob');
        $a   = $this->key('SEND-BASE');
        $b   = $this->key('SEND-DLC', $this->dlc, 'dlc');
        KeyBundles::create($this->user, [$a, $b], 'Travel pack');

        $sent = KeyTransfers::send($this->user, 'phpunit_bundle_bob', [$b]);
        self::assertSame(2, $sent['count'], 'Picking one key of a bundle sends the bundle.');

        KeyTransfers::accept($bob, $sent['id']);

        $theirs = KeyBundles::forUser($bob);
        self::assertCount(1, $theirs);
        self::assertSame('Travel pack', $theirs[0]['label']);
        self::assertCount(2, $theirs[0]['keys']);
        self::assertSame([], KeyBundles::forUser($this->user), 'Nothing of it stays with the sender.');
    }

    public function testDeletingAKeyLeavesNoOneKeyBundle(): void
    {
        $a = $this->key('DEL-0001');
        $b = $this->key('DEL-0002');
        $id = KeyBundles::create($this->user, [$a, $b]);

        $this->pdo->exec("DELETE FROM game_keys WHERE id = {$b}");
        KeyBundles::tidy($this->user);

        self::assertFalse($this->pdo->query("SELECT 1 FROM key_bundles WHERE id = {$id}")->fetchColumn());
        self::assertNull($this->pdo->query("SELECT bundle_id FROM game_keys WHERE id = {$a}")->fetchColumn());
    }
}
