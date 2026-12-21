<?php
declare(strict_types=1);

/**
 * !clip on the site: a streamer's block list (cleaned up, replaced as a
 * whole), the channels a viewer can clip in (the bot there, the command
 * on, not blocked), the permission as the clips page sees it, and the
 * clip's length and bot fallback settings.
 */
final class ViewerClipsTest extends DatabaseTestCase
{
    public function testTheBlockListAndTheChannelsAViewerCanClipIn(): void
    {
        $streamer = $this->createUser('phpunit_clip_streamer');
        $this->pdo->prepare("INSERT INTO twitch_connections (user_id, twitch_user_id, twitch_login, access_token, refresh_token, expires_at, scopes)
            VALUES (?, '880001', 'phpunit_clip_chan', 'x', 'x', now() + interval '1 hour', 'clips:edit')")->execute([$streamer]);
        $this->pdo->prepare("INSERT INTO bot_channels (user_id, is_enabled, access) VALUES (?, true, 'moderator')")->execute([$streamer]);
        $viewer = $this->pdo->query("INSERT INTO viewers (twitch_user_id, twitch_login) VALUES ('880002', 'phpunit_clipper') RETURNING *")->fetch();

        $logins = static fn (array $viewer): array => array_column(ViewerClips::channels($viewer), 'login');

        self::assertContains('phpunit_clip_chan', $logins($viewer), 'On by default: no streamer has to allow it.');

        ViewerClips::saveBlocked($streamer, "@PHPUnit_Clipper\nhttps://twitch.tv/outro_chato, outro_chato");
        self::assertSame(['outro_chato', 'phpunit_clipper'], ViewerClips::blocked($streamer));
        self::assertNotContains('phpunit_clip_chan', $logins($viewer));

        ViewerClips::saveBlocked($streamer, '');
        self::assertSame([], ViewerClips::blocked($streamer));
        self::assertContains('phpunit_clip_chan', $logins($viewer));

        $this->expectException(UserError::class);
        ViewerClips::saveBlocked($streamer, 'not-a-login!');
    }

    public function testTheClipSettingsStartAtTwitchsDefaultAndStayWithinItsRange(): void
    {
        $streamer = $this->createUser('phpunit_clip_settings');

        self::assertSame(['seconds' => 30, 'bot_fallback' => false, 'send_link' => true], ViewerClips::settings($streamer));

        ViewerClips::saveSettings($streamer, ['seconds' => '45', 'bot_fallback' => '1', 'send_link' => '1']);
        self::assertSame(['seconds' => 45, 'bot_fallback' => true, 'send_link' => true], ViewerClips::settings($streamer));

        ViewerClips::saveSettings($streamer, ['seconds' => '60']);
        self::assertSame(['seconds' => 60, 'bot_fallback' => false, 'send_link' => false], ViewerClips::settings($streamer), 'Unticked boxes turn them off.');

        foreach (['4', '61', 'x'] as $wrong) {
            try {
                ViewerClips::saveSettings($streamer, ['seconds' => $wrong]);
                self::fail($wrong . ' was taken');
            } catch (UserError) {
                self::assertSame(60, ViewerClips::settings($streamer)['seconds']);
            }
        }
    }

    public function testSavingTheClipCardWithItsTextsUntouchedKeepsTheDefaultCommand(): void
    {
        $streamer = $this->createUser('phpunit_clip_card');
        $clip = ChatBot::commandsFor($streamer)['clip'];
        $form = [
            'trigger'          => $clip['trigger'],
            'aliases'          => implode(' ', $clip['aliases'] ?? []),
            'response'         => $clip['response'],
            'permission'       => $clip['permission'],
            'cooldown_seconds' => (string) $clip['cooldown_seconds'],
            'messages'         => $clip['messages'],
        ] + ($clip['is_enabled'] ? ['is_enabled' => '1'] : []);

        self::assertFalse(ChatBot::commandChanged($streamer, 'clip', ChatBot::commandFromInput('clip', $form)));
        self::assertTrue(ChatBot::commandChanged($streamer, 'clip', ChatBot::commandFromInput('clip', ['response' => 'Outro {link}'] + $form)));
        self::assertTrue(ChatBot::commandChanged($streamer, 'clip', ChatBot::commandFromInput('clip', ['permission' => 'moderator'] + $form)));
    }

    public function testThePermissionAsTheClipsPageSeesIt(): void
    {
        $viewer = $this->pdo->query("INSERT INTO viewers (twitch_user_id, twitch_login) VALUES ('880003', 'phpunit_clip_viewer') RETURNING *")->fetch();

        self::assertSame(['authorized' => false, 'since' => null, 'via_channel' => false], ViewerClips::authorization($viewer));

        $this->pdo->prepare("INSERT INTO viewer_twitch_tokens (viewer_id, access_token, refresh_token, expires_at, scopes) VALUES (?, 'a', 'r', now(), 'clips:edit')")
            ->execute([$viewer['id']]);
        self::assertTrue(ViewerClips::authorization($viewer)['authorized']);

        $streamer = $this->createUser('phpunit_clip_self');
        $this->pdo->prepare("INSERT INTO twitch_connections (user_id, twitch_user_id, twitch_login, access_token, refresh_token, expires_at, scopes)
            VALUES (?, '880004', 'phpunit_clip_self', 'x', 'x', now(), 'channel:bot clips:edit')")->execute([$streamer]);
        $self = $this->pdo->query("INSERT INTO viewers (twitch_user_id, twitch_login) VALUES ('880004', 'phpunit_clip_self') RETURNING *")->fetch();
        self::assertTrue(ViewerClips::authorization($self)['via_channel'], 'A streamer clips with their channel connection.');
    }
}
