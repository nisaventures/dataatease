<?php

namespace App\Support;

use App\Models\SystemSetting;
use Carbon\CarbonImmutable;
use DateTimeInterface;

/**
 * The date format chosen by Super Admin (System settings). Dates are always
 * stored as ISO (2026-12-01, months as 2026-12); this class converts them for
 * display and converts what people type back to ISO.
 */
final class DateFormat
{
    public const OPTIONS = [
        'm/d/Y' => ['label' => 'MM/DD/YYYY', 'description' => 'Month / day / year (United States)', 'month' => 'm/Y', 'month_label' => 'MM/YYYY'],
        'd/m/Y' => ['label' => 'DD/MM/YYYY', 'description' => 'Day / month / year (UK, India, Europe)', 'month' => 'm/Y', 'month_label' => 'MM/YYYY'],
        'Y-m-d' => ['label' => 'YYYY-MM-DD', 'description' => 'Year-month-day (ISO 8601)', 'month' => 'Y-m', 'month_label' => 'YYYY-MM'],
    ];

    public const DEFAULT = 'm/d/Y';

    public static function php(): string
    {
        $format = SystemSetting::get('date_format', self::DEFAULT);

        return isset(self::OPTIONS[$format]) ? $format : self::DEFAULT;
    }

    public static function monthPhp(): string
    {
        return self::OPTIONS[self::php()]['month'];
    }

    /** Placeholder shown in inputs, e.g. MM/DD/YYYY or MM/YYYY. */
    public static function placeholder(string $type = 'date'): string
    {
        return $type === 'month' ? self::OPTIONS[self::php()]['month_label'] : self::OPTIONS[self::php()]['label'];
    }

    public static function display(DateTimeInterface|string|null $date): string
    {
        if ($date === null || $date === '') {
            return '';
        }

        return ($date instanceof DateTimeInterface ? $date : CarbonImmutable::parse($date))->format(self::php());
    }

    /** Date with day and month hidden (e.g. XX/XX/1990), for reports. */
    public static function maskedYearOnly(DateTimeInterface|string|null $date): string
    {
        if (! $date) {
            return '';
        }
        $date = $date instanceof DateTimeInterface ? $date : CarbonImmutable::parse($date);

        return strtr(self::php(), ['m' => 'XX', 'd' => 'XX', 'Y' => $date->format('Y')]);
    }

    public static function displayDateTime(?DateTimeInterface $date): string
    {
        return $date ? $date->format(self::php().' g:i A') : '';
    }

    public static function displayMonth(?string $isoMonth): string
    {
        if (! $isoMonth || ! preg_match('/^\d{4}-\d{2}$/', $isoMonth)) {
            return (string) $isoMonth;
        }

        return CarbonImmutable::createFromFormat('!Y-m', $isoMonth)->format(self::monthPhp());
    }

    /** Value to put in an input: ISO from the database becomes the display format; anything else is left as typed. */
    public static function forInput(mixed $value, string $type = 'date'): ?string
    {
        if ($value instanceof DateTimeInterface) {
            return $value->format($type === 'month' ? self::monthPhp() : self::php());
        }
        if (! is_string($value) || $value === '') {
            return $value === null ? null : (string) $value;
        }
        if ($type === 'month' && preg_match('/^\d{4}-\d{2}$/', $value)) {
            return self::displayMonth($value);
        }
        if ($type === 'date' && preg_match('/^\d{4}-\d{2}-\d{2}/', $value)) {
            return self::display(substr($value, 0, 10));
        }

        return $value;
    }

    /**
     * Convert what someone typed (in the system format, or ISO) to ISO.
     * Returns the input unchanged when it cannot be read, so validation can reject it.
     */
    public static function toIso(mixed $value, string $type = 'date'): mixed
    {
        if (! is_string($value) || trim($value) === '') {
            return $value;
        }
        $value = trim($value);

        $formats = $type === 'month' ? [self::monthPhp(), 'Y-m'] : [self::php(), 'Y-m-d'];
        foreach ($formats as $format) {
            $parsed = self::strict($format, $value);
            if ($parsed) {
                return $parsed->format($type === 'month' ? 'Y-m' : 'Y-m-d');
            }
        }

        return $value;
    }

    private static function strict(string $format, string $value): ?CarbonImmutable
    {
        // Accept single-digit day/month (4/5/1990) by padding them.
        $sep = str_contains($format, '/') ? '/' : '-';
        $parts = explode($sep, $value);
        $formatParts = explode($sep, $format);
        if (count($parts) !== count($formatParts)) {
            return null;
        }
        foreach ($formatParts as $i => $token) {
            if (! ctype_digit($parts[$i])) {
                return null;
            }
            $parts[$i] = $token === 'Y' ? $parts[$i] : str_pad($parts[$i], 2, '0', STR_PAD_LEFT);
            if ($token === 'Y' && strlen($parts[$i]) !== 4) {
                return null;
            }
        }
        $normalised = implode($sep, $parts);

        try {
            $date = CarbonImmutable::createFromFormat('!'.$format, $normalised);
        } catch (\Throwable) {
            return null;
        }

        // Reject overflow such as 02/31/2020 (PHP would roll it into March).
        return $date && $date->format($format) === $normalised ? $date : null;
    }
}
