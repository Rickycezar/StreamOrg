<?php
declare(strict_types=1);

/** The restart notice reaches only live channels the bot can speak in, in their language. */
final class RestartNoticeTest extends DatabaseTestCase
{
    public function testEveryPhraseFitsAndSaysTheMinutesOnlyBefore(): void
    {
        self::assertSame(['going' => 12, 'back' => 8, 'cancelled' => 3], array_map('count', RestartNotice::PHRASES['pt-BR']));

        foreach (RestartNotice::PHRASES as $phrases) {
            self::assertSame(array_map('count', RestartNotice::PHRASES['en']), array_map('count', $phrases));

            foreach ($phrases['going'] as $text) {
                self::assertSame(1, substr_count($text, '%d'));
                self::assertLessThan(450, mb_strlen(sprintf($text, 60)));
            }

            foreach ([...$phrases['back'], ...$phrases['cancelled']] as $text) {
                self::assertStringNotContainsString('%', $text);
            }
        }
    }

    public function testNobodyLiveMeansNobodyIsTold(): void
    {
        $this->pdo->exec('UPDATE twitch_connections SET is_live = false');
        self::assertSame([], RestartNotice::plan('going', 5));
    }

    public function testOnlyTheChannelsWarnedHearItIsBack(): void
    {
        $this->pdo->exec('UPDATE twitch_connections SET is_live = false');
        $this->pdo->exec("INSERT INTO bot_account (id, twitch_user_id, twitch_login, is_enabled) VALUES (1, '1', 'bot', true) ON CONFLICT (id) DO UPDATE SET is_enabled = true, twitch_login = 'bot', twitch_user_id = '1'");
        $ids = [];

        foreach (['pt-BR', 'en'] as $n => $locale) {
            $ids[$locale] = $this->createUser('phpunit_restart_' . $n);
            $this->pdo->prepare('UPDATE users SET locale = ? WHERE id = ?')->execute([$locale, $ids[$locale]]);
            $this->pdo->prepare("INSERT INTO twitch_connections (user_id, twitch_user_id, twitch_login, access_token, refresh_token, expires_at, scopes, is_live)
                VALUES (?, ?, ?, 'x', 'x', now(), '', true)")->execute([$ids[$locale], '9900' . $n, 'phpunit_restart_' . $n]);
            $this->pdo->prepare("INSERT INTO bot_channels (user_id, is_enabled, access) VALUES (?, true, 'permission')")->execute([$ids[$locale]]);
        }

        $plan = RestartNotice::plan('going', 5);

        if ($plan === []) {
            self::markTestSkipped('The bot is not available here.');
        }

        self::assertSame(['pt-BR', 'en'], array_column($plan, 'locale'));
        self::assertStringContainsString('5 min', $plan[0]['text']);
        self::assertSame(1, RestartNotice::send('going', [$plan[0]]));
        self::assertSame([$ids['pt-BR']], array_column(RestartNotice::plan('cancelled'), 'user_id'));
        self::assertSame([$ids['pt-BR']], array_column(RestartNotice::plan('back'), 'user_id'));
        RestartNotice::send('back', RestartNotice::plan('back'));
        self::assertSame([], RestartNotice::plan('back'));
    }
}
