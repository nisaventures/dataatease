<?php

namespace App\Support;

use Illuminate\Http\UploadedFile;

/**
 * Makes uploaded photos and screenshots smaller without visible loss (round 25):
 * images wider or taller than 2560 px are scaled down, photos are saved as JPEG at
 * quality 85, screenshots and graphics stay PNG (sharp text) with maximum
 * compression. The smaller of the original and the result is kept, so a file never
 * grows. Needs the GD extension; without it, or for other files, the original is kept.
 */
final class ImageCompressor
{
    public const MAX_SIDE = 2560;

    /** @return array{0: string, 1: string, 2: string} [contents, file name, MIME type] */
    public static function prepare(UploadedFile $file): array
    {
        $original = (string) file_get_contents($file->getRealPath());
        $name = $file->getClientOriginalName();
        $mime = $file->getMimeType() ?? 'application/octet-stream';
        if (! function_exists('imagecreatefromstring') || ! in_array($mime, ['image/jpeg', 'image/png', 'image/webp'], true)) {
            return [$original, $name, $mime];
        }
        $image = @imagecreatefromstring($original);
        if (! $image) {
            return [$original, $name, $mime];
        }
        [$w, $h] = [imagesx($image), imagesy($image)];
        $scale = min(1, self::MAX_SIDE / max($w, $h));
        if ($scale < 1) {
            $resized = imagecreatetruecolor((int) round($w * $scale), (int) round($h * $scale));
            imagealphablending($resized, false);
            imagesavealpha($resized, true);
            imagecopyresampled($resized, $image, 0, 0, 0, 0, imagesx($resized), imagesy($resized), $w, $h);
            imagedestroy($image);
            $image = $resized;
        }

        ob_start();
        if ($mime === 'image/png') {
            imagesavealpha($image, true);
            imagepng($image, null, 9); // lossless: screenshots keep crisp text
        } else {
            imageinterlace($image, true);
            imagejpeg($image, null, 85);
        }
        $out = (string) ob_get_clean();
        imagedestroy($image);

        if ($out === '' || strlen($out) >= strlen($original)) {
            return [$original, $name, $mime];
        }
        $newMime = $mime === 'image/png' ? 'image/png' : 'image/jpeg';
        $newName = $newMime === 'image/jpeg' ? preg_replace('/\.(webp|jpe?g)$/i', '', $name).'.jpg' : $name;

        return [$out, $newName, $newMime];
    }
}
