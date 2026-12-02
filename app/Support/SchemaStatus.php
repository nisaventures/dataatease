<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Throwable;

/**
 * Whether the database has every migration that ships with this code.
 * Lets the app say "database update needed" instead of failing with a
 * 500 error when new code is uploaded before the database is updated.
 */
final class SchemaStatus
{
    private static ?array $pending = null;

    /** @return list<string> migration names not yet applied */
    public static function pending(): array
    {
        if (self::$pending !== null) {
            return self::$pending;
        }

        $files = collect(glob(database_path('migrations/*.php')) ?: [])
            ->map(fn ($path) => basename($path, '.php'))->sort()->values();

        try {
            $ran = Schema::hasTable('migrations') ? DB::table('migrations')->pluck('migration')->all() : [];
        } catch (Throwable) {
            return self::$pending = []; // database unreachable: let the normal error handling report it
        }

        return self::$pending = $files->reject(fn ($name) => in_array($name, $ran, true))->values()->all();
    }

    public static function isCurrent(): bool
    {
        return self::pending() === [];
    }

    public static function flush(): void
    {
        self::$pending = null;
    }
}
