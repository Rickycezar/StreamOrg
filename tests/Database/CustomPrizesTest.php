<?php
declare(strict_types=1);

/**
 * Custom prizes: kept encrypted like key codes, added to giveaways from the
 * vault or straight away, claimed and shown like a key (never sent to a
 * vault), a question answered back to the streamer only, templates that
 * never keep a secret, and removals that hand the prize back cleanly.
 */
final class CustomPrizesTest extends DatabaseTestCase
{
    private int $user;

    protected function setUp(): void
    {
        parent::setUp();

        $this->user = $this->createUser('phpunit_custom');
    }

    private function prize(string $kind = 'reveal', string $text = 'GIFT-CARD-123', bool $template = false, bool $keepTemplate = false): int
    {
        return CustomPrizes::save($this->user, [
            'title' => 'Gift card', 'description' => 'A $10 card', 'kind' => $kind, 'icon' => 'credit-card',
            'payload' => $text, 'template' => $template,
        ], null, $keepTemplate);
    }

    private function giveaway(string $mode = 'pick'): int
    {
        $stmt = $this->pdo->prepare(
            "INSERT INTO giveaways (user_id, title, keyword, winner_mode, claim_days, status) VALUES (?, 'Custom test', ?, ?, 30, 'open') RETURNING id"
        );
        $stmt->execute([$this->user, 'c' . bin2hex(random_bytes(3)), $mode]);

        return (int) $stmt->fetchColumn();
    }

    private function winner(int $giveawayId, string $twitchId): string
    {
        return (new ReflectionMethod(Giveaways::class, 'recordWinner'))
            ->invoke(null, Giveaways::find($this->user, $giveawayId), $twitchId, 'user' . $twitchId, null, 'manual', null);
    }

    private function viewer(string $twitchId): array
    {
        $stmt = $this->pdo->prepare('INSERT INTO viewers (twitch_user_id, twitch_login) VALUES (?, ?) RETURNING *');
        $stmt->execute([$twitchId, 'user' . $twitchId]);

        return $stmt->fetch();
    }

    public function testTheTextIsEncryptedLikeAKeyCode(): void
    {
        $id     = $this->prize();
        $stored = (string) $this->pdo->query("SELECT payload FROM custom_prizes WHERE id = {$id}")->fetchColumn();

        self::assertStringNotContainsString('GIFT-CARD-123', $stored);
        self::assertSame('GIFT-CARD-123', CustomPrizes::text($this->user, $id));
        self::assertSame('available', CustomPrizes::forUser($this->user)[0]['state']);
    }

    public function testATemplateOfASecretNeverKeepsTheSecret(): void
    {
        $this->prize('reveal', 'SECRET-1', false, true);
        $this->prize('answer', 'Your email?', false, true);

        $templates = CustomPrizes::templates($this->user);
        $byKind    = array_column($templates, null, 'kind');

        self::assertCount(2, $templates);
        self::assertNull($byKind['reveal']['payload'], 'A code is used once: the template must not keep it.');
        self::assertSame('Your email?', CustomPrizes::templateText($this->user, $byKind['answer']));
        self::assertCount(2, CustomPrizes::forUser($this->user), 'Templates are listed apart from the prizes.');
    }

    public function testAPrizeIsClaimedLikeAKeyAndMarkedGiven(): void
    {
        $id = $this->prize();
        $g  = $this->giveaway();

        self::assertSame(1, Giveaways::addCustomPrizes($this->user, $g, [$id]));
        self::assertSame(0, Giveaways::addCustomPrizes($this->user, $this->giveaway(), [$id]), 'A prize is in one giveaway at a time.');
        self::assertSame([], CustomPrizes::available($this->user));

        $token  = $this->winner($g, '701');
        $claim  = Giveaways::claimByToken($token);
        self::assertSame('Gift card', $claim['prizes'][0]['title']);
        self::assertSame('reveal', $claim['prizes'][0]['custom_kind']);

        self::assertSame('GIFT-CARD-123', Giveaways::claim($token, $this->viewer('701'), (int) $claim['prizes'][0]['id']));
        self::assertNotNull($this->pdo->query("SELECT given_at FROM custom_prizes WHERE id = {$id}")->fetchColumn());

        $winner = $this->pdo->query("SELECT * FROM giveaway_winners WHERE giveaway_id = {$g}")->fetch();
        $shown  = Giveaways::claimedPrize($winner);
        self::assertSame(['Gift card', 'GIFT-CARD-123'], [$shown['title'], $shown['code']]);
        self::assertSame('Gift card', Giveaways::prizesOf(['twitch_user_id' => '701'])[0]['game_title']);
        self::assertSame('given', CustomPrizes::forUser($this->user)[0]['state']);
        self::assertFalse(CustomPrizes::delete($this->user, $id), 'A given prize stays on record.');
    }

    public function testACustomPrizeNeverGoesToAVault(): void
    {
        $g = $this->giveaway();
        Giveaways::addCustomPrizes($this->user, $g, [$this->prize()]);
        $token  = $this->winner($g, '702');
        $prizes = Giveaways::claimByToken($token)['prizes'];

        $this->expectException(UserError::class);
        Giveaways::claim($token, $this->viewer('702'), (int) $prizes[0]['id'], $this->user);
    }

    public function testTheAnswerIsSealedAndOnlyReadWithTheGiveaway(): void
    {
        $g = $this->giveaway();
        Giveaways::addCustomPrizes($this->user, $g, [$this->prize('answer', 'Your email for shipping?')]);
        $token  = $this->winner($g, '703');
        $viewer = $this->viewer('703');
        $prizes = Giveaways::claimByToken($token)['prizes'];

        self::assertSame('Your email for shipping?', Giveaways::claim($token, $viewer, (int) $prizes[0]['id']));

        try {
            Giveaways::answer($token, ['twitch_user_id' => '999'], 'me@example.com');
            self::fail('Only the winner may answer.');
        } catch (UserError) {
        }

        $told = Giveaways::answer($token, $viewer, "  me@example.com\r\n");
        self::assertSame($g, $told['giveaway_id']);

        $row = $this->pdo->query("SELECT id, answer, answered_at FROM giveaway_prizes WHERE giveaway_id = {$g}")->fetch();
        self::assertStringNotContainsString('example.com', (string) $row['answer']);
        self::assertNotNull($row['answered_at']);
        self::assertSame('me@example.com', Giveaways::answerOf(Giveaways::find($this->user, $g), (int) $row['id'], $row['answer']));

        try {
            Giveaways::answer($token, $viewer, 'other@example.com');
            self::fail('An answer cannot be changed once sent.');
        } catch (UserError) {
        }

        $again = $this->pdo->query("SELECT answer, answered_at FROM giveaway_prizes WHERE id = {$row['id']}")->fetch();
        self::assertSame([$row['answer'], $row['answered_at']], [$again['answer'], $again['answered_at']]);

        $this->expectException(UserError::class);
        Giveaways::answer($token, $viewer, str_repeat('x', Giveaways::ANSWER_MAX + 1));
    }

    public function testFinishingReturnsUnclaimedCustomPrizesToTheVault(): void
    {
        $id = $this->prize();
        $g  = $this->giveaway();
        Giveaways::addCustomPrizes($this->user, $g, [$id]);

        self::assertSame(0, Giveaways::finish($this->user, $g), 'Only keys are counted as keys returned.');
        self::assertSame([$id], array_map('intval', array_column(CustomPrizes::available($this->user), 'id')));
    }

    public function testEditingTheTextReachesACopyAlreadyMadeClaimable(): void
    {
        $id = $this->prize();
        $g  = $this->giveaway('assigned');
        Giveaways::addCustomPrizes($this->user, $g, [$id]);
        Giveaways::makeClaimable($this->user, $g);

        CustomPrizes::save($this->user, ['id' => $id, 'title' => 'Gift card', 'description' => '', 'kind' => 'reveal', 'icon' => 'gift', 'payload' => 'NEW-CODE-456', 'template' => false]);

        $token = $this->winner($g, '704');
        self::assertSame('NEW-CODE-456', Giveaways::claim($token, $this->viewer('704'), null));
    }

    public function testARemovalHandsBackThePrizeAndForgetsTheAnswer(): void
    {
        $id = $this->prize('answer', 'Your address?');
        $g  = $this->giveaway();
        Giveaways::addCustomPrizes($this->user, $g, [$id]);
        $token  = $this->winner($g, '705');
        $viewer = $this->viewer('705');
        Giveaways::claim($token, $viewer, (int) Giveaways::claimByToken($token)['prizes'][0]['id']);
        Giveaways::answer($token, $viewer, 'Street 1');

        $winner = (int) $this->pdo->query("SELECT id FROM giveaway_winners WHERE giveaway_id = {$g}")->fetchColumn();
        self::assertSame('returned', PrizeRemovals::remove($this->user, $winner, 'Test', 'returned'));

        $row = $this->pdo->query("SELECT answer, answered_at, claimed_at FROM giveaway_prizes WHERE custom_prize_id = {$id}")->fetch();
        self::assertSame([null, null, null], [$row['answer'], $row['answered_at'], $row['claimed_at']]);
        self::assertNull($this->pdo->query("SELECT given_at FROM custom_prizes WHERE id = {$id}")->fetchColumn());
    }

    public function testTheNameAndKindAreRequired(): void
    {
        $this->expectException(UserError::class);
        CustomPrizes::save($this->user, ['title' => '  ', 'description' => '', 'kind' => 'reveal', 'icon' => 'gift', 'payload' => 'x', 'template' => false]);
    }
}
