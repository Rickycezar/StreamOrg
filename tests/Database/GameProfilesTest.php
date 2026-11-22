<?php
declare(strict_types=1);

/**
 * Viewers' looks in boss-draw: the Adventurer and the classic finale for
 * everybody until they choose, only what the game offers and the viewer
 * owns (heroes free, effects and other finales given or redeemed), a
 * finale per side that fits its hero, and every login a game asks about
 * answered.
 */
final class GameProfilesTest extends DatabaseTestCase
{
    private const DEFAULTS = ['melee' => 'adventurer', 'ranged' => 'adventurer', 'finale_melee' => 'classic', 'finale_ranged' => 'classic', 'scene' => 'royal'];

    protected function setUp(): void
    {
        parent::setUp();
        Cosmetics::forget();
    }

    private function viewer(string $login): int
    {
        return (int) $this->pdo->query("INSERT INTO viewers (twitch_user_id, twitch_login) VALUES ('" . crc32($login) . "', '{$login}') RETURNING id")->fetchColumn();
    }

    public function testEverybodyStartsAsTheAdventurer(): void
    {
        self::assertSame(self::DEFAULTS, GameProfiles::defaults('boss-draw'));
        self::assertContains('boss-draw', GameProfiles::games());
    }

    public function testALookKeepsOnlyWhatTheGameOffersAndTheViewerOwns(): void
    {
        $look = ['melee' => 'dwarf', 'ranged' => 'dragon', 'effect' => 'sparkles', 'finale_melee' => 'sword', 'hat' => 'crown'];

        self::assertSame(['melee' => 'dwarf', 'effect' => 'sparkles', 'finale_melee' => 'sword'], GameProfiles::clean('boss-draw', $look));
        self::assertSame(['melee' => 'dwarf'], GameProfiles::clean('boss-draw', $look, Cosmetics::owned(null, 'boss-draw')), 'Heroes are free; the effect and the sword finale are not.');
        self::assertSame(['finale_melee' => 'classic', 'finale_ranged' => 'classic'], GameProfiles::clean('boss-draw', ['finale' => 'classic']), 'An older single finale counts for both sides.');
    }

    public function testWhatIsGivenCanBeUsedAndTakingItBackFallsBackToTheDefault(): void
    {
        $viewer = $this->viewer('phpunit_sword');
        GameProfiles::save($viewer, 'boss-draw', ['effect' => 'sparkles', 'finale_ranged' => 'sword']);
        self::assertSame([], GameProfiles::chosen($viewer, 'boss-draw'), 'Nothing of it owned yet.');

        Cosmetics::grant($viewer, 'boss-draw', 'effect', 'sparkles', 'admin');
        Cosmetics::grant($viewer, 'boss-draw', 'finale', 'sword', 'admin');
        GameProfiles::save($viewer, 'boss-draw', ['effect' => 'sparkles', 'finale_ranged' => 'sword']);
        self::assertSame(['effect' => 'sparkles', 'finale_ranged' => 'sword'], GameProfiles::chosen($viewer, 'boss-draw'));
        self::assertSame('sword', GameProfiles::answer('boss-draw', 'phpunit_sword')['phpunit_sword']['finale_ranged']);

        Cosmetics::revoke($viewer, 'boss-draw', 'finale', 'sword');
        self::assertSame('classic', GameProfiles::answer('boss-draw', 'phpunit_sword')['phpunit_sword']['finale_ranged'], 'Taken back: the default plays again.');
        self::assertSame('sparkles', GameProfiles::lookOf($viewer, 'boss-draw')['effect']);
    }

    public function testAFinaleTiedToAHeroOnlyPlaysWithThatHero(): void
    {
        $sword = ['sides' => null, 'heroes' => ['dwarf']];

        self::assertTrue(GameProfiles::finaleFits($sword, 'melee', 'dwarf'));
        self::assertFalse(GameProfiles::finaleFits($sword, 'melee', 'adventurer'));
        self::assertFalse(GameProfiles::finaleFits(['sides' => ['ranged'], 'heroes' => null], 'melee', 'dwarf'));
        self::assertTrue(GameProfiles::finaleFits(['sides' => null, 'heroes' => null], 'ranged', 'battle_mage'));
    }

    public function testEveryLoginAskedIsAnswered(): void
    {
        $viewer = $this->viewer('phpunit_dwarf');
        GameProfiles::save($viewer, 'boss-draw', ['melee' => 'dwarf', 'ranged' => 'nope']);

        $answer = GameProfiles::answer('boss-draw', 'phpunit_dwarf,phpunit_nobody');

        $game = array_diff_key(self::DEFAULTS, ['scene' => true]);
        self::assertSame(['melee' => 'dwarf'] + $game + ['finale' => 'classic'], $answer['phpunit_dwarf'], '"finale" repeats the melee one for older games; the scene stays StreamOrg\'s.');
        self::assertSame($game + ['finale' => 'classic'], $answer['phpunit_nobody']);
        self::assertSame(['melee' => 'dwarf'] + self::DEFAULTS, GameProfiles::lookOf($viewer, 'boss-draw'));
    }

    public function testForgettingGoesBackToTheDefaults(): void
    {
        $viewer = $this->viewer('phpunit_mage');
        GameProfiles::save($viewer, 'boss-draw', ['ranged' => 'battle_mage']);
        self::assertSame(['ranged' => 'battle_mage'], GameProfiles::chosen($viewer, 'boss-draw'));

        GameProfiles::forget($viewer, 'boss-draw');
        self::assertSame(self::DEFAULTS, GameProfiles::lookOf($viewer, 'boss-draw'));
    }

    public function testAFittedEffectCoversTheHerosBody(): void
    {
        $effect = ['w' => 40, 'h' => 40, 'scale' => 3.0, 'heroScale' => 3.0, 'placements' => [[0.0, -32.0, 0]],
            'fit' => ['cover' => 1.2, 'content' => [5.0, 10.0, 30.0, 28.0]]];
        $adventurer = ['box' => [5.0, 10.0, 19.0, 21.0], 'anchor' => [13.5, 31.0], 'flip' => false];

        self::assertSame([[3.0, -43.5, 0, 3.0]], GameProfiles::effectCopies($effect, $adventurer), 'Centred on the body, the placement only giving the copy.');
        self::assertSame([[-3.0, -43.5, 0, 3.0]], GameProfiles::effectCopies($effect, ['flip' => true] + $adventurer), 'A hero facing left mirrors it.');
        self::assertSame([[0.0, -32.0, 0, 3.0]], GameProfiles::effectCopies(['fit' => null] + $effect, $adventurer), 'Without fit, the placement stands.');
    }

    public function testABadRequestIsRefused(): void
    {
        self::assertNull(GameProfiles::answer('boss-draw', ''));
        self::assertNull(GameProfiles::answer('boss-draw', 'ok,not-a-login'));
        self::assertNull(GameProfiles::answer('boss-draw', implode(',', array_map(static fn (int $i): string => 'u' . $i, range(1, 51)))));
        self::assertNull(GameProfiles::answer('no-such-game', 'someone'));
    }
}
