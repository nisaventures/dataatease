<?php

namespace App\Support;

use App\Models\Document;
use App\Models\Order;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * A signature drawn by hand on the signature pad (PNG data URL from the
 * browser). The image is checked, redrawn with GD (so nothing but pixels is
 * kept) and stored privately as the order's "signature" document.
 */
final class DrawnSignature
{
    public const MAX_BYTES = 800_000;

    /** The decoded PNG, or the reason it cannot be accepted. @return array{0: ?string, 1: ?string} */
    public static function decode(?string $dataUrl): array
    {
        if (! is_string($dataUrl) || ! str_starts_with($dataUrl, 'data:image/png;base64,')) {
            return [null, 'Please sign in the box using your finger, a stylus, or a mouse.'];
        }
        $png = base64_decode(substr($dataUrl, 22), true);
        if ($png === false || strlen($png) > self::MAX_BYTES) {
            return [null, 'The signature could not be read. Clear the box and sign again.'];
        }
        $info = @getimagesizefromstring($png);
        if (! $info || $info[2] !== IMAGETYPE_PNG || $info[0] < 50 || $info[1] < 20 || $info[0] > 4000 || $info[1] > 2000) {
            return [null, 'The signature could not be read. Clear the box and sign again.'];
        }

        if (function_exists('imagecreatefromstring')) {
            $image = @imagecreatefromstring($png);
            if (! $image) {
                return [null, 'The signature could not be read. Clear the box and sign again.'];
            }
            if (self::inkPixels($image) < 40) {
                imagedestroy($image);

                return [null, 'The signature box is empty. Please sign in the box.'];
            }
            imagesavealpha($image, true);
            ob_start();
            imagepng($image, null, 9);
            $png = (string) ob_get_clean();
            imagedestroy($image);
        }

        return [$png, null];
    }

    public static function store(Order $order, string $png, ?Model $by = null): Document
    {
        $path = 'order/'.$order->uuid.'/signature-'.Str::random(32).'.png';
        Storage::disk('local')->put($path, $png);

        return Document::create([
            'owner_type' => 'order', 'owner_id' => $order->id, 'category' => 'signature', 'disk' => 'local', 'path' => $path,
            'original_name' => 'signature.png', 'mime' => 'image/png', 'size' => strlen($png), 'sha256' => hash('sha256', $png),
            'uploaded_by_type' => $by?->getMorphClass(), 'uploaded_by_id' => $by?->getKey(),
        ]);
    }

    /** The stored signature as a data URL for display (PDFs and pages), or null. */
    public static function dataUrl(?int $documentId): ?string
    {
        $doc = $documentId ? Document::find($documentId) : null;
        if (! $doc || ! str_starts_with($doc->mime, 'image/') || ! Storage::disk($doc->disk)->exists($doc->path)) {
            return null;
        }

        return 'data:'.$doc->mime.';base64,'.base64_encode(Storage::disk($doc->disk)->get($doc->path));
    }

    /** Count of visible (non-transparent, non-white) pixels, sampled. */
    private static function inkPixels(\GdImage $image): int
    {
        $w = imagesx($image);
        $h = imagesy($image);
        $step = max(1, intdiv(max($w, $h), 400));
        $ink = 0;
        for ($y = 0; $y < $h; $y += $step) {
            for ($x = 0; $x < $w; $x += $step) {
                $c = imagecolorat($image, $x, $y);
                $alpha = ($c >> 24) & 0x7F;
                $r = ($c >> 16) & 0xFF;
                $g = ($c >> 8) & 0xFF;
                $b = $c & 0xFF;
                if ($alpha < 100 && ($r + $g + $b) < 600) {
                    $ink++;
                }
            }
        }

        return $ink;
    }
}
