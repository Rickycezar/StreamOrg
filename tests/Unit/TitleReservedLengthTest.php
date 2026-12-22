<?php
declare(strict_types=1);

/** A title's length for the 140-character limit, each counter counted as 4 characters. */
final class TitleReservedLengthTest extends \PHPUnit\Framework\TestCase
{
    public function testKnownCountersCountAsFourAndUnknownOnesAsWritten(): void
    {
        self::assertSame(mb_strlen('[#0000] Ep 0000 {other}'), TitleCounters::reservedLength('[#{ep}] Ep {ep} {other}', ['ep']));
        self::assertSame(5, TitleCounters::reservedLength('Plain', ['ep']));
    }

    public function testAStreamTitleThatFitsOnlyWithTodaysNumberIsRefused(): void
    {
        $start = new DateTimeImmutable('2030-01-01 20:00');
        $title = str_repeat('a', 137) . '{n}';

        $this->expectException(UserError::class);
        PlannedStreams::fromInput(['title' => $title], $start, $start->modify('+2 hours'), [null, null], ['n']);
    }
}
