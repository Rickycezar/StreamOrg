<?php
declare(strict_types=1);

/**
 * Owning game looks: free ones for everybody, the rest given by an
 * administrator or by redeeming a code (once per viewer, while it has
 * uses left, has not ended and is not disabled).
 */
final class CosmeticsTest extends DatabaseTestCase
{
    private array $viewer;

    protected function setUp(): void
    {
        parent::setUp();
        Cosmetics::forget();
        $this->viewer = $this->pdo->query("INSERT INTO viewers (twitch_user_id, twitch_login) VALUES ('78001', 'phpunit_collector') RETURNING *")->fetch();
    }

    private function other(string $login): array
    {
        return $this->pdo->query("INSERT INTO viewers (twitch_user_id, twitch_login) VALUES ('" . crc32($login) . "', '{$login}') RETURNING *")->fetch();
    }

    public function testHeroesAreFreeAndTheRestIsNot(): void
    {
        $owned = Cosmetics::owned(null, 'boss-draw');

        self::assertArrayHasKey('dwarf', $owned['hero']);
        self::assertArrayHasKey('classic', $owned['finale'], 'The default finale is everybody\'s.');
        self::assertArrayNotHasKey('sword', $owned['finale']);
        self::assertSame([], $owned['effect']);
    }

    public function testMarkingALookFreeGivesItToEverybody(): void
    {
        $user = $this->createUser('phpunit_cosmetic_admin');
        Cosmetics::configure('boss-draw', 'effect', 'sparkles', true, 'Grátis', 'Free', $user);

        self::assertArrayHasKey('sparkles', Cosmetics::owned((int) $this->viewer['id'], 'boss-draw')['effect']);
        self::assertSame('Free', Cosmetics::condition(Cosmetics::settings('boss-draw')['effect:sparkles'], 'en'));

        Cosmetics::configure('boss-draw', 'effect', 'sparkles', false, '', '', $user);
        self::assertNull(Cosmetics::settings('boss-draw')['effect:sparkles']['free'], 'The same as the game: not stored, it keeps following the game.');
        self::assertArrayNotHasKey('sparkles', Cosmetics::owned((int) $this->viewer['id'], 'boss-draw')['effect']);

        Cosmetics::configure('boss-draw', 'hero', 'dwarf', true, 'Grátis', '', $user);
        self::assertNull(Cosmetics::settings('boss-draw')['hero:dwarf']['free'], 'A hero the game makes free stays following the game.');
    }

    public function testALookGivenAheadIsOwnedOnlyFromItsReleaseOn(): void
    {
        $id   = (int) $this->viewer['id'];
        $soon = (new DateTimeImmutable('+2 hours'))->format(DATE_ATOM);

        self::assertTrue(Cosmetics::grant($id, 'boss-draw', 'finale', 'sword', 'admin', null, null, true, 'phpunit', $soon));
        self::assertArrayNotHasKey('sword', Cosmetics::owned($id, 'boss-draw')['finale'], 'Not before its release.');

        $later = (new DateTimeImmutable('+5 hours'))->format(DATE_ATOM);
        self::assertFalse(Cosmetics::grant($id, 'boss-draw', 'finale', 'sword', 'admin', null, null, true, 'phpunit', $later), 'A later release never delays it.');

        $this->pdo->prepare("UPDATE cosmetic_grants SET available_at = now() - interval '1 minute' WHERE viewer_id = ?")->execute([$id]);
        self::assertArrayHasKey('sword', Cosmetics::owned($id, 'boss-draw')['finale'], 'From its release on, nothing has to run.');

        self::assertTrue(Cosmetics::grant($id, 'boss-draw', 'effect', 'sparkles', 'admin', null, null, true, 'phpunit', $soon));
        self::assertTrue(Cosmetics::grant($id, 'boss-draw', 'effect', 'sparkles', 'admin'), 'Giving it now brings a waiting look forward.');
        self::assertArrayHasKey('sparkles', Cosmetics::owned($id, 'boss-draw')['effect']);
    }

    public function testACodeGivesItsLooksOncePerViewerWhileItHasUses(): void
    {
        $user = $this->createUser('phpunit_cosmetic_admin2');
        [$code] = Cosmetics::createCodes('boss-draw', ['finale:sword', 'effect:sparkles', 'hero:nope'], 1, 2, null, 'phpunit', $user);

        $given = Cosmetics::redeem($this->viewer, strtolower(str_replace('-', ' ', $code)));
        self::assertSame([['kind' => 'finale', 'id' => 'sword'], ['kind' => 'effect', 'id' => 'sparkles']], $given, 'Spaces, dashes and case do not matter.');
        self::assertArrayHasKey('sword', Cosmetics::owned((int) $this->viewer['id'], 'boss-draw')['finale']);

        try {
            Cosmetics::redeem($this->viewer, $code);
            self::fail('Redeemed twice by the same viewer.');
        } catch (UserError) {
        }

        Cosmetics::redeem($this->other('phpunit_second'), $code);

        $this->expectException(UserError::class);
        Cosmetics::redeem($this->other('phpunit_third'), $code);
    }

    public function testADisabledOrEndedCodeGivesNothing(): void
    {
        $user = $this->createUser('phpunit_cosmetic_admin3');
        [$ended] = Cosmetics::createCodes('boss-draw', ['finale:sword'], 1, 5, '2020-01-01', '', $user);
        [$off]   = Cosmetics::createCodes('boss-draw', ['finale:sword'], 1, 5, null, '', $user);
        Cosmetics::disableCode((int) $this->pdo->query("SELECT id FROM cosmetic_codes ORDER BY id DESC LIMIT 1")->fetchColumn());

        foreach ([$ended, $off, 'NOPE-NOPE-NOPE'] as $code) {
            try {
                Cosmetics::redeem($this->viewer, $code);
                self::fail("{$code} was redeemed.");
            } catch (UserError) {
            }
        }

        self::assertArrayNotHasKey('sword', Cosmetics::owned((int) $this->viewer['id'], 'boss-draw')['finale']);
    }

    public function testCodesDeliveredToAVaultAreKeysThatBecomeARecordOnceRedeemed(): void
    {
        $admin = $this->createUser('phpunit_cosmetic_admin4');
        $owner = $this->createUser('phpunit_cosmetic_vault');
        $this->pdo->exec("UPDATE users SET vault_mode = 'managed' WHERE id = {$owner}");

        self::assertCount(2, Cosmetics::deliverCodes('boss-draw', ['finale:sword'], 2, null, 'phpunit', $admin, 'phpunit_cosmetic_vault'));

        $keys = $this->pdo->query("SELECT k.*, gp.code AS platform, g.source_provider FROM game_keys k JOIN game_platforms gp ON gp.id = k.game_platform_id
                                     JOIN games g ON g.id = k.game_id WHERE k.user_id = {$owner} ORDER BY k.id")->fetchAll();
        self::assertCount(2, $keys);
        self::assertSame(['streamorg', 'streamorg', 'streamorg'], [$keys[0]['platform'], $keys[0]['origin'], $keys[0]['source_provider']]);
        self::assertNotNull($keys[0]['cosmetic_code_id']);

        $code = Vault::decryptCode($owner, (string) $keys[0]['key_code']);
        self::assertSame('valid', Cosmetics::inspect((string) $code, $this->viewer)['state']);
        self::assertSame([['kind' => 'finale', 'id' => 'sword']], Cosmetics::inspect((string) $code, null)['items'], 'Anyone can see what it holds.');
        self::assertFalse(Cosmetics::keyIsSpent((int) $keys[0]['id']));
        self::assertCount(2, KeyPicker::rows($owner, 'prize'));

        Cosmetics::redeem($this->viewer, (string) $code);

        self::assertSame('used_by_you', Cosmetics::inspect((string) $code, $this->viewer)['state']);
        self::assertSame('used_up', Cosmetics::inspect((string) $code, $this->other('phpunit_late'))['state']);
        self::assertTrue(Cosmetics::keyIsSpent((int) $keys[0]['id']), 'The key is only a record now.');
        self::assertSame('phpunit_collector', Cosmetics::keyStates([(int) $keys[0]['id']])[(int) $keys[0]['id']]['by']);
        self::assertCount(1, KeyPicker::rows($owner, 'prize'), 'A spent key cannot be a prize, a gift or a transfer.');
    }

    public function testASpentKeyCannotBeSentGivenAwayOrBundled(): void
    {
        $admin = $this->createUser('phpunit_cosmetic_admin7');
        $owner = $this->createUser('phpunit_cosmetic_vault3');
        $other = $this->createUser('phpunit_cosmetic_other');
        $this->pdo->exec("UPDATE users SET vault_mode = 'managed' WHERE id = {$owner}");
        $this->pdo->exec("UPDATE users SET channel_handle = 'phpunit_receiver' WHERE id = {$other}");
        Cosmetics::deliverCodes('boss-draw', ['finale:sword'], 2, null, '', $admin, 'phpunit_cosmetic_vault3');
        [$spent, $fresh] = array_map('intval', $this->pdo->query("SELECT id FROM game_keys WHERE user_id = {$owner} ORDER BY id")->fetchAll(PDO::FETCH_COLUMN));

        Cosmetics::redeem($this->viewer, (string) Vault::decryptCode($owner, (string) $this->pdo->query("SELECT key_code FROM game_keys WHERE id = {$spent}")->fetchColumn()));

        $giveaway = (int) $this->pdo->query("INSERT INTO giveaways (user_id, title, keyword, winner_mode, claim_days, status) VALUES ({$owner}, 'phpunit spent', 'phpunitspent', 'pick', 30, 'open') RETURNING id")->fetchColumn();
        self::assertSame(0, Giveaways::addPrizes($owner, $giveaway, [$spent])['added'], 'Not as a prize.');

        foreach ([
            'transfer' => static fn () => KeyTransfers::send($owner, 'phpunit_receiver', [$spent]),
            'bundle'   => static fn () => KeyBundles::create($owner, [$spent, $fresh]),
            'gift'     => static fn () => Giveaways::giveDirect($owner, $spent, 'someone', '12345'),
        ] as $what => $try) {
            try {
                $try();
                self::fail("A spent key went into a {$what}.");
            } catch (UserError) {
            }
        }

        self::assertSame(1, Giveaways::addPrizes($owner, $giveaway, [$fresh])['added'], 'The other one still can.');
    }

    public function testADeliveredKeyEndsWhenItsCodeDoes(): void
    {
        $admin = $this->createUser('phpunit_cosmetic_admin8');
        $owner = $this->createUser('phpunit_cosmetic_vault4');
        $this->pdo->exec("UPDATE users SET vault_mode = 'managed' WHERE id = {$owner}");
        Cosmetics::deliverCodes('boss-draw', ['finale:sword'], 1, '2031-05-04 23:59:59', '', $admin, 'phpunit_cosmetic_vault4');

        $row = $this->pdo->query("SELECT k.expires_at = c.expires_at AS same, k.expires_at IS NOT NULL AS dated FROM game_keys k JOIN cosmetic_codes c ON c.id = k.cosmetic_code_id WHERE k.user_id = {$owner}")->fetch();
        self::assertTrue((bool) $row['dated']);
        self::assertTrue((bool) $row['same']);
    }

    public function testACodeWhoseLooksAreGoneGivesNothingAndKeepsItsUse(): void
    {
        $user = $this->createUser('phpunit_cosmetic_admin9');
        [$code] = Cosmetics::createCodes('boss-draw', ['finale:sword'], 1, 1, null, '', $user);
        $this->pdo->exec("UPDATE cosmetic_codes SET items = '[{\"kind\": \"finale\", \"id\": \"gone_finale\"}]' WHERE id = (SELECT max(id) FROM cosmetic_codes)");

        self::assertSame('nothing', Cosmetics::inspect($code, $this->viewer)['state']);

        try {
            Cosmetics::redeem($this->viewer, $code);
            self::fail('A code that gives nothing was redeemed.');
        } catch (UserError) {
        }

        self::assertSame(0, (int) $this->pdo->query('SELECT uses FROM cosmetic_codes WHERE id = (SELECT max(id) FROM cosmetic_codes)')->fetchColumn());
    }

    public function testADeliveryWithAnUnknownLookMakesNothing(): void
    {
        $admin = $this->createUser('phpunit_cosmetic_admin6');
        $owner = $this->createUser('phpunit_cosmetic_vault2');
        $this->pdo->exec("UPDATE users SET vault_mode = 'managed' WHERE id = {$owner}");
        $codes = (int) $this->pdo->query('SELECT count(*) FROM cosmetic_codes')->fetchColumn();

        try {
            Cosmetics::deliverCodes('boss-draw', ['finale:sword', 'hero:nope'], 3, null, '', $admin, 'phpunit_cosmetic_vault2');
            self::fail('An unknown look was delivered.');
        } catch (UserError) {
        }

        self::assertSame($codes, (int) $this->pdo->query('SELECT count(*) FROM cosmetic_codes')->fetchColumn(), 'No code was made.');
        self::assertSame(0, (int) $this->pdo->query("SELECT count(*) FROM game_keys WHERE user_id = {$owner}")->fetchColumn(), 'Nor any key.');
    }

    public function testDeliveringNeedsAnExistingAccount(): void
    {
        $admin = $this->createUser('phpunit_cosmetic_admin5');

        $this->expectException(UserError::class);
        Cosmetics::deliverCodes('boss-draw', ['finale:sword'], 1, null, '', $admin, 'phpunit_nobody_here');
    }
}
