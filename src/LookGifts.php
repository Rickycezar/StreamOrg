<?php
declare(strict_types=1);

/**
 * Giving game looks beyond one viewer at a time, for administrators: to
 * everybody who fits some criteria at this moment (streamers, viewers
 * with a confirmed e-mail, viewers whose public page is on, subscribers
 * of a channel), and as prize links for a Twitch login, the way a key is
 * given (a single-use code put as a key in an account's vault and given
 * from there, so it shows in the winner's prizes).
 */
final class LookGifts
{
    public const CRITERIA = ['streamer', 'email', 'public', 'subscriber'];

    /**
     * The viewers who fit the criteria now: all of them ($match "all") or
     * any ($match "any"). Choosing streamers first makes the viewer side of
     * every streamer connected to Twitch, so none is left out.
     *
     * @param list<string> $criteria some of CRITERIA
     * @param ?string $channel the streamer (username or Twitch login) whose subscribers count
     * @return list<int> viewer ids
     * @throws UserError when nothing is chosen, or the channel cannot tell its subscribers
     */
    public static function audience(array $criteria, string $match, ?string $channel): array
    {
        $criteria = array_values(array_intersect(self::CRITERIA, $criteria));

        if ($criteria === []) {
            throw new UserError(__('ui.cosmetics.error_no_criteria'));
        }

        $pdo        = Database::connection();
        $conditions = [];
        $params     = [];

        if (in_array('streamer', $criteria, true)) {
            foreach ($pdo->query('SELECT c.user_id FROM twitch_connections c JOIN users u ON u.id = c.user_id AND u.is_active
                                   WHERE NOT EXISTS (SELECT 1 FROM viewers v WHERE v.user_id = c.user_id)')->fetchAll(PDO::FETCH_COLUMN) as $userId) {
                Viewers::forCreator((int) $userId);
            }

            $conditions[] = 'EXISTS (SELECT 1 FROM users u WHERE u.id = v.user_id AND u.is_active)';
        }

        if (in_array('email', $criteria, true)) {
            $conditions[] = 'v.email_verified_at IS NOT NULL';
        }

        if (in_array('public', $criteria, true)) {
            $conditions[] = 'v.public_profile';
        }

        if (in_array('subscriber', $criteria, true)) {
            $stmt = $pdo->prepare('SELECT u.id FROM users u LEFT JOIN twitch_connections c ON c.user_id = u.id
                                    WHERE u.is_active AND (lower(u.username) = lower(?) OR lower(c.twitch_login) = lower(?)) LIMIT 1');
            $stmt->execute([ltrim(trim((string) $channel), '@'), ltrim(trim((string) $channel), '@')]);
            $owner = $stmt->fetchColumn();

            if ($owner === false) {
                throw new UserError(__('ui.cosmetics.error_channel'));
            }

            $ids = TwitchUser::subscriberIds((int) $owner);

            if ($ids === null) {
                throw new UserError(sprintf(__('ui.cosmetics.error_channel_scope'), trim((string) $channel)));
            }

            $conditions[] = 'v.twitch_user_id = ANY(CAST(? AS text[]))';
            $params[]     = '{' . implode(',', array_map(static fn (string $id): string => '"' . preg_replace('/\D/', '', $id) . '"', $ids)) . '}';
        }

        $stmt = $pdo->prepare('SELECT v.id FROM viewers v WHERE ' . implode($match === 'any' ? ' OR ' : ' AND ', array_map(static fn (string $c): string => '(' . $c . ')', $conditions)) . ' ORDER BY v.id');
        $stmt->execute($params);

        return array_map('intval', $stmt->fetchAll(PDO::FETCH_COLUMN));
    }

    /** How the criteria read in the history ("streamer + email", "subscriber of x"). */
    public static function describe(array $criteria, string $match, ?string $channel): string
    {
        $parts = array_map(static fn (string $c): string => $c === 'subscriber' ? 'subscriber:' . trim((string) $channel) : $c, array_values(array_intersect(self::CRITERIA, $criteria)));

        return implode($match === 'any' ? ' | ' : ' + ', $parts);
    }

    /**
     * Gives looks to everybody who fits the criteria now. With $releaseAt
     * they are theirs only from that moment: nothing runs then, the looks
     * just start counting as owned (see Cosmetics::ownedBy).
     *
     * @param list<string> $items "kind:id" looks of $game
     * @return array{people: int, given: int} how many fit, and how many looks were new to someone
     * @throws UserError
     */
    public static function giveToMany(string $game, array $items, array $criteria, string $match, ?string $channel, int $adminId, ?DateTimeImmutable $releaseAt = null): array
    {
        $looks = self::looksOf($game, $items);
        $ids   = self::audience($criteria, $match, $channel);
        $note  = self::describe($criteria, $match, $channel);
        $at    = $releaseAt?->format(DATE_ATOM);

        if ($releaseAt !== null) {
            $note = sprintf(__('ui.cosmetics.release_note'), fmt_datetime($at)) . ' · ' . $note;
        }

        $given = Database::transaction(static function () use ($ids, $looks, $game, $adminId, $note, $at): int {
            $given = 0;

            foreach ($ids as $viewerId) {
                foreach ($looks as [$kind, $id]) {
                    $given += Cosmetics::grant($viewerId, $game, $kind, $id, 'admin', null, $adminId, true, $note, $at) ? 1 : 0;
                }
            }

            return $given;
        });

        return ['people' => count($ids), 'given' => $given];
    }

    /**
     * Prize links for one Twitch login, one per look: each look becomes a
     * single-use code kept as a key in $account's vault, given straight to
     * the login from there (it shows in their prizes, with its link).
     *
     * @param list<string> $items "kind:id" looks of $game
     * @return list<array{item: string, link: string}>
     * @throws UserError
     */
    public static function prizeLinks(string $game, array $items, string $login, int $claimDays, ?string $expiresAt, string $note, int $adminId, string $account): array
    {
        $looks = self::looksOf($game, $items);
        $stmt  = Database::connection()->prepare('SELECT id, locale FROM users WHERE username = ? AND is_active');
        $stmt->execute([trim($account)]);
        $owner = $stmt->fetch();

        if ($owner === false) {
            throw new UserError(__('ui.cosmetics.error_account'));
        }

        return Database::transaction(static function () use ($looks, $game, $login, $claimDays, $expiresAt, $note, $adminId, $account, $owner): array {
            $links = [];

            foreach ($looks as [$kind, $id]) {
                $keyId = Cosmetics::deliverCodes($game, [$kind . ':' . $id], 1, $expiresAt, $note, $adminId, $account)[0];
                $gift  = Giveaways::giveDirect((int) $owner['id'], $keyId, $login, null, $claimDays);
                $code  = Database::connection()->prepare('SELECT cosmetic_code_id FROM game_keys WHERE id = ?');
                $code->execute([$keyId]);
                $who   = Database::connection()->prepare('SELECT id FROM viewers WHERE lower(twitch_login) = lower(?) ORDER BY last_login_at DESC NULLS LAST LIMIT 1');
                $who->execute([$gift['login']]);

                Cosmetics::log(['viewer_id' => ($who->fetchColumn() ?: null), 'twitch_login' => $gift['login'], 'game' => $game, 'kind' => $kind, 'item_id' => $id,
                    'action' => 'prize', 'code_id' => (int) $code->fetchColumn() ?: null, 'by_user' => $adminId, 'note' => 'winner:' . $gift['winner_id']]);

                $links[] = ['item' => $kind . ':' . $id, 'link' => Giveaways::claimUrl($gift['token'], (string) ($owner['locale'] ?? ''))];
            }

            return $links;
        });
    }

    /**
     * @return list<array{0: string, 1: string}> the looks asked for, each as [kind, id]
     * @throws UserError when none is a look of the game
     */
    private static function looksOf(string $game, array $items): array
    {
        $all   = Cosmetics::looks($game);
        $looks = [];

        foreach (array_unique(array_map('strval', $items)) as $item) {
            [$kind, $id] = array_pad(explode(':', $item, 2), 2, '');

            if (!isset($all[$kind][$id])) {
                throw new UserError(__('ui.cosmetics.error_no_items'));
            }

            $looks[] = [$kind, $id];
        }

        if ($looks === []) {
            throw new UserError(__('ui.cosmetics.error_no_items'));
        }

        return $looks;
    }
}
