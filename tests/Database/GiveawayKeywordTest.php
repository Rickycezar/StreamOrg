<?php
declare(strict_types=1);

/**
 * A giveaway's keyword is only unique among the streamer's active
 * giveaways: finished and canceled ones free it.
 */
final class GiveawayKeywordTest extends DatabaseTestCase
{
    private function giveaway(int $userId, string $keyword, string $status): int
    {
        $stmt = $this->pdo->prepare("INSERT INTO giveaways (user_id, title, keyword, winner_mode, claim_days, status) VALUES (?, 'Kw', ?, 'pick', 30, ?) RETURNING id");
        $stmt->execute([$userId, $keyword, $status]);

        return (int) $stmt->fetchColumn();
    }

    public function testArchivedGiveawaysFreeTheirKeyword(): void
    {
        $user = $this->createUser('phpunit_kw');
        $old  = $this->giveaway($user, 'natal', 'finished');
        $this->giveaway($user, 'natal', 'cancelled');

        self::assertFalse(Giveaways::keywordTaken($user, 'natal'));
        $new = $this->giveaway($user, 'natal', 'open');

        self::assertTrue(Giveaways::keywordTaken($user, 'natal'));
        self::assertFalse(Giveaways::keywordTaken($user, 'natal', $new), 'Its own keyword is not taken.');
        self::assertTrue(Giveaways::keywordTaken($user, 'natal', $old), 'An archived one cannot come back with it.');
        self::assertSame(['natal'], Giveaways::activeKeywords($user));
        self::assertSame([], Giveaways::activeKeywords($user, $new));

        $this->expectException(PDOException::class);
        $this->giveaway($user, 'natal', 'planned');
    }
}
