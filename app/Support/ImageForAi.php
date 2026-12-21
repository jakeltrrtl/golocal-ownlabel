<?php

namespace App\Support;

/**
 * Prepares an uploaded image for Claude's vision input: downsizes large photos
 * so requests stay small and within the API's image limits.
 */
class ImageForAi
{
    public const MAX_EDGE = 1600;

    public const MAX_BYTES = 4_500_000;

    /**
     * @return array{media_type: string, data: string}|null
     */
    public static function prepare(string $bytes, string $mime): ?array
    {
        if (! in_array($mime, ['image/jpeg', 'image/png', 'image/gif', 'image/webp'], true)) {
            return null;
        }

        $image = @imagecreatefromstring($bytes);

        if ($image === false) {
            return null;
        }

        $width = imagesx($image);
        $height = imagesy($image);
        $scale = min(1, self::MAX_EDGE / max($width, $height, 1));

        if ($scale < 1 || strlen($bytes) > self::MAX_BYTES) {
            $resized = imagescale($image, max(1, (int) round($width * $scale)), max(1, (int) round($height * $scale)));

            if ($resized === false) {
                return null;
            }

            ob_start();

            if ($mime === 'image/png') {
                imagesavealpha($resized, true);
                imagepng($resized, null, 6);
            } else {
                imagejpeg($resized, null, 85);
                $mime = 'image/jpeg';
            }

            $bytes = (string) ob_get_clean();
        }

        if (strlen($bytes) > self::MAX_BYTES) {
            return null;
        }

        return ['media_type' => $mime, 'data' => base64_encode($bytes)];
    }
}
