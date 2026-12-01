<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Schema;
use Throwable;

/** Key/value settings for the whole platform, cached per request. */
class SystemSetting extends Model
{
    use Auditable;

    protected $fillable = ['key', 'value'];

    protected function casts(): array
    {
        return ['value' => 'json'];
    }

    /** @var array<string, mixed>|null */
    protected static ?array $cache = null;

    public static function get(string $key, mixed $default = null): mixed
    {
        if (static::$cache === null) {
            try {
                static::$cache = Schema::hasTable('system_settings') ? static::query()->pluck('value', 'key')->all() : [];
            } catch (Throwable) {
                static::$cache = []; // database not ready (install, tests booting)
            }
        }

        return array_key_exists($key, static::$cache) ? static::$cache[$key] : $default;
    }

    public static function put(string $key, mixed $value): void
    {
        static::updateOrCreate(['key' => $key], ['value' => $value]);
        static::$cache = null;
    }

    public static function flushCache(): void
    {
        static::$cache = null;
    }
}
