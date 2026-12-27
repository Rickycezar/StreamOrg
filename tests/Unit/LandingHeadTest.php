<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;

/** The public pages' <head> names the page's own address, never a folder of the server. */
final class LandingHeadTest extends TestCase
{
    public function testTheAddressIsThePagesOwn(): void
    {
        $head = View::partial('partials/landing_head', [
            'title' => 'T', 'description' => 'D', 'path' => '/battle-draw', 'asset' => static fn (string $p): string => $p,
        ]);

        self::assertMatchesRegularExpression('#property="og:url" content="[^"]*/battle-draw"#', $head);
        self::assertStringNotContainsString(dirname(__DIR__, 2), $head);
        self::assertStringNotContainsString('.php', $head);
    }
}
