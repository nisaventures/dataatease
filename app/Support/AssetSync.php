<?php

namespace App\Support;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Keeps the public styles and scripts in step with the application (round 26).
 *
 * On cPanel the web folder (public_html/data) is separate from the application folder, and an update
 * that replaces only dataatease-app would leave the old styles and scripts in public_html/data/assets.
 * The application ships its own copy in dataatease-app/public/assets: once per uploaded version, any
 * file that differs is copied over (nothing is deleted). If the web folder cannot be written, Owners
 * see a notice asking them to upload the assets folder.
 */
final class AssetSync
{
    private const FILES = ['dae/glass.css', 'dae/glass.js'];

    public static function ensure(): void
    {
        $source = base_path('public/assets');
        $target = public_path('assets');
        if (! is_dir($source) || self::same($source, $target)) {
            return;
        }
        // Checked once per uploaded version: the version is the time stamps of the shipped files.
        $version = collect(self::FILES)->map(fn ($f) => @filemtime($source.'/'.$f))->implode('-');
        Cache::rememberForever('asset-sync:'.$version, function () use ($source, $target) {
            if (! self::outdated($source, $target)) {
                return 'current';
            }
            try {
                self::copy($source, $target);
                Log::info('Data At Ease: styles and scripts in '.$target.' were updated from the application folder.');

                return self::outdated($source, $target) ? 'failed' : 'updated';
            } catch (Throwable $e) {
                Log::warning('Data At Ease: could not update '.$target.': '.$e->getMessage());

                return 'failed';
            }
        });
    }

    /** True when the web folder still has older styles or scripts than the application (shown to Owners). */
    public static function failed(): bool
    {
        $source = base_path('public/assets');

        return is_dir($source) && ! self::same($source, public_path('assets')) && self::outdated($source, public_path('assets'));
    }

    private static function outdated(string $source, string $target): bool
    {
        foreach (self::FILES as $file) {
            if (! is_file($target.'/'.$file) || md5_file($source.'/'.$file) !== md5_file($target.'/'.$file)) {
                return true;
            }
        }

        return false;
    }

    private static function copy(string $source, string $target): void
    {
        $failed = [];
        foreach (File::allFiles($source) as $file) {
            $to = $target.'/'.$file->getRelativePathname();
            if (is_file($to) && md5_file($to) === md5_file($file->getPathname())) {
                continue;
            }
            // Write to a temporary name first, so a half-copied file is never served; carry on with the
            // other files if one cannot be written.
            $tmp = $to.'.tmp-'.getmypid();
            if (! (is_dir(dirname($to)) || @mkdir(dirname($to), 0755, true)) || ! @copy($file->getPathname(), $tmp) || ! @rename($tmp, $to)) {
                @unlink($tmp);
                $failed[] = $file->getRelativePathname();
            }
        }
        if ($failed) {
            throw new \RuntimeException('cannot write '.implode(', ', $failed));
        }
    }

    private static function same(string $a, string $b): bool
    {
        return realpath($a) !== false && realpath($a) === realpath($b);
    }
}
