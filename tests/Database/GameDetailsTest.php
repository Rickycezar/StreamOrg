<?php
declare(strict_types=1);

/** The details of a content's games, as the home panel shows them to present them on stream. */
final class GameDetailsTest extends DatabaseTestCase
{
    public function testAnImdbTitleHasItsSynopsisAndTheLinkedCompaniesFillIn(): void
    {
        $user  = $this->createUser('phpunit_details_' . bin2hex(random_bytes(3)));
        $other = $this->createUser('phpunit_other_' . bin2hex(random_bytes(3)));
        $tag   = bin2hex(random_bytes(3));
        $dev   = (int) $this->pdo->query("INSERT INTO developers (name, slug) VALUES ('PHPUnit Studio {$tag}', 'phpunit-studio-{$tag}') RETURNING id")->fetchColumn();
        $game  = (int) $this->pdo->query(
            "INSERT INTO games (title, slug, developer_id, description, source_provider, source_ref, publishers)
             VALUES ('A Film', 'phpunit-film-" . bin2hex(random_bytes(4)) . "', {$dev}, 'A plot.', 'omdb', 'tt" . random_int(1000000, 9999999) . "', '{\"Pub, One\",\"Pub Two\"}')
             RETURNING id"
        )->fetchColumn();
        $content = (int) $this->pdo->query(
            "INSERT INTO streams (user_id, streaming_platform_id, title, status)
             VALUES ({$user}, (SELECT id FROM streaming_platforms WHERE code = 'twitch'), 'Watching', 'planned') RETURNING id"
        )->fetchColumn();
        $this->pdo->exec("INSERT INTO stream_games (stream_id, game_id, play_order) VALUES ({$content}, {$game}, 1)");

        $games = GameDetails::forContent($user, $content);

        self::assertNull(GameDetails::forContent($other, $content), 'only the content\'s owner sees it');
        self::assertCount(1, $games);
        self::assertSame('A plot.', $games[0]['synopsis']);
        self::assertFalse($games[0]['steam'], 'no price and no news for a non-Steam title');
        self::assertNull($games[0]['news']);
        self::assertStringStartsWith('PHPUnit Studio', $games[0]['developers'][0], 'the linked developer when the list is empty');
        self::assertSame(['Pub, One', 'Pub Two'], $games[0]['publishers']);

        $this->expectException(UserError::class);
        GameDetails::price($game);
    }
}
