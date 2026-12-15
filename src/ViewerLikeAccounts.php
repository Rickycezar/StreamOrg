<?php
declare(strict_types=1);

/**
 * Streamer accounts that are really viewers: made by people who only came
 * for prizes or the battle and signed up on the streamers' side. They are
 * active, not administrators, and show no sign of streaming with
 * StreamOrg: no keys or bundles, giveaways, streams or schedule, collabs,
 * coverage, embargoes, contacts, negotiations, overlays, media, support
 * images, chat bot (channel, commands, timers), statistics access, and
 * nothing Twitch recorded of their channel (lives, live log, schedule,
 * categories, channel events).
 *
 * Turning one into a viewer only switches the streamer side off: the
 * Twitch connection is dropped, the viewer side is kept (made from the
 * Twitch account when there was none) and unlinked, and the account is
 * deactivated, so an administrator can still turn it back on or delete it.
 */
final class ViewerLikeAccounts
{
    private const WORK = [
        'game_keys', 'key_bundles', 'giveaways', 'streams', 'user_stream_schedule', 'collabs', 'collab_session_members',
        'game_coverage', 'game_embargoes', 'game_preferences', 'contacts', 'negotiations', 'overlays', 'media_assets',
        'support_images', 'bot_channels', 'bot_commands', 'bot_custom_commands', 'bot_timers', 'stats_access',
        'twitch_broadcasts', 'twitch_live_log', 'twitch_schedule_segments', 'user_twitch_categories', 'channel_events',
    ];

    /** @return list<array<string, mixed>> */
    public static function all(): array
    {
        $none = implode(' AND ', array_map(
            static fn (string $table): string => "NOT EXISTS (SELECT 1 FROM {$table} w WHERE w.user_id = u.id)",
            self::WORK
        ));

        return Database::connection()->query(
            "SELECT u.id, u.username, u.display_name, u.email, u.created_at, u.last_login_at,
                    tc.twitch_login, v.id AS viewer_id, coalesce(v.twitch_login, tc.twitch_login) AS viewer_login
               FROM users u
          LEFT JOIN twitch_connections tc ON tc.user_id = u.id
          LEFT JOIN viewers v ON v.user_id = u.id
              WHERE u.is_active AND u.role <> 'admin' AND u.signup_status IS NULL AND {$none}
           ORDER BY u.created_at DESC, u.id DESC"
        )->fetchAll();
    }

    /** Whether the account is still one of them. */
    public static function isOne(int $userId): bool
    {
        foreach (self::all() as $row) {
            if ((int) $row['id'] === $userId) {
                return true;
            }
        }

        return false;
    }

    /** Switches the streamer side off, keeping (or making) the viewer side. */
    public static function convert(int $userId): void
    {
        $connection = TwitchUser::connection($userId);

        if ($connection !== null) {
            Viewers::forCreator($userId);
        }

        try {
            TwitchEventSub::unsubscribe($userId);
            TwitchUser::disconnect($userId);
        } catch (Throwable $e) {
            ErrorLog::note('viewer-like account, Twitch cleanup: ' . $e->getMessage());
        }

        Database::transaction(static function (PDO $pdo) use ($userId, $connection): void {
            if ($connection !== null) {
                $pdo->prepare('DELETE FROM twitch_connections WHERE user_id = ?')->execute([$userId]);
            }
            $pdo->prepare('UPDATE viewers SET user_id = NULL WHERE user_id = ?')->execute([$userId]);
            $pdo->prepare('UPDATE users SET is_active = false, updated_at = now() WHERE id = ?')->execute([$userId]);
            $pdo->prepare('DELETE FROM user_sessions WHERE user_id = ?')->execute([$userId]);
        });
    }
}
