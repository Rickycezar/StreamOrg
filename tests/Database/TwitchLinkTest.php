<?php
declare(strict_types=1);

/**
 * Signing in with a Twitch account that created a streamer account (only
 * once that account works), and noticing a Twitch connection that lacks
 * permissions StreamOrg asks for now.
 */
final class TwitchLinkTest extends DatabaseTestCase
{
    public function testTheAccountATwitchAccountCreatedIsEnteredOnceItWorks(): void
    {
        $user = $this->createUser('phpunit_tl_new');
        $this->pdo->prepare("UPDATE users SET signup_twitch_user_id = 'tw-tl-1', signup_status = 'pending', is_active = false, email_verified_at = NULL WHERE id = ?")->execute([$user]);

        self::assertNull(Auth::attemptSignupTwitch('tw-tl-1'), 'Not before the e-mail is confirmed and the account let in.');

        $this->pdo->prepare('UPDATE users SET signup_status = NULL, is_active = true, email_verified_at = now() WHERE id = ?')->execute([$user]);

        self::assertNull(Auth::attemptSignupTwitch('tw-tl-other'), 'Another Twitch account does not enter it.');
        self::assertSame($user, Auth::attemptSignupTwitch('tw-tl-1'));

        $row = $this->pdo->query("SELECT signup_twitch_user_id, twitch_signin FROM users WHERE id = {$user}")->fetch();
        self::assertNull($row['signup_twitch_user_id'], 'The mark is used once.');
        self::assertTrue((bool) $row['twitch_signin']);
        self::assertNull(Auth::attemptSignupTwitch('tw-tl-1'));
    }

    public function testMissingPermissionsAreNoticed(): void
    {
        $user = $this->createUser('phpunit_tl_scopes');
        self::assertSame([], TwitchUser::missingScopes($user), 'Not connected: nothing to ask.');

        $this->pdo->prepare(
            "INSERT INTO twitch_connections (user_id, twitch_user_id, twitch_login, access_token, refresh_token, expires_at, scopes)
             VALUES (?, 'tw-tl-2', 'phpunit_tl_channel', 'x', 'x', now(), ?)"
        )->execute([$user, str_replace(' ' . TwitchUser::SUBSCRIBERS_SCOPE, '', TwitchUser::SCOPE)]);

        self::assertSame([TwitchUser::SUBSCRIBERS_SCOPE], TwitchUser::missingScopes($user));

        $this->pdo->prepare('UPDATE twitch_connections SET scopes = ? WHERE user_id = ?')->execute([TwitchUser::SCOPE, $user]);
        self::assertSame([], TwitchUser::missingScopes($user));
    }
}
