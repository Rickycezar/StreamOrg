<?php
declare(strict_types=1);

/** Planned content following the Twitch channel: online, category changes, offline. */
final class LiveTrackerTest extends DatabaseTestCase
{
    private int $user;
    private DateTimeImmutable $today;

    protected function setUp(): void
    {
        parent::setUp();
        LiveTracker::discard();

        $this->user = $this->createUser('phpunit_live');
        $this->pdo->prepare("UPDATE users SET timezone = 'America/Sao_Paulo' WHERE id = ?")->execute([$this->user]);
        $this->pdo->prepare(
            "INSERT INTO twitch_connections (user_id, twitch_user_id, twitch_login, access_token, refresh_token, expires_at, scopes)
             VALUES (?, 'tw-1', 'phpunit', 'x', 'x', now(), '')"
        )->execute([$this->user]);

        $this->today = new DateTimeImmutable('today', new DateTimeZone('America/Sao_Paulo'));
    }

    private function game(string $title, ?string $categoryId = null): int
    {
        $stmt = $this->pdo->prepare('INSERT INTO games (title, slug, twitch_category_id, twitch_category_source) VALUES (?, ?, ?, ?) RETURNING id');
        $stmt->execute([$title, 'phpunit-' . bin2hex(random_bytes(4)), $categoryId ?? LiveTracker::JUST_CHATTING, $categoryId === null ? TwitchCategories::DEFAULT_SOURCE : 'twitch']);

        return (int) $stmt->fetchColumn();
    }

    private function content(string $title, string $status, ?string $at, array $games = []): int
    {
        $stmt = $this->pdo->prepare(
            "INSERT INTO streams (user_id, streaming_platform_id, title, status, scheduled_start)
             VALUES (?, (SELECT id FROM streaming_platforms WHERE code = 'twitch'), ?, ?, ?) RETURNING id"
        );
        $stmt->execute([$this->user, $title, $status, $at === null ? null : $this->today->modify($at)->format(DATE_ATOM)]);
        $id = (int) $stmt->fetchColumn();

        foreach ($games as $order => $game) {
            $this->pdo->prepare('INSERT INTO stream_games (stream_id, game_id, play_order) VALUES (?, ?, ?)')
                ->execute([$id, $game, $order + 1]);
        }

        return $id;
    }

    private function stateOf(int $id): array
    {
        return $this->pdo->query("SELECT status, scheduled_start IS NOT NULL AS dated, actual_start IS NOT NULL AS started,
                                         ended_at IS NOT NULL AS ended FROM streams WHERE id = {$id}")->fetch();
    }

    private function at(string $time): DateTimeImmutable
    {
        return $this->today->modify($time);
    }

    public function testCategoryChangeFinishesLiveAndStartsTheMatchingPlan(): void
    {
        $hades  = $this->game('Hades', '111');
        $knight = $this->game('Hollow Knight: Silksong');
        $first  = $this->content('Hades run', 'planned', '+20 hours', [$hades]);
        $second = $this->content('Silksong', 'planned', '+22 hours', [$knight]);

        LiveTracker::online($this->user, $this->at('+19 hours 55 minutes'), '111', 'Hades');
        self::assertSame('live', $this->stateOf($first)['status']);

        LiveTracker::categoryChanged($this->user, '222', 'Hollow Knight Silksong', $this->at('+21 hours 50 minutes'));

        self::assertSame(['status' => 'done', 'dated' => true, 'started' => true, 'ended' => true], $this->stateOf($first));
        self::assertSame('live', $this->stateOf($second)['status']);
        self::assertSame('222', $this->pdo->query("SELECT category_id FROM user_twitch_categories WHERE game_id = {$knight}")->fetchColumn());
    }

    public function testStartedContentWaitsForTheCommitAndIsNotSentTwice(): void
    {
        $hades = $this->game('Hades', '111');
        $run   = $this->content('Hades run', 'planned', '+20 hours', [$hades]);
        $this->pdo->prepare('UPDATE streams SET twitch_pushed_at = now() WHERE id = ?')->execute([$run]);

        LiveTracker::online($this->user, $this->at('+19 hours 55 minutes'), '111', 'Hades');
        self::assertTrue(LiveTracker::hasPending());

        LiveTracker::afterCommit();
        self::assertFalse(LiveTracker::hasPending());
        self::assertSame(0, (int) $this->pdo->query("SELECT count(*) FROM twitch_live_log WHERE stream_id = {$run} AND kind IN ('sent', 'send_failed')")->fetchColumn());
    }

    public function testARolledBackEventLeavesNothingToDo(): void
    {
        $hades = $this->game('Hades', '111');
        $this->content('Hades run', 'planned', '+20 hours', [$hades]);

        LiveTracker::online($this->user, $this->at('+19 hours 55 minutes'), '111', 'Hades');
        LiveTracker::discard();

        self::assertFalse(LiveTracker::hasPending());
    }

    public function testNoMatchMeansChattingUntilTheNextChange(): void
    {
        $hades  = $this->game('Hades', '111');
        $knight = $this->game('Hollow Knight', '333');
        $first  = $this->content('Hades run', 'live', '+20 hours', [$hades]);
        $second = $this->content('Knight', 'planned', '+22 hours', [$knight]);
        $this->pdo->prepare("UPDATE twitch_connections SET is_live = true, live_since = ?, category_id = '111' WHERE user_id = ?")
            ->execute([$this->at('+20 hours')->format(DATE_ATOM), $this->user]);

        LiveTracker::categoryChanged($this->user, LiveTracker::JUST_CHATTING, 'Just Chatting', $this->at('+21 hours'));

        self::assertSame('done', $this->stateOf($first)['status']);
        self::assertSame('planned', $this->stateOf($second)['status']);
        self::assertSame('chatting', $this->pdo->query("SELECT kind FROM twitch_live_log WHERE user_id = {$this->user} ORDER BY id DESC LIMIT 1")->fetchColumn());

        LiveTracker::categoryChanged($this->user, '333', 'Hollow Knight', $this->at('+21 hours 30 minutes'));
        self::assertSame('live', $this->stateOf($second)['status']);
    }

    public function testMultiGameContentStaysLiveAcrossItsGames(): void
    {
        $a = $this->game('Game A', '1');
        $b = $this->game('Game B', '2');
        $id = $this->content('Double feature', 'live', '+20 hours', [$a, $b]);
        $this->pdo->prepare("UPDATE twitch_connections SET is_live = true, live_since = now(), category_id = '1' WHERE user_id = ?")
            ->execute([$this->user]);

        LiveTracker::categoryChanged($this->user, '2', 'Game B', $this->at('+21 hours'));

        self::assertSame('live', $this->stateOf($id)['status']);
    }

    public function testTitleOnlyUpdateChangesNothing(): void
    {
        $a  = $this->game('Game A', '1');
        $id = $this->content('A', 'live', '+20 hours', [$a]);
        $this->pdo->prepare("UPDATE twitch_connections SET is_live = true, live_since = now(), category_id = '9' WHERE user_id = ?")
            ->execute([$this->user]);

        LiveTracker::categoryChanged($this->user, '9', 'Unrelated', $this->at('+21 hours'));

        self::assertSame('live', $this->stateOf($id)['status']);
    }

    public function testChangesWhileOfflineOnlyRememberTheCategory(): void
    {
        $a  = $this->game('Game A', '1');
        $id = $this->content('A', 'planned', '+20 hours', [$a]);

        LiveTracker::categoryChanged($this->user, '1', 'Game A', $this->at('+19 hours'));

        self::assertSame('planned', $this->stateOf($id)['status']);
        self::assertSame('1', $this->pdo->query("SELECT category_id FROM twitch_connections WHERE user_id = {$this->user}")->fetchColumn());
    }

    public function testChattingContentMatchesJustChatting(): void
    {
        $id = $this->content('Chat with viewers', 'planned', '+20 hours');

        LiveTracker::online($this->user, $this->at('+20 hours'), LiveTracker::JUST_CHATTING, 'Just Chatting');

        self::assertSame('live', $this->stateOf($id)['status']);
    }

    public function testContentCategoryMatchesBeforeGames(): void
    {
        $marbles = $this->content('Marbles night', 'planned', '+20 hours');
        $this->pdo->prepare("UPDATE streams SET category_id = '509511', category_name = 'Marbles On Stream' WHERE id = ?")->execute([$marbles]);
        $chat = $this->content('Plain chat', 'planned', '+19 hours');

        LiveTracker::online($this->user, $this->at('+20 hours'), '509511', 'Marbles On Stream');

        self::assertSame('live', $this->stateOf($marbles)['status']);
        self::assertSame('planned', $this->stateOf($chat)['status']);
    }

    public function testOfflineFinishesLiveAndReturnsMissedPlansToTheBacklog(): void
    {
        $a = $this->game('Game A', '1');
        $live      = $this->content('Live one', 'live', '+20 hours', [$a]);
        $missed    = $this->content('Missed', 'planned', '+21 hours');
        $later     = $this->content('Second stream', 'planned', '+23 hours 30 minutes');
        $yesterday = $this->content('Old plan', 'planned', '-4 hours');
        $this->pdo->prepare('UPDATE twitch_connections SET is_live = true, live_since = ? WHERE user_id = ?')
            ->execute([$this->at('+20 hours')->format(DATE_ATOM), $this->user]);

        LiveTracker::offline($this->user, $this->at('+22 hours'));

        self::assertSame('done', $this->stateOf($live)['status']);
        self::assertSame(['status' => 'planned', 'dated' => false, 'started' => false, 'ended' => false], $this->stateOf($missed));
        self::assertTrue($this->stateOf($later)['dated']);
        self::assertTrue($this->stateOf($yesterday)['dated']);
        self::assertFalse((bool) $this->pdo->query("SELECT is_live FROM twitch_connections WHERE user_id = {$this->user}")->fetchColumn());
    }

    public function testStreamPastMidnightStillFindsTheEveningPlans(): void
    {
        $missed = $this->content('Late plan', 'planned', '+23 hours');
        $this->pdo->prepare('UPDATE twitch_connections SET is_live = true, live_since = ? WHERE user_id = ?')
            ->execute([$this->at('+22 hours')->format(DATE_ATOM), $this->user]);

        LiveTracker::offline($this->user, $this->at('+25 hours'));

        self::assertFalse($this->stateOf($missed)['dated']);
    }

    public function testAGameTwitchDoesNotListDoesNotStartOnJustChatting(): void
    {
        $unlisted = $this->game('Anomaly Inspector Simulator');
        $planned  = $this->content('Procurando anomalias', 'planned', '+19 hours', [$unlisted]);
        $chatting = $this->content('Papo', 'planned', '+22 hours');

        LiveTracker::online($this->user, $this->at('+16 hours 52 minutes'), '1044459512', 'Veillombre');
        LiveTracker::categoryChanged($this->user, LiveTracker::JUST_CHATTING, 'Just Chatting', $this->at('+18 hours 58 minutes'));

        self::assertSame('planned', $this->stateOf($planned)['status'], 'The Just Chatting stand-in is not the game\'s category.');
        self::assertSame('live', $this->stateOf($chatting)['status'], 'Content without games still starts on Just Chatting.');

        LiveTracker::categoryChanged($this->user, '777', 'Anomaly Inspector Simulator', $this->at('+19 hours 05 minutes'));
        self::assertSame('live', $this->stateOf($planned)['status'], 'It starts on its own title.');
    }

    private function stream(string $from, string $to, ?string $title = null): int
    {
        $this->pdo->exec("SET LOCAL streamorg.settle = 'off'");
        $stmt = $this->pdo->prepare('INSERT INTO planned_streams (user_id, starts_at, ends_at, title, pin_message) VALUES (?, ?, ?, ?, ?) RETURNING id');
        $stmt->execute([$this->user, $this->at($from)->format(DATE_ATOM), $this->at($to)->format(DATE_ATOM), $title, 'Welcome!']);

        return (int) $stmt->fetchColumn();
    }

    public function testContentOfTheStreamOnAirStartsBeforeANearerOne(): void
    {
        $this->stream('+18 hours', '+22 hours');
        $this->stream('+22 hours', '+23 hours');
        $hades = $this->game('Hades', '111');
        $inside = $this->content('Hades now', 'planned', '+18 hours', [$hades]);
        $nearer = $this->content('Hades later', 'planned', '+22 hours 10 minutes', [$hades]);

        LiveTracker::online($this->user, $this->at('+21 hours 30 minutes'), '111', 'Hades');

        self::assertSame('live', $this->stateOf($inside)['status']);
        self::assertSame('planned', $this->stateOf($nearer)['status']);
    }

    public function testTheStreamOnAirHoldsForAnEarlyStartAndALateEnd(): void
    {
        $first  = $this->stream('+18 hours', '+20 hours');
        $second = $this->stream('+23 hours', '+24 hours');
        $onAir  = fn (string $at, string $since): ?int => PlannedStreams::onAir($this->user, $this->at($at), $this->at($since))['id'] ?? null;

        self::assertSame($first, $onAir('+17 hours 45 minutes', '+17 hours 45 minutes'));
        self::assertSame($first, $onAir('+20 hours 40 minutes', '+18 hours'), 'The live runs late.');
        self::assertNull($onAir('+21 hours', '+20 hours 50 minutes'), 'A new live after the stream was over.');
        self::assertSame($second, $onAir('+23 hours 5 minutes', '+18 hours'));
    }

    public function testAContentEndedByItsCategoryHandsTheChannelBackAfterTheCommit(): void
    {
        $this->stream('+18 hours', '+23 hours', 'Friday');
        $hades = $this->game('Hades', '111');
        $run   = $this->content('Hades run', 'live', '+20 hours', [$hades]);
        $this->pdo->prepare("UPDATE twitch_connections SET is_live = true, live_since = ?, category_id = '111' WHERE user_id = ?")
            ->execute([$this->at('+18 hours')->format(DATE_ATOM), $this->user]);

        LiveTracker::categoryChanged($this->user, LiveTracker::JUST_CHATTING, 'Just Chatting', $this->at('+21 hours'));

        self::assertSame('done', $this->stateOf($run)['status']);
        self::assertTrue(LiveTracker::hasPending());
    }

    public function testRaidsCompareForAsLongAsTheyAreKept(): void
    {
        self::assertTrue(ChannelStats::comparable('raids', 90));
        self::assertTrue(ChannelStats::comparable('raiders', 90));
        self::assertFalse(ChannelStats::comparable('follows', 90));
        self::assertFalse(ChannelStats::comparable('raids', 365));
    }
}
