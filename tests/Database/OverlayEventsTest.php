<?php
declare(strict_types=1);

/**
 * The events and viewer count overlays: a follow the chat bot sends
 * reaches the channel's enabled events overlays as a signal, and the
 * viewer count answers only to a viewer count overlay, from its
 * minute-long cache.
 */
final class OverlayEventsTest extends DatabaseTestCase
{
    private static function keyOf(array $overlay): string
    {
        return substr((string) $overlay['link'], strpos((string) $overlay['link'], '#') + 1);
    }

    public function testAFollowFromTheBotReachesTheEventsOverlays(): void
    {
        $user   = $this->createUser('phpunit_events');
        $events = Overlays::find(Overlays::create($user, 'events'), $user);
        $off    = Overlays::find(Overlays::create($user, 'events'), $user);
        $chat   = Overlays::find(Overlays::create($user, 'chat'), $user);
        $this->pdo->exec('UPDATE overlays SET is_enabled = false WHERE id = ' . (int) $off['id']);

        $stmt = $this->pdo->prepare(
            "INSERT INTO overlay_signals (overlay_id, kind, payload)
             SELECT id, 'event', CAST(? AS jsonb) FROM overlays WHERE user_id = ? AND type = 'events' AND is_enabled RETURNING overlay_id"
        );
        $stmt->execute([json_encode(['event' => 'follow', 'user' => 'NewFan']), $user]);

        self::assertSame([(int) $events['id']], array_map('intval', $stmt->fetchAll(PDO::FETCH_COLUMN)), 'Only the enabled events overlay gets it.');

        $state  = Overlays::state(self::keyOf($events), 0, 0);
        $signal = array_values(array_filter($state['signals'] ?? [], static fn (array $s): bool => $s['kind'] === 'event'));
        self::assertEquals(['event' => 'follow', 'user' => 'NewFan'], $signal[0]['payload'] ?? null);

        $chatState = Overlays::state(self::keyOf($chat), 0, 0);
        self::assertSame([], array_filter($chatState['signals'] ?? [], static fn (array $s): bool => $s['kind'] === 'event'));
    }

    public function testTheViewerCountAnswersOnlyAViewerCountOverlay(): void
    {
        $user    = $this->createUser('phpunit_viewers');
        $viewers = Overlays::find(Overlays::create($user, 'viewers'), $user);
        $chat    = Overlays::find(Overlays::create($user, 'chat'), $user);

        self::assertSame(['live' => false, 'viewers' => null], Overlays::viewers(self::keyOf($viewers)), 'No Twitch connected: not live.');
        self::assertNull(Overlays::viewers(self::keyOf($chat)));
        self::assertNull(Overlays::viewers('not-a-key'));

        $this->pdo->prepare("INSERT INTO twitch_connections (user_id, twitch_user_id, twitch_login, access_token, refresh_token, expires_at, scopes) VALUES (?, '990077', 'phpunit_live', 'x', 'x', now(), '')")->execute([$user]);
        $this->pdo->exec("INSERT INTO twitch_viewer_counts (twitch_user_id, viewers) VALUES ('990077', 321) ON CONFLICT (twitch_user_id) DO UPDATE SET viewers = 321, fetched_at = now()");

        self::assertSame(['live' => true, 'viewers' => 321], Overlays::viewers(self::keyOf($viewers)), 'Answered from the cache, without asking Twitch.');
    }
}
