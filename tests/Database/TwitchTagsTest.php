<?php
declare(strict_types=1);

/**
 * Tag suggestions from past streams (most used first, sponsor tags left
 * out), and the latest title and fixed message a new stream can take.
 */
final class TwitchTagsTest extends DatabaseTestCase
{
    public function testPastStreamsSuggestTheirTagsMostUsedFirst(): void
    {
        $user    = $this->createUser('phpunit_tags_' . bin2hex(random_bytes(3)));
        $sponsor = (string) $this->pdo->query('SELECT code FROM key_platforms WHERE tags_content LIMIT 1')->fetchColumn();
        $insert  = $this->pdo->prepare('INSERT INTO planned_streams (user_id, starts_at, ends_at, title, pin_message, tags) VALUES (?, ?, ?, ?, ?, ?)');
        $insert->execute([$user, '2033-01-01 20:00+00', '2033-01-01 22:00+00', 'Old', null, pg_text_array(['Chill', 'Brasil'])]);
        $insert->execute([$user, '2033-01-02 20:00+00', '2033-01-02 22:00+00', null, 'Follow!', pg_text_array(['brasil', 'Not a tag', $sponsor !== '' ? $sponsor : 'x'])]);
        $insert->execute([$user, '2033-01-03 20:00+00', '2033-01-03 22:00+00', null, null, pg_text_array([])]);

        $history = TwitchTags::history($user);
        self::assertSame('brasil', mb_strtolower($history[0]), 'Used twice: first, once whatever its case.');
        self::assertContains('Chill', $history);
        self::assertNotContains('Not a tag', $history, 'Twitch would refuse it.');

        if ($sponsor !== '' && preg_match('/^[\p{L}\p{N}]+$/u', $sponsor)) {
            self::assertNotContains($sponsor, $history, 'Sponsor tags come from the content, not the stream.');
        }

        self::assertSame(['title' => 'Old', 'pin' => 'Follow!'], PlannedStreams::lastOwn($user, null), 'Each from the latest stream that has one.');
    }
}
