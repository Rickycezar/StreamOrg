<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;

/**
 * The catalogue's bulk upkeep decides from Steam's store items alone which
 * games need a full fetch or a download: releases read like the store page,
 * artwork addresses built from the listed files, and only real changes due.
 */
final class GameUpkeepTest extends TestCase
{
    private const FORMAT = 'steam/apps/42/${FILENAME}?t=1792493592';

    public function testStoreReleasesReadWithTheirPrecision(): void
    {
        self::assertSame(['date' => '2012-08-21', 'precision' => 'day'], SteamProvider::glanceRelease(['steam_release_date' => 1345568400]));
        self::assertSame(['date' => '2027-05-01', 'precision' => 'month'], SteamProvider::glanceRelease(['steam_release_date' => 1811746800, 'is_coming_soon' => true, 'coming_soon_display' => 'date_month']));
        self::assertSame(['date' => '2027-01-01', 'precision' => 'year'], SteamProvider::glanceRelease(['steam_release_date' => 1830240000, 'is_coming_soon' => true, 'coming_soon_display' => 'date_year']));
        self::assertSame(['date' => null, 'precision' => 'unknown'], SteamProvider::glanceRelease(['is_coming_soon' => true, 'coming_soon_display' => 'text_tba']));
        self::assertSame(['date' => null, 'precision' => 'unknown'], SteamProvider::glanceRelease([]));
    }

    public function testArtworkAddressesComeFromTheListedFiles(): void
    {
        $hashed = SteamProvider::assetImages([
            'asset_url_format'   => self::FORMAT,
            'header'             => 'aa11/header.jpg',
            'small_capsule'      => 'bb22/capsule_231x87.jpg',
            'library_capsule_2x' => 'cc33/library_capsule_2x.jpg',
            'library_hero'       => 'dd44/library_hero.jpg',
        ]);

        self::assertSame('https://shared.akamai.steamstatic.com/store_item_assets/steam/apps/42/cc33/library_capsule_2x.jpg?t=1792493592', $hashed['portrait']);
        self::assertSame(['header', 'capsule', 'portrait', 'hero'], array_keys($hashed), 'No logo path is known for the newer layout.');

        $flat = SteamProvider::assetImages(['asset_url_format' => self::FORMAT, 'header' => 'header.jpg', 'library_hero' => 'library_hero.jpg']);

        self::assertStringEndsWith('/apps/42/logo.png?t=1792493592', $flat['logo']);
        self::assertSame([], SteamProvider::assetImages([]));
    }

    public function testOnlyArtworkAtAnotherPathOrMissingIsDownloaded(): void
    {
        $base = 'https://shared.akamai.steamstatic.com/store_item_assets/steam/apps/42/';
        $stored = ['header' => $base . 'aa11/header.jpg?t=1', 'capsule' => $base . 'bb22/capsule.jpg?t=1', 'portrait' => null];
        $now = [
            'header'   => $base . 'aa11/header.jpg?t=2',
            'capsule'  => $base . 'ee55/capsule.jpg?t=2',
            'portrait' => $base . 'cc33/library_capsule_2x.jpg?t=2',
            'hero'     => $base . 'dd44/library_hero.jpg?t=2',
        ];

        self::assertSame(['capsule', 'portrait', 'hero'], array_keys(GameUpkeep::changedImages($stored, $now)),
            'A moved stamp alone is the same image; a new folder, a missing file or a new kind is downloaded.');
    }

    public function testAReleaseChangesOnlyWhenItReallyMoved(): void
    {
        self::assertFalse(GameUpkeep::releaseChanged(null, 'unknown', ['date' => null, 'precision' => 'unknown']));
        self::assertFalse(GameUpkeep::releaseChanged('2027-01-01', 'year', ['date' => '2027-01-01', 'precision' => 'year']));
        self::assertFalse(GameUpkeep::releaseChanged('2027-05-01', 'month', ['date' => '2027-05-01', 'precision' => 'month']));
        self::assertFalse(GameUpkeep::releaseChanged('2027-04-22', 'day', ['date' => '2027-04-21', 'precision' => 'day']), 'A day apart is a time zone, not a new date.');
        self::assertFalse(GameUpkeep::releaseChanged('2027-04-22', 'day', ['date' => '2027-04-01', 'precision' => 'month']), 'An exact day is kept over a vaguer one.');
        self::assertTrue(GameUpkeep::releaseChanged('2027-01-01', 'year', ['date' => '2027-04-22', 'precision' => 'day']));
        self::assertTrue(GameUpkeep::releaseChanged(null, 'unknown', ['date' => '2027-01-01', 'precision' => 'year']));
        self::assertTrue(GameUpkeep::releaseChanged('2026-01-01', 'year', ['date' => '2027-01-01', 'precision' => 'year']));
        self::assertTrue(GameUpkeep::releaseChanged('2027-04-22', 'day', ['date' => '2027-06-10', 'precision' => 'day']));
    }

    public function testAnUnknownActionIsRefused(): void
    {
        $this->expectException(UserError::class);
        GameUpkeep::step($this->createStub(PDO::class), 'everything', true);
    }
}
