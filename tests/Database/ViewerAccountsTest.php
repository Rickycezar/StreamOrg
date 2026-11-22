<?php
declare(strict_types=1);

/**
 * Viewers beyond Twitch: a name of their own, an e-mail confirmed through
 * a link, a password only once it is, signing in with it; and creators
 * signing in with the Twitch account they connected.
 */
final class ViewerAccountsTest extends DatabaseTestCase
{
    private array $viewer;

    protected function setUp(): void
    {
        parent::setUp();
        Settings::forget();

        $this->viewer = $this->pdo->query("INSERT INTO viewers (twitch_user_id, twitch_login, display_name) VALUES ('77001', 'phpunit_viewer', 'PhpUnit_Viewer') RETURNING *")->fetch();
    }

    protected function tearDown(): void
    {
        parent::tearDown();
        Settings::forget();
    }

    private function fresh(): array
    {
        return $this->pdo->query("SELECT * FROM viewers WHERE id = {$this->viewer['id']}")->fetch();
    }

    private function token(): string
    {
        $token = 'phpunit-token-' . bin2hex(random_bytes(8));
        $this->pdo->prepare("INSERT INTO viewer_email_tokens (viewer_id, token_hash, email, expires_at) VALUES (?, ?, ?, now() + interval '1 hour')")
            ->execute([$this->viewer['id'], hash('sha256', $token), $this->fresh()['email']]);

        return $token;
    }

    public function testANameOfTheirOwnOrTwitchs(): void
    {
        self::assertSame('PhpUnit_Viewer', ViewerAccounts::nameOf($this->fresh()));

        ViewerAccounts::rename($this->fresh(), '  Ana   Viewer ');
        self::assertSame('Ana Viewer', ViewerAccounts::nameOf($this->fresh()));

        ViewerAccounts::rename($this->fresh(), '');
        self::assertSame('PhpUnit_Viewer', ViewerAccounts::nameOf($this->fresh()));
    }

    public function testAPasswordNeedsAConfirmedEmailAndSignsIn(): void
    {
        try {
            ViewerAccounts::setLogin($this->fresh(), 'phpunit_ana', 'long-password-1', 'long-password-1');
            self::fail('A password was set without a confirmed e-mail.');
        } catch (UserError) {
        }

        ViewerAccounts::setEmail($this->fresh(), 'Ana@Example.com');
        self::assertSame('ana@example.com', $this->fresh()['email']);
        self::assertNull($this->fresh()['email_verified_at']);

        self::assertSame((int) $this->viewer['id'], ViewerAccounts::confirm($this->token()));
        self::assertNotNull($this->fresh()['email_verified_at']);

        ViewerAccounts::setLogin($this->fresh(), 'phpunit_ana', 'long-password-1', 'long-password-1');

        self::assertSame((int) $this->viewer['id'], (int) ViewerAccounts::check('phpunit_ana', 'long-password-1')['id']);
        self::assertSame((int) $this->viewer['id'], (int) ViewerAccounts::check('ANA@example.com', 'long-password-1')['id'], 'The confirmed e-mail works as the username too.');
        self::assertNull(ViewerAccounts::check('phpunit_ana', 'wrong-password'));
        self::assertSame(ViewerAccounts::guessSubject('phpunit_ana'), ViewerAccounts::guessSubject('ANA@example.com'), 'Guesses by username and by e-mail count together.');
    }

    public function testChangingTheEmailStopsThePasswordUntilConfirmedAgain(): void
    {
        ViewerAccounts::setEmail($this->fresh(), 'ana@example.com');
        ViewerAccounts::confirm($this->token());
        ViewerAccounts::setLogin($this->fresh(), 'phpunit_ana', 'long-password-1', 'long-password-1');

        ViewerAccounts::setEmail($this->fresh(), 'new@example.com');

        self::assertNull($this->fresh()['email_verified_at']);
        self::assertNull(ViewerAccounts::check('phpunit_ana', 'long-password-1'), 'A new, unconfirmed e-mail cannot be the way back in.');
    }

    public function testALinkWorksOnceAndOnlyForTheEmailItWasSentTo(): void
    {
        ViewerAccounts::setEmail($this->fresh(), 'ana@example.com');
        $token = $this->token();
        $this->pdo->exec("UPDATE viewers SET email = 'other@example.com' WHERE id = {$this->viewer['id']}");

        self::assertNull(ViewerAccounts::confirm($token), 'The e-mail changed since the link was sent.');

        $this->pdo->exec("UPDATE viewers SET email = 'ana@example.com' WHERE id = {$this->viewer['id']}");
        self::assertNotNull(ViewerAccounts::confirm($token));
        self::assertNull(ViewerAccounts::confirm($token), 'Only once.');
    }

    public function testOnlyAConfirmedEmailBelongsToOneViewer(): void
    {
        $this->pdo->exec("INSERT INTO viewers (twitch_user_id, twitch_login, email, email_verified_at) VALUES ('77002', 'phpunit_owner', 'taken@example.com', now())");

        try {
            ViewerAccounts::setEmail($this->fresh(), 'Taken@Example.com');
            self::fail('A confirmed address was taken.');
        } catch (UserError) {
        }

        $squatter = $this->pdo->query("INSERT INTO viewers (twitch_user_id, twitch_login, email) VALUES ('77003', 'phpunit_squatter', 'mine@example.com') RETURNING id")->fetchColumn();
        ViewerAccounts::setEmail($this->fresh(), 'mine@example.com');
        self::assertSame('mine@example.com', $this->fresh()['email'], 'Someone who only typed it does not block it.');

        ViewerAccounts::confirm($this->token());
        self::assertNull($this->pdo->query("SELECT email FROM viewers WHERE id = {$squatter}")->fetchColumn(), 'Confirming takes it from the others.');
    }

    public function testConfirmationEmailsAreLimited(): void
    {
        $insert = $this->pdo->prepare("INSERT INTO viewer_email_tokens (viewer_id, token_hash, email, expires_at) VALUES (?, ?, 'a@example.com', now() + interval '1 hour')");

        self::assertTrue(ViewerAccounts::maySend((int) $this->viewer['id']));

        foreach (range(1, 3) as $n) {
            $insert->execute([$this->viewer['id'], 'phpunit-limit-' . $n . bin2hex(random_bytes(4))]);
        }

        self::assertFalse(ViewerAccounts::maySend((int) $this->viewer['id']), 'Three in the last hour is the limit.');
    }

    public function testACreatorSignsInWithTwitchOnlyOnceTheyTurnedItOn(): void
    {
        $user = $this->createUser('phpunit_twitch_creator');
        $this->pdo->prepare(
            "INSERT INTO twitch_connections (user_id, twitch_user_id, twitch_login, access_token, refresh_token, expires_at, scopes)
             VALUES (?, '88001', 'phpunit_channel', 'x', 'x', now(), '')"
        )->execute([$user]);

        self::assertNull(Auth::creatorForTwitch('88001')['twitch_signin'], 'Not decided yet.');
        self::assertNull(Auth::attemptTwitch('88001'), 'Undecided: the password comes first.');

        $this->pdo->exec("UPDATE users SET twitch_signin = true WHERE id = {$user}");
        self::assertSame($user, Auth::attemptTwitch('88001'));
        self::assertSame($user, Auth::id());
        self::assertNull(Auth::attemptTwitch('88999'), 'An unknown Twitch account signs no creator in.');

        $this->pdo->exec("UPDATE users SET twitch_signin = false WHERE id = {$user}");
        self::assertNull(Auth::attemptTwitch('88001'));
        self::assertFalse(Auth::creatorForTwitch('88001')['twitch_signin']);

        $this->pdo->exec("UPDATE users SET twitch_signin = true, is_active = false WHERE id = {$user}");
        self::assertNull(Auth::attemptTwitch('88001'), 'Nor a deactivated account.');
    }

    public function testATwitchAccountBelongsToOneCreator(): void
    {
        $a = $this->createUser('phpunit_twitch_a');
        $b = $this->createUser('phpunit_twitch_b');
        $insert = $this->pdo->prepare(
            "INSERT INTO twitch_connections (user_id, twitch_user_id, twitch_login, access_token, refresh_token, expires_at, scopes)
             VALUES (?, '88002', 'phpunit_shared', 'x', 'x', now(), '')"
        );
        $insert->execute([$a]);

        $this->expectException(PDOException::class);
        $insert->execute([$b]);
    }
}
