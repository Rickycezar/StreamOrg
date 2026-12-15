<?php
declare(strict_types=1);

/**
 * A gift to many viewers set for a moment ahead: who fits the criteria is
 * worked out when the moment comes (the first read of looks after it),
 * once; a cancelled one is never given.
 */
final class LookGiftScheduleTest extends DatabaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Cosmetics::forget();
        LookGifts::forgetReleased();
    }

    public function testWhoFitsAtTheMomentGetsItNotWhoFitWhenItWasSet(): void
    {
        $admin = $this->createUser('phpunit_schedule_admin');
        $late  = $this->pdo->query("INSERT INTO viewers (twitch_user_id, twitch_login) VALUES ('881001', 'phpunit_late') RETURNING *")->fetch();

        LookGifts::schedule('boss-draw', ['finale:sword'], ['email'], 'all', null, $admin, new DateTimeImmutable('+3 days'));
        self::assertArrayNotHasKey('sword', Cosmetics::owned((int) $late['id'], 'boss-draw')['finale'], 'Nothing before the moment.');

        $this->pdo->prepare("UPDATE viewers SET email = 'late@example.test', email_verified_at = now() WHERE id = ?")->execute([$late['id']]);
        $this->pdo->exec("UPDATE look_gift_schedules SET release_at = now() - interval '1 minute' WHERE game = 'boss-draw' AND done_at IS NULL");
        LookGifts::forgetReleased();

        self::assertArrayHasKey('sword', Cosmetics::owned((int) $late['id'], 'boss-draw')['finale'], 'Fits by the moment, so gets it.');

        $row = $this->pdo->query("SELECT done_at, given FROM look_gift_schedules WHERE created_by = {$admin}")->fetch();
        self::assertNotNull($row['done_at']);
        self::assertGreaterThanOrEqual(1, (int) $row['given']);

        LookGifts::forgetReleased();
        Cosmetics::owned((int) $late['id'], 'boss-draw');
        self::assertSame(1, (int) $this->pdo->query("SELECT count(*) FROM look_gift_schedules WHERE created_by = {$admin}")->fetchColumn(), 'Given once.');
    }

    public function testACancelledGiftIsNeverGiven(): void
    {
        $admin  = $this->createUser('phpunit_schedule_admin2');
        $viewer = $this->pdo->query("INSERT INTO viewers (twitch_user_id, twitch_login, email, email_verified_at) VALUES ('881002', 'phpunit_never', 'n@example.test', now()) RETURNING *")->fetch();

        LookGifts::schedule('boss-draw', ['effect:sparkles'], ['email'], 'all', null, $admin, new DateTimeImmutable('+1 day'));
        $id = (int) $this->pdo->query("SELECT id FROM look_gift_schedules WHERE created_by = {$admin}")->fetchColumn();

        self::assertTrue(LookGifts::cancelScheduled($id));
        self::assertFalse(LookGifts::cancelScheduled($id), 'Only a waiting one can be cancelled.');

        $this->pdo->exec("UPDATE look_gift_schedules SET release_at = now() - interval '1 minute' WHERE id = {$id}");
        LookGifts::forgetReleased();

        self::assertArrayNotHasKey('sparkles', Cosmetics::owned((int) $viewer['id'], 'boss-draw')['effect']);
    }
}
