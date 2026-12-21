<?php
declare(strict_types=1);

/**
 * The pictures streamers upload for their custom prizes: checked, cut to a
 * centred square of SIZE pixels and kept as WebP under
 * public/media/prizes/<user id>/. The database keeps the relative path.
 */
final class CustomPrizeImages
{
    public const MAX_BYTES = 4 * 1024 * 1024;

    private const SIZE = 512;

    private const PATH = '#^media/prizes/\d+/[a-f0-9]{24}\.webp$#';

    /**
     * Stores an uploaded picture; returns its relative path.
     *
     * @throws UserError when it is too big or not a picture
     */
    public static function store(int $userId, string $bytes): string
    {
        if ($bytes === '' || strlen($bytes) > self::MAX_BYTES) {
            throw new UserError(sprintf(__('ui.custom_prize.error_image_big'), intdiv(self::MAX_BYTES, 1024 * 1024)));
        }

        $info = @getimagesizefromstring($bytes);

        if ($info === false || !in_array($info[2], [IMAGETYPE_JPEG, IMAGETYPE_PNG, IMAGETYPE_GIF, IMAGETYPE_WEBP], true)
            || $info[0] * $info[1] > 40_000_000) {
            throw new UserError(__('ui.custom_prize.error_image'));
        }

        $source = @imagecreatefromstring($bytes);

        if ($source === false) {
            throw new UserError(__('ui.custom_prize.error_image'));
        }

        $width  = imagesx($source);
        $height = imagesy($source);
        $side   = min($width, $height);
        $size   = min(self::SIZE, $side);

        $square = imagecreatetruecolor($size, $size);
        imagealphablending($square, false);
        imagesavealpha($square, true);
        imagefill($square, 0, 0, imagecolorallocatealpha($square, 0, 0, 0, 127));
        imagecopyresampled($square, $source, 0, 0, intdiv($width - $side, 2), intdiv($height - $side, 2), $size, $size, $side, $side);
        unset($source);

        ob_start();
        imagewebp($square, null, 85);
        $webp = (string) ob_get_clean();
        unset($square);

        return self::write($userId, $webp);
    }

    /** A copy of a stored picture (for a template made from a prize, or the reverse); null when it is gone. */
    public static function copy(int $userId, string $path): ?string
    {
        if (!preg_match(self::PATH, $path) || !is_file(self::absolute($path))) {
            return null;
        }

        return self::write($userId, (string) file_get_contents(self::absolute($path)));
    }

    /** Deletes a stored picture; anything that is not one is left alone. */
    public static function delete(?string $path): void
    {
        if ($path !== null && preg_match(self::PATH, $path) && is_file(self::absolute($path))) {
            @unlink(self::absolute($path));
        }
    }

    /** Deletes every picture of a user (their account is going). */
    public static function forget(int $userId): void
    {
        foreach (glob(dirname(__DIR__) . '/public/media/prizes/' . $userId . '/*.webp') ?: [] as $file) {
            @unlink($file);
        }

        @rmdir(dirname(__DIR__) . '/public/media/prizes/' . $userId);
    }

    private static function write(int $userId, string $webp): string
    {
        $directory = dirname(__DIR__) . '/public/media/prizes/' . $userId;

        if (!is_dir($directory) && !@mkdir($directory, 0775, true) && !is_dir($directory)) {
            throw new RuntimeException('Cannot create the prize picture folder.');
        }

        $relative = 'media/prizes/' . $userId . '/' . bin2hex(random_bytes(12)) . '.webp';

        if (file_put_contents(self::absolute($relative), $webp) === false) {
            throw new RuntimeException('Cannot write the prize picture.');
        }

        return $relative;
    }

    private static function absolute(string $path): string
    {
        return dirname(__DIR__) . '/public/' . $path;
    }
}
