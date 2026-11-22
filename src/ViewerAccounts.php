<?php
declare(strict_types=1);

/**
 * What a viewer can set up beyond their Twitch sign-in (see
 * 065_viewer_accounts.sql): a name of their own, an e-mail confirmed
 * through a link, and, once the e-mail is confirmed, a username and a
 * password to sign in without Twitch. The first sign-in is always with
 * Twitch, which is what proves who they are; a creator's viewer side
 * follows their creator account instead (Viewers::forCreator).
 */
final class ViewerAccounts
{
    public const VERIFY_HOURS = 48;

    public const NAME_MAX = 60;

    /** Confirmation e-mails a viewer may ask for: per hour, per day; and from one network address. */
    private const SEND_LIMITS = ['viewer' => [3, 10], 'ip' => [10, 30]];

    /** The name a viewer is shown by: their own, else Twitch's. */
    public static function nameOf(array $viewer): string
    {
        return (string) (($viewer['name'] ?? '') ?: ($viewer['display_name'] ?: $viewer['twitch_login']));
    }

    /** @throws UserError */
    public static function rename(array $viewer, string $name): void
    {
        $name = trim((string) preg_replace('/\s+/u', ' ', $name));

        if (mb_strlen($name) > self::NAME_MAX) {
            throw new UserError(sprintf(__('ui.viewer_account.error_name'), self::NAME_MAX));
        }

        Database::connection()->prepare('UPDATE viewers SET name = ? WHERE id = ?')->execute([$name === '' ? null : $name, $viewer['id']]);
    }

    /**
     * Sets (or changes) the e-mail: it is unconfirmed until its link is
     * followed, and while it is, signing in with a password stops. The
     * link goes out when e-mail is live.
     *
     * @return bool whether the confirmation e-mail was queued
     * @throws UserError
     */
    public static function setEmail(array $viewer, string $email): bool
    {
        $email = mb_strtolower(trim($email));

        if ($email === '') {
            Database::connection()->prepare('UPDATE viewers SET email = NULL, email_verified_at = NULL, username = NULL, password_hash = NULL WHERE id = ?')
                ->execute([$viewer['id']]);

            return false;
        }

        if (filter_var($email, FILTER_VALIDATE_EMAIL) === false || strlen($email) > 254) {
            throw new UserError(__('ui.message.user_bad_email'));
        }

        if ($email === mb_strtolower((string) ($viewer['email'] ?? '')) && $viewer['email_verified_at'] !== null) {
            return false;
        }

        $taken = Database::connection()->prepare('SELECT 1 FROM viewers WHERE email = ?::citext AND id <> ? AND email_verified_at IS NOT NULL');
        $taken->execute([$email, $viewer['id']]);

        if ($taken->fetchColumn() !== false) {
            throw new UserError(__('ui.viewer_account.error_email_taken'));
        }

        if (Mailer::ready() && !self::maySend((int) $viewer['id'])) {
            throw new UserError(__('ui.viewer_account.error_too_many'));
        }

        Database::connection()->prepare('UPDATE viewers SET email = ?, email_verified_at = NULL, username = NULL, password_hash = NULL WHERE id = ?')
            ->execute([$email, $viewer['id']]);

        return self::sendConfirmation(['email' => $email] + $viewer);
    }

    /**
     * Whether another confirmation e-mail may go out now: a viewer, and a
     * network address, may only ask for a few an hour and a day (so the
     * site cannot be used to flood an inbox or its own mail quota).
     */
    public static function maySend(int $viewerId): bool
    {
        $pdo   = Database::connection();
        $count = static function (string $where, mixed $value, string $period) use ($pdo): int {
            $stmt = $pdo->prepare("SELECT count(*) FROM viewer_email_tokens WHERE {$where} = ? AND created_at > now() - interval '1 {$period}'");
            $stmt->execute([$value]);

            return (int) $stmt->fetchColumn();
        };

        [$hour, $day] = self::SEND_LIMITS['viewer'];

        if ($count('viewer_id', $viewerId, 'hour') >= $hour || $count('viewer_id', $viewerId, 'day') >= $day) {
            return false;
        }

        $ip = client_ip();
        [$hour, $day] = self::SEND_LIMITS['ip'];

        return $ip === null || ($count('ip', $ip, 'hour') < $hour && $count('ip', $ip, 'day') < $day);
    }

    /**
     * Sends the link that confirms the viewer's e-mail (only when e-mail is
     * live, and within the sending limits). The e-mail names them by their
     * Twitch login, never by text they typed.
     */
    public static function sendConfirmation(array $viewer): bool
    {
        if (!Mailer::ready() || empty($viewer['email']) || !self::maySend((int) $viewer['id'])) {
            return false;
        }

        $token = rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '=');
        $pdo   = Database::connection();
        $pdo->prepare('UPDATE viewer_email_tokens SET used_at = now() WHERE viewer_id = ? AND used_at IS NULL')->execute([$viewer['id']]);
        $pdo->prepare('INSERT INTO viewer_email_tokens (viewer_id, token_hash, email, ip, expires_at) VALUES (?, ?, ?, ?, now() + make_interval(hours => ?))')
            ->execute([$viewer['id'], hash('sha256', $token), $viewer['email'], client_ip(), self::VERIFY_HOURS]);

        $locale = Lang::locale();
        $link   = rtrim(public_base_url($locale), '/') . url('/viewer/email/verify?t=' . $token);

        return Mailer::queue('verify_email', ['address' => (string) $viewer['email'], 'locale' => $locale],
            ['name' => (string) $viewer['twitch_login'], 'hours' => self::VERIFY_HOURS], $link) !== null;
    }

    /**
     * Follows a confirmation link: the viewer whose e-mail it confirmed, or
     * null (unknown, used, expired, the e-mail changed since, or another
     * viewer confirmed that address first). Whoever else typed the same
     * address without confirming it loses it.
     */
    public static function confirm(string $token): ?int
    {
        if ($token === '' || strlen($token) > 100) {
            return null;
        }

        return Database::transaction(static function (PDO $pdo) use ($token): ?int {
            $stmt = $pdo->prepare(
                'SELECT t.id, t.viewer_id FROM viewer_email_tokens t JOIN viewers v ON v.id = t.viewer_id
                  WHERE t.token_hash = ? AND t.used_at IS NULL AND t.expires_at > now() AND t.email = v.email
                    FOR UPDATE OF t'
            );
            $stmt->execute([hash('sha256', $token)]);
            $row = $stmt->fetch();

            if ($row === false) {
                return null;
            }

            $owner = $pdo->prepare('SELECT 1 FROM viewers WHERE email = (SELECT email FROM viewers WHERE id = ?) AND id <> ? AND email_verified_at IS NOT NULL');
            $owner->execute([$row['viewer_id'], $row['viewer_id']]);

            if ($owner->fetchColumn() !== false) {
                return null;
            }

            $pdo->prepare('UPDATE viewer_email_tokens SET used_at = now() WHERE id = ?')->execute([$row['id']]);
            $pdo->prepare('UPDATE viewers SET email_verified_at = now() WHERE id = ?')->execute([$row['viewer_id']]);
            $pdo->prepare(
                'UPDATE viewers SET email = NULL WHERE email = (SELECT email FROM viewers WHERE id = ?) AND id <> ? AND email_verified_at IS NULL'
            )->execute([$row['viewer_id'], $row['viewer_id']]);

            return (int) $row['viewer_id'];
        });
    }

    /**
     * Sets the username and password for signing in without Twitch; only
     * with a confirmed e-mail. The Twitch sign-in that got them here is
     * what allows it, so no current password is asked.
     *
     * @throws UserError
     */
    public static function setLogin(array $viewer, string $username, #[\SensitiveParameter] string $password, #[\SensitiveParameter] string $confirm): void
    {
        $username = trim($username);

        $error = match (true) {
            empty($viewer['email_verified_at'])                     => 'ui.viewer_account.error_confirm_first',
            !preg_match('/^[A-Za-z0-9_.-]{3,32}$/', $username)     => 'ui.message.user_bad_username',
            mb_strlen($password) < 10                               => 'ui.message.password_short',
            $password !== $confirm                                  => 'ui.message.password_mismatch',
            default                                                 => null,
        };

        if ($error !== null) {
            throw new UserError(__($error));
        }

        $taken = Database::connection()->prepare('SELECT 1 FROM viewers WHERE username = ?::citext AND id <> ?');
        $taken->execute([$username, $viewer['id']]);

        if ($taken->fetchColumn() !== false) {
            throw new UserError(__('ui.message.user_username_taken'));
        }

        Database::connection()->prepare('UPDATE viewers SET username = ?, password_hash = ? WHERE id = ?')
            ->execute([$username, Auth::hash($password), $viewer['id']]);
    }

    /** Stops signing in with a password (Twitch keeps working). */
    public static function clearLogin(array $viewer): void
    {
        Database::connection()->prepare('UPDATE viewers SET username = NULL, password_hash = NULL WHERE id = ?')->execute([$viewer['id']]);
    }

    /**
     * What password guesses count against: the viewer account a username
     * or confirmed e-mail names (so both count together), else what was
     * typed.
     */
    public static function guessSubject(string $who): string
    {
        $stmt = Database::connection()->prepare(
            'SELECT id FROM viewers WHERE (username = ?::citext OR (email = ?::citext AND email_verified_at IS NOT NULL)) AND password_hash IS NOT NULL LIMIT 1'
        );
        $stmt->execute([trim($who), trim($who)]);
        $id = $stmt->fetchColumn();

        return $id !== false ? 'viewer#' . $id : 'viewer:' . mb_strtolower(trim($who));
    }

    /**
     * The viewer a username (or confirmed e-mail) and password belong to,
     * or null. Only viewers who set a password, with their e-mail still
     * confirmed.
     */
    public static function check(string $who, #[\SensitiveParameter] string $password): ?array
    {
        $who = trim($who);

        if ($who === '' || $password === '') {
            return null;
        }

        $stmt = Database::connection()->prepare(
            'SELECT * FROM viewers WHERE (username = ?::citext OR email = ?::citext)
                AND password_hash IS NOT NULL AND email_verified_at IS NOT NULL LIMIT 1'
        );
        $stmt->execute([$who, $who]);
        $viewer = $stmt->fetch();

        if ($viewer === false) {
            Auth::wasteCheck($password);
            return null;
        }

        if (!password_verify($password, (string) $viewer['password_hash'])) {
            return null;
        }

        return $viewer;
    }
}
