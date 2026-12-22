<?php
declare(strict_types=1);

/** A Steam news post turned into the plain text the game details show. */
final class SteamNewsTextTest extends \PHPUnit\Framework\TestCase
{
    public function testMarkupGoesAndParagraphsStay(): void
    {
        $raw = "[p]Hello friends,[/p][p]Vote for [b]Our Game[/b], [url=https://x.test]here[/url]![/p]"
             . "[img]{STEAM_CLAN_IMAGE}/1/a.png[/img]<p>Thanks &amp; see you</p>";

        self::assertSame("Hello friends,\n\nVote for Our Game, here!\n\nThanks & see you", SteamProvider::newsText($raw));
    }

    public function testTagsWithAttributesAndListsAreCleaned(): void
    {
        $raw = '[p align="justify"]We\'re thrilled![/p][url="https://x.test"]Read[/url][list][*]Fixed a crash[*]New map[/list]<h2 class="x">End</h2>';

        self::assertSame("We're thrilled!\nRead\n• Fixed a crash\n• New map\n\nEnd", SteamProvider::newsText($raw));
    }

    public function testAWholePostIsKeptAndOnlyAHugeOneIsCut(): void
    {
        self::assertSame(trim(str_repeat('patch notes ', 100)), SteamProvider::newsText(str_repeat('patch notes ', 100)));

        $text = SteamProvider::newsText(str_repeat('patch notes ', 3000));
        self::assertLessThanOrEqual(20001, mb_strlen($text));
        self::assertMatchesRegularExpression('/(patch|notes)…$/', $text);
    }
}
