<?php

namespace App\Http\Controllers\Ops\Insights;

use App\Services\Insights;
use App\Support\DateFormat;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;

/** Reads the period of an insights page: a preset (default last 12 months) or custom from/until dates. */
trait ResolvesPeriod
{
    /** @return array{0: CarbonImmutable, 1: CarbonImmutable, 2: string} */
    protected function period(Request $request, string $default = 'last_12_months'): array
    {
        $from = $this->day($request->query('from'));
        $until = $this->day($request->query('until'));
        if ($from && $until && $from->lte($until)) {
            return [$from->startOfDay(), $until->endOfDay(), 'custom'];
        }
        $preset = array_key_exists((string) $request->query('period'), Insights::PRESETS) ? (string) $request->query('period') : $default;
        [$from, $until] = Insights::preset($preset);

        return [$from, $until, $preset];
    }

    private function day(mixed $value): ?CarbonImmutable
    {
        $iso = DateFormat::toIso((string) $value);

        return is_string($iso) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $iso) ? CarbonImmutable::parse($iso, config('app.timezone')) : null;
    }
}
