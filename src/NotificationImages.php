<?php
declare(strict_types=1);

/**
 * Pictures put into notifications (NoteFormat's ![words](address)): each
 * upload is decoded and written again, at most MAX_WIDTH wide, as JPEG, or
 * PNG when it has see-through parts, since some mail clients cannot show
 * WebP. Files live in public/media/notifications/ under a random name, so
 * the e-mail copies can show them too; they stay when a notification is
 * taken back, as e-mails already sent may still point at them.
 */
final class NotificationImages
{
    public const MAX_BYTES = 10 * 1024 * 1024;

    private const MAX_WIDTH = 1200;

    /**
     * Keeps an uploaded picture.
     *
     * @return string its address on the site (/media/notifications/….jpg)
     * @throws UserError when it is not a picture, or too big
     */
    public static function store(string $bytes): string
    {
        if ($bytes === '' || strlen($bytes) > self::MAX_BYTES) {
            throw new UserError(sprintf(__('ui.message.support_image_too_big'), intdiv(self::MAX_BYTES, 1024 * 1024)));
        }

        $info = @getimagesizefromstring($bytes);

        if ($info === false || !in_array($info[2], [IMAGETYPE_JPEG, IMAGETYPE_PNG, IMAGETYPE_GIF, IMAGETYPE_WEBP], true)
            || $info[0] * $info[1] > 50_000_000) {
            throw new UserError(__('ui.message.support_image_not_image'));
        }

        $source = @imagecreatefromstring($bytes);

        if ($source === false) {
            throw new UserError(__('ui.message.support_image_not_image'));
        }

        $width  = imagesx($source);
        $height = imagesy($source);
        $scale  = min(1, self::MAX_WIDTH / $width);
        $w      = max(1, (int) round($width * $scale));
        $h      = max(1, (int) round($height * $scale));
        $clear  = self::hasTransparency($source, $info[2]);

        $image = imagecreatetruecolor($w, $h);
        imagealphablending($image, !$clear);
        imagesavealpha($image, $clear);
        imagefill($image, 0, 0, $clear ? imagecolorallocatealpha($image, 0, 0, 0, 127) : imagecolorallocate($image, 255, 255, 255));
        imagecopyresampled($image, $source, 0, 0, 0, 0, $w, $h, $width, $height);
        imagedestroy($source);

        $folder = dirname(__DIR__) . '/public/media/notifications';

        if (!is_dir($folder) && !mkdir($folder, 0775, true) && !is_dir($folder)) {
            throw new UserError(__('ui.message.support_image_not_image'));
        }

        $name = bin2hex(random_bytes(12)) . ($clear ? '.png' : '.jpg');
        $done = $clear ? imagepng($image, $folder . '/' . $name, 8) : imagejpeg($image, $folder . '/' . $name, 85);
        imagedestroy($image);

        if (!$done) {
            throw new UserError(__('ui.message.support_image_not_image'));
        }

        return '/media/notifications/' . $name;
    }

    /** Whether a PNG, GIF or WebP picture has see-through pixels (sampled on a grid, so large ones stay quick). */
    private static function hasTransparency(GdImage $image, int $type): bool
    {
        if ($type === IMAGETYPE_JPEG) {
            return false;
        }

        $width  = imagesx($image);
        $height = imagesy($image);
        $step   = max(1, (int) floor(sqrt($width * $height / 40000)));

        for ($y = 0; $y < $height; $y += $step) {
            for ($x = 0; $x < $width; $x += $step) {
                if (((imagecolorat($image, $x, $y) >> 24) & 0x7F) > 0) {
                    return true;
                }
            }
        }

        return false;
    }
}
