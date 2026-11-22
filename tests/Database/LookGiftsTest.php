<?php
declare(strict_types=1);

/**
 * Giving looks to everybody who fits some criteria, and the looks history
 * those gifts (and single gifts and take-backs) leave.
 */
final class LookGiftsTest extends DatabaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Cosmetics::forget();
    }

    /** A viewer for the test, with some columns set ($set: SQL assignments). */
    private function viewer(string $login, string $set = ''): int
    {
        $id = (int) $this->pdo->query("INSERT INTO viewers (twitch_user_id, twitch_login) VALUES ('" . crc32($login) . "', '{$login}') RETURNING id")->fetchColumn();

        if ($set !== '') {
            $this->pdo->exec("UPDATE viewers SET {$set} WHERE id = {$id}");
        }

        return $id;
    }

    public function testCriteriaPickTheRightViewers(): void
    {
        $mailed = $this->viewer('phpunit_lg_mailed', "email = 'lg_mailed@example.test', email_verified_at = now()");
        $public = $this->viewer('phpunit_lg_public', 'public_profile = true');
        $both   = $this->viewer('phpunit_lg_both', "email = 'lg_both@example.test', email_verified_at = now(), public_profile = true");
        $none   = $this->viewer('phpunit_lg_none');
        $user   = $this->createUser('phpunit_lg_streamer');
        $mine   = $this->viewer('phpunit_lg_streamer_side');
        $this->pdo->prepare('UPDATE viewers SET user_id = ? WHERE id = ?')->execute([$user, $mine]);

        $email = LookGifts::audience(['email'], 'all', null);
        self::assertContains($mailed, $email);
        self::assertContains($both, $email);
        self::assertNotContains($public, $email);

        $all = LookGifts::audience(['email', 'public'], 'all', null);
        self::assertContains($both, $all);
        self::assertNotContains($mailed, $all);
        self::assertNotContains($public, $all);

        $any = LookGifts::audience(['email', 'public'], 'any', null);
        self::assertContains($mailed, $any);
        self::assertContains($public, $any);
        self::assertNotContains($none, $any);

        $streamers = LookGifts::audience(['streamer'], 'all', null);
        self::assertContains($mine, $streamers);
        self::assertNotContains($none, $streamers);
    }

    public function testCriteriaAreNeeded(): void
    {
        $this->expectException(UserError::class);
        LookGifts::audience(['nonsense'], 'all', null);
    }

    public function testSubscribersNeedAChannelThatAllowsIt(): void
    {
        $this->createUser('phpunit_lg_channel');

        try {
            LookGifts::audience(['subscriber'], 'all', 'phpunit_lg_channel');
            self::fail('A channel without the subscribers permission cannot be used.');
        } catch (UserError $e) {
            self::assertStringContainsString('phpunit_lg_channel', $e->getMessage());
        }

        $this->expectException(UserError::class);
        LookGifts::audience(['subscriber'], 'all', 'phpunit_nobody_like_this');
    }

    public function testGivingToManyGivesOnceAndWritesTheHistory(): void
    {
        $admin  = $this->createUser('phpunit_lg_admin');
        $public = $this->viewer('phpunit_lg_many', 'public_profile = true');

        $first = LookGifts::giveToMany('boss-draw', ['finale:sword'], ['public'], 'all', null, $admin);
        self::assertGreaterThanOrEqual(1, $first['people']);
        self::assertArrayHasKey('sword', Cosmetics::owned($public, 'boss-draw')['finale']);

        $again = LookGifts::giveToMany('boss-draw', ['finale:sword'], ['public'], 'all', null, $admin);
        self::assertSame(0, $again['given'], 'Nobody gets the same look twice.');

        $log = Cosmetics::logOf($public, 'phpunit_lg_many');
        self::assertCount(1, $log);
        self::assertSame('bulk', $log[0]['action']);
        self::assertSame('public', $log[0]['note']);
        self::assertSame('phpunit_lg_admin', $log[0]['by_name']);
    }

    public function testGrantsAndTakeBacksAreInTheHistory(): void
    {
        $admin  = $this->createUser('phpunit_lg_admin2');
        $viewer = $this->viewer('phpunit_lg_single');

        self::assertTrue(Cosmetics::grant($viewer, 'boss-draw', 'finale', 'sword', 'admin', null, $admin));
        self::assertFalse(Cosmetics::grant($viewer, 'boss-draw', 'finale', 'sword', 'admin', null, $admin));
        Cosmetics::revoke($viewer, 'boss-draw', 'finale', 'sword', $admin);
        Cosmetics::revoke($viewer, 'boss-draw', 'finale', 'sword', $admin);

        self::assertSame(['revoke', 'grant'], array_column(Cosmetics::logOf($viewer, 'phpunit_lg_single'), 'action'), 'Only real changes are written.');
    }
}
