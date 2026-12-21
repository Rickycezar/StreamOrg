<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;

/**
 * Given keys by person: keys taken as direct gifts and as giveaway prizes
 * add up apart (a prize's extra keys count), links not used yet count as
 * waiting, and withdrawn or expired ones do not count.
 */
final class GivenPeopleTest extends TestCase
{
    public function testKeysAddUpByPersonSplitByHowTheyCame(): void
    {
        $row = static fn (string $id, string $state, bool $direct, int $keys, string $sent): array => [
            'twitch_user_id' => $id, 'twitch_login' => 'user' . $id, 'display_name' => 'User ' . $id,
            'state' => $state, 'is_direct' => $direct, 'keys' => $keys, 'sent_at' => $sent,
        ];

        $people = KeysController::givenPeople([
            $row('1', 'claimed', true, 1, '2026-12-01 10:00:00+00'),
            $row('1', 'claimed', false, 3, '2026-12-05 10:00:00+00'),
            $row('1', 'waiting', false, 0, '2026-12-09 10:00:00+00'),
            $row('1', 'cancelled', true, 1, '2026-12-10 10:00:00+00'),
            $row('2', 'claimed', false, 1, '2026-12-02 10:00:00+00'),
            $row('2', 'expired', true, 1, '2026-12-03 10:00:00+00'),
        ]);

        self::assertSame(['user1', 'user2'], array_column($people, 'login'), 'Most keys first.');
        self::assertSame([1, 3, 4, 1], [$people[0]['direct'], $people[0]['prizes'], $people[0]['total'], $people[0]['waiting']]);
        self::assertSame('2026-12-10 10:00:00+00', $people[0]['last']);
        self::assertSame([0, 1, 1, 0], [$people[1]['direct'], $people[1]['prizes'], $people[1]['total'], $people[1]['waiting']]);
    }
}
