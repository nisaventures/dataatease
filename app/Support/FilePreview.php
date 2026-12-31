<?php

namespace App\Support;

use App\Models\Document;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Serving a stored file for the on-screen viewer (round 25). Images and PDFs can be shown inside
 * the page (only by this site: frame-ancestors 'self'); everything else is always downloaded.
 */
final class FilePreview
{
    public const INLINE = ['image/jpeg', 'image/png', 'image/gif', 'image/webp', 'application/pdf'];

    /** "image", "pdf" or "file": how the viewer shows it. */
    public static function kind(Document $doc): string
    {
        return match (true) {
            str_starts_with((string) $doc->mime, 'image/') && in_array($doc->mime, self::INLINE, true) => 'image',
            $doc->mime === 'application/pdf' => 'pdf',
            default => 'file',
        };
    }

    public static function canShow(Document $doc): bool
    {
        return in_array($doc->mime, self::INLINE, true);
    }

    /** The file shown in the page when $inline and it can be, otherwise downloaded. */
    public static function response(Document $doc, bool $inline, ?string $name = null): StreamedResponse
    {
        $doc->abortIfMissing();
        $inline = $inline && self::canShow($doc);
        $headers = ['Content-Type' => $doc->mime ?: 'application/octet-stream', 'X-Content-Type-Options' => 'nosniff', 'Cache-Control' => 'private, max-age=3600'];
        if ($inline) {
            // Shown inside this site's viewer only; the page-wide policy would forbid framing.
            // Only who may frame it: a stricter policy can stop the browser's own PDF reader.
            $headers['Content-Security-Policy'] = "frame-ancestors 'self'";
            $headers['X-Frame-Options'] = 'SAMEORIGIN';
        }

        return Storage::disk($doc->disk)->response($doc->path, $name ?? $doc->original_name, $headers, $inline ? 'inline' : 'attachment');
    }
}
