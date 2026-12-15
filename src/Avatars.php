<?php
declare(strict_types=1);

/**
 * Profile pictures of streamers and viewers: uploaded, or copied from
 * their Twitch profile.
 *
 * Every image is decoded and re-encoded with GD — cropped to a centred
 * square and resized to 256×256 WebP — so nothing anyone sends is ever
 * served as-is. Files live in public/media/avatars/ (the persistent media
 * volume) under a random name ("v" in front for a viewer's), and the
 * previous file is removed. A viewer with no stored picture shows their
 * Twitch one, unless they removed their picture on purpose.
 */
final class Avatars
{
    public const MAX_BYTES = 4 * 1024 * 1024;

    private const SIZE = 256;

    /** The URL to show, or null when the user has no avatar. */
    public static function url(?array $user): ?string
    {
        $path = $user['avatar_path'] ?? null;

        if (!is_string($path) || $path === '') {
            return null;
        }

        return url('/' . $path) . '?v=' . substr(md5((string) ($user['avatar_updated_at'] ?? '')), 0, 8);
    }

    /**
     * Stores image bytes as the user's avatar.
     *
     * @throws UserError when the bytes are not an image GD can read
     */
    public static function store(int $userId, string $bytes): void
    {
        self::save('users', $userId, (string) $userId, $bytes);
    }

    /**
     * Stores image bytes as a viewer's picture.
     *
     * @throws UserError when the bytes are not an image GD can read
     */
    public static function storeViewer(int $viewerId, string $bytes): void
    {
        self::save('viewers', $viewerId, 'v' . $viewerId, $bytes);
    }

    /** The picture a viewer shows: their own, or else their Twitch one unless they removed it. */
    public static function viewerUrl(?array $viewer): ?string
    {
        if (!empty($viewer['avatar_path'])) {
            return self::url($viewer);
        }

        if (!empty($viewer['avatar_updated_at'])) {
            return null;
        }

        $twitch = $viewer['avatar_url'] ?? null;

        return is_string($twitch) && safe_url($twitch) !== null ? $twitch : null;
    }

    /**
     * Copies a viewer's current Twitch picture into their own.
     *
     * @throws UserError when the picture cannot be fetched
     */
    public static function viewerFromTwitch(array $viewer): void
    {
        $image = null;

        if (Twitch::isConfigured() && !empty($viewer['twitch_login'])) {
            $image = Twitch::user((string) $viewer['twitch_login'], true)['avatar'] ?? null;
        }

        $image ??= $viewer['avatar_url'] ?? null;

        if (!is_string($image) || safe_url($image) === null) {
            throw new UserError(__('ui.message.avatar_twitch_failed'));
        }

        $response = Http::get($image, [], 15, self::MAX_BYTES);

        if ($response['status'] !== 200 || $response['body'] === '') {
            throw new UserError(__('ui.message.avatar_twitch_failed'));
        }

        self::storeViewer((int) $viewer['id'], $response['body']);
    }

    /** Removes a viewer's picture: they show their initial, not their Twitch picture. */
    public static function removeViewer(int $viewerId): void
    {
        $previous = self::currentPath('viewers', $viewerId);

        Database::connection()
            ->prepare('UPDATE viewers SET avatar_path = NULL, avatar_updated_at = now() WHERE id = ?')
            ->execute([$viewerId]);

        self::deleteFile($previous);
    }

    /** @param 'users'|'viewers' $table */
    private static function save(string $table, int $id, string $prefix, string $bytes): void
    {
        if ($bytes === '' || strlen($bytes) > self::MAX_BYTES) {
            throw new UserError(__('ui.message.avatar_too_big'));
        }

        $info = @getimagesizefromstring($bytes);

        if ($info === false || !in_array($info[2], [IMAGETYPE_JPEG, IMAGETYPE_PNG, IMAGETYPE_GIF, IMAGETYPE_WEBP], true)
            || $info[0] * $info[1] > 40_000_000) {
            throw new UserError(__('ui.message.avatar_not_image'));
        }

        $source = @imagecreatefromstring($bytes);

        if ($source === false) {
            throw new UserError(__('ui.message.avatar_not_image'));
        }

        $width  = imagesx($source);
        $height = imagesy($source);
        $side   = min($width, $height);

        $square = imagecreatetruecolor(self::SIZE, self::SIZE);
        imagealphablending($square, false);
        imagesavealpha($square, true);
        imagefill($square, 0, 0, imagecolorallocatealpha($square, 0, 0, 0, 127));
        imagecopyresampled(
            $square, $source, 0, 0,
            intdiv($width - $side, 2), intdiv($height - $side, 2),
            self::SIZE, self::SIZE, $side, $side
        );
        unset($source);

        ob_start();
        imagewebp($square, null, 85);
        $webp = (string) ob_get_clean();
        unset($square);

        $directory = dirname(__DIR__) . '/public/media/avatars';

        if (!is_dir($directory) && !@mkdir($directory, 0775, true) && !is_dir($directory)) {
            throw new RuntimeException('Cannot create the avatar folder.');
        }

        $relative = 'media/avatars/' . $prefix . '-' . bin2hex(random_bytes(6)) . '.webp';

        if (file_put_contents(dirname(__DIR__) . '/public/' . $relative, $webp) === false) {
            throw new RuntimeException('Cannot write the avatar file.');
        }

        $previous = self::currentPath($table, $id);

        Database::connection()
            ->prepare('UPDATE ' . ($table === 'viewers' ? 'viewers' : 'users') . ' SET avatar_path = ?, avatar_updated_at = now() WHERE id = ?')
            ->execute([$relative, $id]);

        self::deleteFile($previous);
    }

    /**
     * Copies the profile picture of the user's Twitch channel: the connected
     * account, or else the Twitch handle in their details.
     *
     * @throws UserError when there is no channel or the picture cannot be fetched
     */
    public static function fromTwitch(int $userId, ?array $user): void
    {
        $login = TwitchUser::connection($userId)['twitch_login'] ?? null;

        if ($login === null && ($user['channel_platform_code'] ?? null) === 'twitch') {
            $login = $user['channel_handle'] ?? null;
        }

        if (!is_string($login) || $login === '' || !Twitch::isConfigured()) {
            throw new UserError(__('ui.message.avatar_no_twitch'));
        }

        $profile = Twitch::user($login, true);
        $image   = $profile['avatar'] ?? null;

        if (!is_string($image) || safe_url($image) === null) {
            throw new UserError(__('ui.message.avatar_twitch_failed'));
        }

        $response = Http::get($image, [], 15, self::MAX_BYTES);

        if ($response['status'] !== 200 || $response['body'] === '') {
            throw new UserError(__('ui.message.avatar_twitch_failed'));
        }

        self::store($userId, $response['body']);
    }

    public static function remove(int $userId): void
    {
        $previous = self::currentPath('users', $userId);

        Database::connection()
            ->prepare('UPDATE users SET avatar_path = NULL, avatar_updated_at = now() WHERE id = ?')
            ->execute([$userId]);

        self::deleteFile($previous);
    }

    /** Removes the file of a deleted user. */
    public static function forget(?string $path): void
    {
        self::deleteFile($path);
    }

    /** @param 'users'|'viewers' $table */
    private static function currentPath(string $table, int $id): ?string
    {
        $stmt = Database::connection()->prepare('SELECT avatar_path FROM ' . ($table === 'viewers' ? 'viewers' : 'users') . ' WHERE id = ?');
        $stmt->execute([$id]);

        return $stmt->fetchColumn() ?: null;
    }

    private static function deleteFile(?string $path): void
    {
        if ($path !== null && preg_match('#^media/avatars/v?\d+-[0-9a-f]{12}\.webp$#', $path)) {
            @unlink(dirname(__DIR__) . '/public/' . $path);
        }
    }
}
