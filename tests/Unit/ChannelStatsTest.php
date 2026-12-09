<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;

/** Channel statistics: the periods, the change against the period before, and lives split into hours of the week. */
final class ChannelStatsTest extends TestCase
{
    public function testOnlyKnownPeriodsAreUsed(): void
    {
        self::assertSame(7, ChannelStats::period('7'));
        self::assertSame(365, ChannelStats::period(365));
        self::assertSame(ChannelStats::DEFAULT_PERIOD, ChannelStats::period('12'));
        self::assertSame(ChannelStats::DEFAULT_PERIOD, ChannelStats::period(null));
    }

    public function testTheChangeIsAPercentOfThePeriodBefore(): void
    {
        self::assertSame(50.0, ChannelStats::change(15, 10));
        self::assertSame(-25.0, ChannelStats::change(7.5, 10));
        self::assertNull(ChannelStats::change(5, 0), 'Nothing before: no percentage.');
    }

    public function testALiveIsSplitIntoTheHoursItCovers(): void
    {
        $heat = ChannelStats::heatmap([
            ['started_at' => '2026-12-05 20:30:00-03', 'seconds' => 5400, 'avg_viewers' => 10.0],
            ['started_at' => '2026-12-05 21:00:00-03', 'seconds' => 1800, 'avg_viewers' => 30.0],
        ], 'America/Sao_Paulo');

        self::assertSame(0.5, $heat['hours'][6][20], 'Saturday 20:30 to 21:00.');
        self::assertSame(1.5, $heat['hours'][6][21], 'Both lives in the 21:00 hour.');
        self::assertSame(0.0, $heat['hours'][6][22]);
        self::assertSame(16.7, $heat['viewers'][6][21], 'Viewers weighted by time live.');
        self::assertSame(1.5, $heat['max']);
    }

    public function testHoursFollowTheTimeZone(): void
    {
        $heat = ChannelStats::heatmap([['started_at' => '2026-12-06 01:00:00+00', 'seconds' => 3600, 'avg_viewers' => 5.0]], 'America/Sao_Paulo');

        self::assertSame(1.0, $heat['hours'][6][22], 'Sunday 01:00 UTC is Saturday 22:00 in São Paulo.');
    }

    public function testTheMedianOfLifts(): void
    {
        self::assertNull(CategoryStats::median([]));
        self::assertSame(16.0, CategoryStats::median([27.0, 5.5, 16.0]));
        self::assertSame(10.8, CategoryStats::median([-25.0, 20.0, 1.5, 40.0]), 'Between the two middle values.');
    }

    public function testSegmentsAndOrdersFallBackToSafeValues(): void
    {
        self::assertSame('all', AudienceStats::segment("x' OR 1=1"));
        self::assertSame('talkers', AudienceStats::segment('talkers'));
        self::assertSame('watch', AudienceStats::sort('watch DESC; DROP TABLE users'));
        self::assertSame('channels', AudienceStats::sort('channels'));
    }
}
