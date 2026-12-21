<?php
declare(strict_types=1);

/**
 * Custom prizes: a streamer's own giveaway prizes, beside game keys and
 * StreamOrg looks in the vault ("Custom prizes" tab). Each has a name, a
 * description, a picture (an uploaded image or one of ICONS) and a kind:
 *
 * - reveal: a secret text (a gift-card code, a link) the winner sees once
 *   they claim it;
 * - instructions: how the winner gets the prize;
 * - answer: a question; the winner's answer goes to the streamer.
 *
 * The text (payload) is encrypted with the owner's vault, like a key code,
 * so a private vault must be open to write it, and giveaways seal and
 * claim it as they do a key (see Giveaways). Templates (is_template) keep
 * a prize's look to make it again; a template of a secret keeps no text,
 * since a code is used once. A prize is in at most one giveaway at a time
 * (giveaway_prizes.custom_prize_id); out of an unfinished giveaway, it is
 * back in the vault.
 */
final class CustomPrizes
{
    public const KINDS = ['reveal', 'instructions', 'answer'];

    /** The pictures a prize can have instead of an image (Icons names). */
    public const ICONS = [
        'gift', 'dollar', 'credit-card', 'star', 'bell', 'mail', 'shirt', 'trophy', 'crown', 'ticket', 'gamepad',
        'headphones', 'coffee', 'message', 'megaphone', 'video', 'palette', 'sticker', 'package', 'calendar', 'heart',
        'key', 'music', 'book',
    ];

    public const TITLE_MAX       = 80;
    public const DESCRIPTION_MAX = 500;
    public const PAYLOAD_MAX     = 2000;

    /** One prize (or template) of this user, or null. */
    public static function find(int $userId, int $id): ?array
    {
        $stmt = Database::connection()->prepare('SELECT * FROM custom_prizes WHERE id = ? AND user_id = ?');
        $stmt->execute([$id, $userId]);

        return $stmt->fetch() ?: null;
    }

    /**
     * The user's custom prizes (not templates), newest first, each with
     * where it stands: available, in a giveaway (its name, and the winner
     * when one is set) or given (to whom, when, and whether they answered).
     *
     * @return list<array<string, mixed>>
     */
    public static function forUser(int $userId): array
    {
        $stmt = Database::connection()->prepare(
            "SELECT c.id, c.title, c.description, c.kind, c.icon, c.image_path, c.image_updated_at, c.given_at, c.created_at,
                    p.id AS prize_id, p.claimed_at, p.answered_at, gw.id AS giveaway_id, gw.title AS giveaway_title, gw.is_direct,
                    coalesce(nullif(w.display_name, ''), w.twitch_login) AS winner_name, w.twitch_login AS winner_login
               FROM custom_prizes c
          LEFT JOIN LATERAL (
                    SELECT p.* FROM giveaway_prizes p WHERE p.custom_prize_id = c.id ORDER BY p.id DESC LIMIT 1
                    ) p ON true
          LEFT JOIN giveaways gw ON gw.id = p.giveaway_id
          LEFT JOIN giveaway_winners w ON w.id = p.winner_id AND w.cancelled_at IS NULL
              WHERE c.user_id = ? AND NOT c.is_template
           ORDER BY c.given_at IS NOT NULL, c.created_at DESC, c.id DESC"
        );
        $stmt->execute([$userId]);

        return array_map(static fn (array $row): array => ['state' => self::stateOf($row)] + $row, $stmt->fetchAll());
    }

    /** @return list<array<string, mixed>> the user's templates, by name */
    public static function templates(int $userId): array
    {
        $stmt = Database::connection()->prepare(
            'SELECT id, title, description, kind, icon, image_path, image_updated_at, payload FROM custom_prizes
              WHERE user_id = ? AND is_template ORDER BY lower(title), id'
        );
        $stmt->execute([$userId]);

        return $stmt->fetchAll();
    }

    /** How many custom prizes (templates aside) the user has. */
    public static function count(int $userId): int
    {
        $stmt = Database::connection()->prepare('SELECT count(*) FROM custom_prizes WHERE user_id = ? AND NOT is_template');
        $stmt->execute([$userId]);

        return (int) $stmt->fetchColumn();
    }

    /**
     * Custom prizes that can go into a giveaway: not given and not in a
     * giveaway already.
     *
     * @return list<array<string, mixed>>
     */
    public static function available(int $userId): array
    {
        $stmt = Database::connection()->prepare(
            'SELECT c.id, c.title, c.kind, c.icon, c.image_path, c.image_updated_at FROM custom_prizes c
              WHERE c.user_id = ? AND NOT c.is_template AND c.given_at IS NULL
                AND NOT EXISTS (SELECT 1 FROM giveaway_prizes p WHERE p.custom_prize_id = c.id)
           ORDER BY lower(c.title), c.id'
        );
        $stmt->execute([$userId]);

        return $stmt->fetchAll();
    }

    /** available, in_giveaway, waiting (a winner set, not claimed) or given. */
    public static function stateOf(array $row): string
    {
        return match (true) {
            $row['given_at'] !== null || $row['claimed_at'] !== null => 'given',
            $row['prize_id'] === null                                => 'available',
            $row['winner_login'] !== null                            => 'waiting',
            default                                                  => 'in_giveaway',
        };
    }

    /**
     * Creates or updates a prize or template from the form. A blank text
     * keeps the stored one when editing; a template of a secret keeps none.
     * With $keepTemplate, a template with the same look (and text, unless a
     * secret) is saved too. An uploaded image replaces the picture; else the
     * icon chosen is used, or, for a new prize started from a template
     * ($data['from']) with no icon chosen, a copy of the template's image.
     *
     * @param array{id?:int|null, title:string, description:string, kind:string, icon:string, payload:string, template:bool, from?:int} $data
     * @return int the prize's (or template's) id
     * @throws UserError when something is missing or wrong
     * @throws VaultLocked when the text must be written and the private vault is locked
     */
    public static function save(int $userId, array $data, ?string $image = null, bool $keepTemplate = false): int
    {
        $id       = isset($data['id']) && (int) $data['id'] > 0 ? (int) $data['id'] : null;
        $current  = $id === null ? null : self::find($userId, $id);
        $template = $current !== null ? (bool) $current['is_template'] : $data['template'];
        $title    = self::clean($data['title'], self::TITLE_MAX);
        $about    = self::clean($data['description'], self::DESCRIPTION_MAX, true);
        $kind     = in_array($data['kind'], self::KINDS, true) ? $data['kind'] : null;
        $icon     = in_array($data['icon'], self::ICONS, true) ? $data['icon'] : null;
        $payload  = self::clean($data['payload'], self::PAYLOAD_MAX, true);

        if ($id !== null && $current === null) {
            throw new UserError(__('ui.message.not_found'));
        }

        if ($title === '' || $kind === null) {
            throw new UserError(__('ui.custom_prize.error_missing'));
        }

        if ($current !== null && !$template && self::isLocked($userId, (int) $current['id'])) {
            throw new UserError(__('ui.custom_prize.error_locked'));
        }

        $keep = $current !== null && $payload === '' && $current['kind'] === $kind && $current['payload'] !== null;

        if ($payload === '' && !$keep && !($template && $kind === 'reveal')) {
            throw new UserError(__('ui.custom_prize.error_text_' . $kind));
        }

        if ($template && $kind === 'reveal') {
            $payload = '';
            $keep    = false;
        }

        $sealed = $keep ? (string) $current['payload'] : ($payload === '' ? null : Vault::encryptCode($userId, $payload));
        $path   = $image === null ? null : CustomPrizeImages::store($userId, $image);
        $from   = $current === null && $path === null && $icon === null && !empty($data['from']) ? self::find($userId, (int) $data['from']) : null;

        if ($from !== null && $from['is_template'] && $from['image_path'] !== null) {
            $path = CustomPrizeImages::copy($userId, (string) $from['image_path']);
        }

        if ($path === null && $icon === null && ($current === null || $current['image_path'] === null)) {
            $icon = self::ICONS[0];
        }

        $pdo = Database::connection();

        try {
            $id = Database::transaction(static function (PDO $pdo) use ($userId, $id, $current, $title, $about, $kind, $icon, $sealed, $path, $template): int {
                if ($current === null) {
                    $stmt = $pdo->prepare(
                        'INSERT INTO custom_prizes (user_id, title, description, kind, icon, image_path, image_updated_at, payload, is_template)
                         VALUES (?, ?, ?, ?, ?, ?, CASE WHEN CAST(? AS text) IS NULL THEN NULL ELSE now() END, ?, ?) RETURNING id'
                    );
                    $stmt->execute([$userId, $title, $about === '' ? null : $about, $kind, $path === null ? $icon : null, $path, $path, $sealed, $template ? 't' : 'f']);

                    return (int) $stmt->fetchColumn();
                }

                $pdo->prepare(
                    'UPDATE custom_prizes SET title = ?, description = ?, kind = ?, payload = ?, updated_at = now(),
                            icon = CASE WHEN CAST(? AS text) IS NOT NULL THEN NULL WHEN CAST(? AS text) IS NOT NULL THEN CAST(? AS text) ELSE icon END,
                            image_path = CASE WHEN CAST(? AS text) IS NOT NULL THEN CAST(? AS text) WHEN CAST(? AS text) IS NOT NULL THEN NULL ELSE image_path END,
                            image_updated_at = CASE WHEN CAST(? AS text) IS NOT NULL THEN now() WHEN CAST(? AS text) IS NOT NULL THEN NULL ELSE image_updated_at END
                      WHERE id = ? AND user_id = ?'
                )->execute([$title, $about === '' ? null : $about, $kind, $sealed, $path, $icon, $icon, $path, $path, $icon, $path, $icon, $id, $userId]);

                return (int) $id;
            });
        } catch (Throwable $e) {
            CustomPrizeImages::delete($path);
            throw $e;
        }

        if ($current !== null && ($path !== null || $icon !== null) && $current['image_path'] !== null) {
            CustomPrizeImages::delete((string) $current['image_path']);
        }

        if ($current !== null && !$keep && $sealed !== null) {
            Giveaways::refreshCustom($userId, $id, $payload);
        }

        if ($keepTemplate && !$template) {
            $copy = $pdo->prepare(
                'INSERT INTO custom_prizes (user_id, title, description, kind, icon, image_path, image_updated_at, payload, is_template)
                 SELECT user_id, title, description, kind, icon, ?, CASE WHEN CAST(? AS text) IS NULL THEN NULL ELSE now() END,
                        CASE WHEN kind = \'reveal\' THEN NULL ELSE payload END, true
                   FROM custom_prizes WHERE id = ?'
            );
            $saved = self::find($userId, $id);
            $art   = $saved['image_path'] === null ? null : CustomPrizeImages::copy($userId, (string) $saved['image_path']);
            $copy->execute([$art, $art, $id]);
        }

        return $id;
    }

    /** Deletes a prize or template that is in no giveaway and was never given; its image goes too. */
    public static function delete(int $userId, int $id): bool
    {
        $prize = self::find($userId, $id);

        if ($prize === null || $prize['given_at'] !== null || self::inGiveaway($id)) {
            return false;
        }

        Database::connection()->prepare('DELETE FROM custom_prizes WHERE id = ? AND user_id = ?')->execute([$id, $userId]);
        CustomPrizeImages::delete($prize['image_path']);

        return true;
    }

    /**
     * The prize's text, decrypted, for its owner (to check a secret).
     *
     * @throws VaultLocked when the private vault is locked
     */
    public static function text(int $userId, int $id): ?string
    {
        $prize = self::find($userId, $id);

        return $prize === null || $prize['payload'] === null ? null : Vault::decryptCode($userId, (string) $prize['payload']);
    }

    /**
     * A template's text to fill the form with: none for a secret, and none
     * while a private vault is locked (the form then asks for it).
     */
    public static function templateText(int $userId, array $template): ?string
    {
        if ($template['payload'] === null || $template['kind'] === 'reveal') {
            return null;
        }

        try {
            return Vault::decryptCode($userId, (string) $template['payload']);
        } catch (VaultLocked) {
            return null;
        }
    }

    /** Whether a prize is in a giveaway now (a row there, claimed or not). */
    public static function inGiveaway(int $id): bool
    {
        $stmt = Database::connection()->prepare('SELECT 1 FROM giveaway_prizes WHERE custom_prize_id = ?');
        $stmt->execute([$id]);

        return $stmt->fetchColumn() !== false;
    }

    /** Whether a prize can no longer change: given, or its winner already claimed it. */
    private static function isLocked(int $userId, int $id): bool
    {
        $stmt = Database::connection()->prepare(
            'SELECT 1 FROM custom_prizes c WHERE c.id = ? AND c.user_id = ?
                AND (c.given_at IS NOT NULL OR EXISTS (SELECT 1 FROM giveaway_prizes p WHERE p.custom_prize_id = c.id AND p.claimed_at IS NOT NULL))'
        );
        $stmt->execute([$id, $userId]);

        return $stmt->fetchColumn() !== false;
    }

    /** A prize's uploaded image address (versioned), or null when it uses an icon. */
    public static function imageUrl(?string $path, ?string $version = null): ?string
    {
        return $path === null || $path === '' ? null : url('/' . ltrim($path, '/')) . ($version !== null ? '?v=' . substr(md5($version), 0, 8) : '');
    }

    /** A prize's icon: the one stored when allowed, else the gift. */
    public static function iconOf(?string $icon): string
    {
        return in_array($icon, self::ICONS, true) ? (string) $icon : self::ICONS[0];
    }

    /**
     * What a picture-of-prize partial needs from a row that may hold a
     * custom prize's columns (custom_icon, custom_image, custom_image_at).
     *
     * @return array{image:?string, icon:string}
     */
    public static function look(array $row): array
    {
        return [
            'image' => self::imageUrl($row['custom_image'] ?? null, $row['custom_image_at'] ?? null),
            'icon'  => self::iconOf($row['custom_icon'] ?? null),
        ];
    }

    /** Trims, tidies line ends, drops control characters, and cuts to $max (one line unless $multiline). */
    private static function clean(string $text, int $max, bool $multiline = false): string
    {
        $text = str_replace("\r\n", "\n", $text);
        $text = (string) preg_replace($multiline ? '/[^\P{C}\n]/u' : '/\p{C}/u', '', $text);
        $text = trim($multiline ? $text : (string) preg_replace('/\s+/u', ' ', $text));

        return mb_substr($text, 0, $max);
    }
}
