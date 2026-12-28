<?php

namespace App\Support;

use App\Models\OrderSearch;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;

/**
 * The date range of the Records Found card on the Operations dashboard, and the
 * matching filter on the Work Queues (?records=1&from=...&to=...). A record
 * counts when a completed search's result was flagged as a record found.
 */
class RecordsFoundPeriod
{
    public const PERIODS = ['month' => 'This Month', '30d' => 'Last 30 Days', 'ytd' => 'Year to Date', 'year' => 'Last 12 Months', 'custom' => 'Custom Dates'];

    private function __construct(public readonly string $period, public readonly CarbonImmutable $from, public readonly CarbonImmutable $to) {}

    /** From the dashboard (?records=month|30d|ytd|year|custom&records_from=&records_to=). */
    public static function fromDashboard(Request $request): self
    {
        $period = array_key_exists((string) $request->query('records'), self::PERIODS) ? (string) $request->query('records') : 'month';
        $today = CarbonImmutable::now();
        if ($period === 'custom') {
            $from = self::date($request->query('records_from'));
            $to = self::date($request->query('records_to')) ?? $today;
            if (! $from) {
                return new self('month', $today->startOfMonth(), $today->endOfDay());
            }

            return self::between('custom', $from, $to);
        }

        $from = match ($period) {
            '30d' => $today->subDays(29),
            'ytd' => $today->startOfYear(),
            'year' => $today->subMonthsNoOverflow(12)->addDay(),
            default => $today->startOfMonth(),
        };

        return new self($period, $from->startOfDay(), $today->endOfDay());
    }

    /** From the Work Queues link (?from=YYYY-MM-DD&to=YYYY-MM-DD). */
    public static function fromQueue(Request $request): ?self
    {
        if (! $request->boolean('records')) {
            return null;
        }
        $from = self::date($request->query('from')) ?? CarbonImmutable::now()->startOfMonth();

        return self::between('custom', $from, self::date($request->query('to')) ?? CarbonImmutable::now());
    }

    /** Searches completed in the range with a record found. */
    public function searches(Builder $query): Builder
    {
        return $query->where('record_found', true)
            ->whereDoesntHave('product.resultFields', fn ($q) => $q->where('is_record_flag', true)->where('flag_when', 'no'))
            ->whereBetween('completed_at', [$this->from, $this->to]);
    }

    public function count(): int
    {
        return $this->searches(OrderSearch::query())->count();
    }

    public function caption(): string
    {
        return match ($this->period) {
            'month' => 'In searches completed this month',
            '30d' => 'In searches completed in the last 30 days',
            'ytd' => 'In searches completed this year',
            'year' => 'In searches completed in the last 12 months',
            default => 'In searches completed '.$this->range(),
        };
    }

    public function range(): string
    {
        return $this->from->appDate().' – '.$this->to->appDate();
    }

    /** Query string for the Work Queues list of these cases. */
    public function queueQuery(): array
    {
        return ['queue' => 'all', 'records' => 1, 'from' => $this->from->toDateString(), 'to' => $this->to->toDateString()];
    }

    private static function between(string $period, CarbonImmutable $from, CarbonImmutable $to): self
    {
        if ($from->greaterThan($to)) {
            [$from, $to] = [$to, $from];
        }

        return new self($period, $from->startOfDay(), $to->endOfDay());
    }

    private static function date(mixed $value): ?CarbonImmutable
    {
        if (! is_string($value) || $value === '') {
            return null;
        }
        $iso = DateFormat::toIso($value);
        if (! $iso || ! preg_match('/^\d{4}-\d{2}-\d{2}$/', $iso)) {
            return null;
        }
        try {
            return CarbonImmutable::createFromFormat('!Y-m-d', $iso);
        } catch (\Throwable) {
            return null;
        }
    }
}
