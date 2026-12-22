<?php
declare(strict_types=1);

/**
 * What a new stream starts with: Just Chatting until changed, the tags
 * set (checked with Twitch's rules), and a title and fixed message kept
 * for the form to offer.
 */
final class LiveDefaultsTest extends DatabaseTestCase
{
    public function testDefaultsStartInJustChattingAndKeepWhatIsSet(): void
    {
        $user = $this->createUser('phpunit_livedef_' . bin2hex(random_bytes(3)));

        self::assertSame(['category' => ['509658', 'Just Chatting'], 'tags' => [], 'title' => null, 'pin' => null], LiveDefaults::forUser($user));

        $set = LiveDefaults::fromInput(['tags' => 'Brasil, chill,#Terror', 'title' => '  Noite   #{live} ', 'pin_message' => 'Segue!'], [null, null], ['live']);
        LiveDefaults::save($user, $set);

        self::assertSame(['category' => [null, null], 'tags' => ['Brasil', 'chill', 'Terror'], 'title' => 'Noite #{live}', 'pin' => 'Segue!'], LiveDefaults::forUser($user));
        self::assertSame(['Brasil', 'chill', 'Terror'], LiveDefaults::tags($user), 'Tags set: the channel is not asked.');

        $this->expectException(UserError::class);
        LiveDefaults::fromInput(['tags' => 'Chill Vibes'], [null, null], []);
    }
}
