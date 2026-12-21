<?php
declare(strict_types=1);

/**
 * A prize claimed straight into the winner's own StreamOrg vault: the
 * code arrives sealed, the prize keeps no copy (nothing for the claim page
 * or "My prizes" to show), nobody is logged as having seen it, and only
 * the creator with the winner's Twitch account connected can do it.
 */
final class PrizeToVaultTest extends DatabaseTestCase
{
    private int $alice;
    private int $bob;
    private int $game;

    protected function setUp(): void
    {
        parent::setUp();

        $this->alice = $this->createUser('phpunit_alice');
        $this->bob   = $this->createUser('phpunit_bob');

        $this->pdo->prepare(
            "INSERT INTO twitch_connections (user_id, twitch_user_id, twitch_login, access_token, refresh_token, expires_at, scopes)
             VALUES (?, '888', 'bob_tv', '', '', now(), '')"
        )->execute([$this->bob]);

        $stmt = $this->pdo->prepare('INSERT INTO games (title, slug) VALUES (?, ?) RETURNING id');
        $stmt->execute(['PHPUnit Vault Prize', 'phpunit-vault-prize-' . bin2hex(random_bytes(3))]);
        $this->game = (int) $stmt->fetchColumn();

        $this->key($this->bob, 'BOB-OWN-0001');
    }

    private function key(int $userId, string $code, string $status = 'available'): int
    {
        $stmt = $this->pdo->prepare(
            "INSERT INTO game_keys (user_id, game_id, key_platform_id, game_platform_id, key_code, key_hash, status)
             VALUES (?, ?, (SELECT id FROM key_platforms ORDER BY id LIMIT 1), (SELECT id FROM game_platforms WHERE code = 'pc_steam'), ?, ?, ?)
             RETURNING id"
        );
        $stmt->execute([$userId, $this->game, Vault::encryptCode($userId, $code), Vault::hashCode($userId, $code), $status]);

        return (int) $stmt->fetchColumn();
    }

    /** @return array{0:string, 1:array, 2:int, 3:int} token, viewer, prize id, the giver's key id */
    private function prize(string $code): array
    {
        $key  = $this->key($this->alice, $code, 'for_giveaway');
        $stmt = $this->pdo->prepare(
            "INSERT INTO giveaways (user_id, title, status, winner_mode, entry_method, claim_days, is_direct)
             VALUES (?, 'Gift', 'open', 'assigned', 'manual', 30, true) RETURNING *"
        );
        $stmt->execute([$this->alice]);
        $giveaway = $stmt->fetch();
        $prize    = (int) $this->pdo->query("INSERT INTO giveaway_prizes (giveaway_id, game_key_id) VALUES ({$giveaway['id']}, {$key}) RETURNING id")->fetchColumn();
        $token    = (new ReflectionMethod(Giveaways::class, 'recordWinner'))->invoke(null, $giveaway, '888', 'bob_tv', null, 'manual', null);
        $viewer   = $this->pdo->query("INSERT INTO viewers (twitch_user_id, twitch_login) VALUES ('888', 'bob_tv') RETURNING *")->fetch();

        return [$token, $viewer, $prize, $key];
    }

    public function testThePrizeArrivesSealedAndNoCopyStays(): void
    {
        [$token, $viewer, $prize, $giverKey] = $this->prize('PRIZE-VAULT-0001');

        self::assertSame('', Giveaways::claim($token, $viewer, null, $this->bob), 'The code is never returned.');

        $stmt = $this->pdo->prepare("SELECT * FROM game_keys WHERE user_id = ? AND origin = 'prize'");
        $stmt->execute([$this->bob]);
        $mine = $stmt->fetch();

        self::assertNotFalse($mine);
        self::assertFalse((bool) $mine['code_seen'], 'Sealed: never shown to its owner.');
        self::assertSame('PRIZE-VAULT-0001', Vault::decryptCode($this->bob, (string) $mine['key_code']));
        self::assertSame($prize, (int) $mine['received_prize_id']);
        self::assertSame('available', $mine['status']);

        $row = $this->pdo->query("SELECT * FROM giveaway_prizes WHERE id = {$prize}")->fetch();
        self::assertNull($row['sealed_code'], 'The prize keeps no copy.');
        self::assertNotNull($row['sent_to_vault_at']);
        self::assertSame('given_away', $this->pdo->query("SELECT status FROM game_keys WHERE id = {$giverKey}")->fetchColumn());

        $winner = $this->pdo->query("SELECT * FROM giveaway_winners WHERE claim_token_hash = '" . hash('sha256', $token) . "'")->fetch();
        self::assertNotNull($winner['claimed_at']);
        self::assertNull(Giveaways::claimedPrize($winner)['code'], 'The claim page cannot show it.');
        self::assertSame([null], array_column(Giveaways::prizesOf($viewer), 'code'), '"My prizes" cannot show it.');
        self::assertSame([], KeyTransfers::seenBy((string) $mine['lineage']), 'Nobody saw it on the way.');
    }

    public function testOnlyTheCreatorWithTheWinnersTwitchAccount(): void
    {
        $winner = ['twitch_user_id' => '888'];
        $carol  = $this->createUser('phpunit_carol');

        self::assertTrue(Giveaways::vaultFor(['id' => $this->bob], $winner));
        self::assertFalse(Giveaways::vaultFor(['id' => $this->alice], $winner), 'Another creator.');
        self::assertFalse(Giveaways::vaultFor(null, $winner), 'Nobody signed in.');

        $this->pdo->prepare(
            "INSERT INTO twitch_connections (user_id, twitch_user_id, twitch_login, access_token, refresh_token, expires_at, scopes)
             VALUES (?, '999', 'carol_tv', '', '', now(), '')"
        )->execute([$carol]);
        self::assertFalse(Giveaways::vaultFor(['id' => $carol], ['twitch_user_id' => '999']), 'An empty vault.');
    }

    public function testACodeAlreadyInTheVaultMovesNothing(): void
    {
        $this->key($this->bob, 'PRIZE-VAULT-0002');
        [$token, $viewer, $prize] = $this->prize('PRIZE-VAULT-0002');

        try {
            Giveaways::claim($token, $viewer, null, $this->bob);
            self::fail('A duplicate must stop the claim.');
        } catch (UserError) {
        }

        self::assertNull($this->pdo->query("SELECT claimed_at FROM giveaway_prizes WHERE id = {$prize}")->fetchColumn());
    }

    public function testAKeyThatLeftTheVaultCanBeWonBackIntoIt(): void
    {
        foreach (['given_away' => 'PRIZE-VAULT-0003', 'transferred' => 'PRIZE-VAULT-0004'] as $status => $code) {
            $old = $this->key($this->bob, $code, $status);
            [$token, $viewer, $prize] = $this->prize($code);

            self::assertSame('', Giveaways::claim($token, $viewer, null, $this->bob), "Once {$status}, the key can come back.");
            self::assertNotNull($this->pdo->query("SELECT claimed_at FROM giveaway_prizes WHERE id = {$prize}")->fetchColumn());
            self::assertSame($status, $this->pdo->query("SELECT status FROM game_keys WHERE id = {$old}")->fetchColumn(), 'The record of the copy that left stays.');
            $this->pdo->exec("DELETE FROM viewers WHERE twitch_user_id = '888'");
        }
    }
}
