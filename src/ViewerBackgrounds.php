<?php
declare(strict_types=1);

/**
 * The image a viewer chose for behind their public page (see
 * 069_scenes_and_backgrounds.sql): re-encoded here (nothing of the
 * uploaded file is kept but its pixels), at most MAX_SIDE wide or tall,
 * under media/viewers/<id>/, with where it is centred (x, y percent) and
 * how much it is zoomed.
 */
final class ViewerBackgrounds
{
    public const MAX_BYTES = 8 * 1024 * 1024;

    private const MAX_SIDE = 2400;

    /** Most pixels an upload may have (decoding takes about 4 bytes each). */
    public const MAX_PIXELS = 40_000_000;

    /**
     * Keeps an uploaded image as the viewer's background.
     *
     * @param array{tmp_name?: string, size?: int, error?: int} $file one of $_FILES
     * @throws UserError
     */
    public static function store(array $viewer, array $file, float $x, float $y, float $zoom): void
    {
        $tmp = (string) ($file['tmp_name'] ?? '');

        if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK || !is_uploaded_file($tmp)) {
            throw new UserError(__('ui.viewer_public.error_upload'));
        }

        if ((int) ($file['size'] ?? 0) > self::MAX_BYTES) {
            throw new UserError(sprintf(__('ui.viewer_public.error_size'), self::MAX_BYTES / 1024 / 1024));
        }

        $info = @getimagesize($tmp);

        if ($info !== false && $info[0] * $info[1] > self::MAX_PIXELS) {
            throw new UserError(__('ui.viewer_public.error_pixels'));
        }

        $image = match ($info[2] ?? null) {
            IMAGETYPE_JPEG => @imagecreatefromjpeg($tmp),
            IMAGETYPE_PNG  => @imagecreatefrompng($tmp),
            IMAGETYPE_WEBP => @imagecreatefromwebp($tmp),
            IMAGETYPE_GIF  => @imagecreatefromgif($tmp),
            default        => false,
        };

        if ($image === false || $info[0] < 64 || $info[1] < 64) {
            throw new UserError(__('ui.viewer_public.error_type'));
        }

        $scale = min(1, self::MAX_SIDE / max($info[0], $info[1]));

        if ($scale < 1) {
            $image = imagescale($image, (int) round($info[0] * $scale), (int) round($info[1] * $scale), IMG_BICUBIC) ?: $image;
        }

        $folder = dirname(__DIR__) . '/public/media/viewers/' . (int) $viewer['id'];

        if (!is_dir($folder) && !mkdir($folder, 0775, true) && !is_dir($folder)) {
            throw new UserError(__('ui.viewer_public.error_upload'));
        }

        $path = 'media/viewers/' . (int) $viewer['id'] . '/bg-' . bin2hex(random_bytes(6)) . '.webp';

        if (!imagewebp($image, dirname(__DIR__) . '/public/' . $path, 82)) {
            throw new UserError(__('ui.viewer_public.error_upload'));
        }

        imagedestroy($image);
        self::deleteFile($viewer);

        Database::connection()->prepare(
            'UPDATE viewers SET background_path = ?, background_x = ?, background_y = ?, background_zoom = ?, background_updated_at = now() WHERE id = ?'
        )->execute([$path, self::pct($x), self::pct($y), self::zoom($zoom), $viewer['id']]);
    }

    /** Moves or zooms the background the viewer already has. */
    public static function adjust(array $viewer, float $x, float $y, float $zoom): void
    {
        Database::connection()->prepare('UPDATE viewers SET background_x = ?, background_y = ?, background_zoom = ? WHERE id = ? AND background_path IS NOT NULL')
            ->execute([self::pct($x), self::pct($y), self::zoom($zoom), $viewer['id']]);
    }

    /** Takes the background away (by the viewer, or an administrator). */
    public static function remove(array $viewer): void
    {
        self::deleteFile($viewer);
        Database::connection()->prepare('UPDATE viewers SET background_path = NULL, background_x = 50, background_y = 50, background_zoom = 1, background_updated_at = NULL WHERE id = ?')
            ->execute([$viewer['id']]);
    }

    /** @return ?array{url: string, x: float, y: float, zoom: float} the viewer's background, or null */
    public static function of(array $viewer): ?array
    {
        if (empty($viewer['background_path'])) {
            return null;
        }

        return [
            'url'  => url('/' . $viewer['background_path']),
            'x'    => (float) $viewer['background_x'],
            'y'    => (float) $viewer['background_y'],
            'zoom' => (float) $viewer['background_zoom'],
        ];
    }

    /** Deletes every file a viewer's backgrounds left (when their profile is deleted). */
    public static function deleteFiles(int $viewerId): void
    {
        $folder = dirname(__DIR__) . '/public/media/viewers/' . $viewerId;

        foreach (glob($folder . '/bg-*.webp') ?: [] as $file) {
            @unlink($file);
        }

        @rmdir($folder);
    }

    private static function deleteFile(array $viewer): void
    {
        $old = (string) ($viewer['background_path'] ?? '');

        if ($old !== '' && preg_match('#^media/viewers/\d+/bg-[a-f0-9]{12}\.webp$#', $old)) {
            @unlink(dirname(__DIR__) . '/public/' . $old);
        }
    }

    private static function pct(float $v): float
    {
        return round(max(0, min(100, $v)), 2);
    }

    private static function zoom(float $v): float
    {
        return round(max(1, min(4, $v)), 2);
    }
}
