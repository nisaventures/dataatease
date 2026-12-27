<?php

namespace App\Services;

use App\Support\BusinessDays;
use App\Support\Money;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Management figures (Section 13): orders and revenue by client, search type
 * and month, turnaround in business days and record-found rates.
 *
 * "Value" is the billable value of completed work at the prices fixed on each
 * order (quantity × unit price + third-party fees; fixed-price packages count
 * once, when the order completes; "no charge" searches count as zero).
 * "Invoiced" is the total of issued invoices less credit memos, by issue date.
 * All money is in cents.
 */
class Insights
{
    /** Period presets offered on the page. */
    public const PRESETS = [
        'this_month' => 'This Month', 'last_month' => 'Last Month', 'this_quarter' => 'This Quarter',
        'year_to_date' => 'Year to Date', 'last_12_months' => 'Last 12 Months', 'last_year' => 'Last Year',
    ];

    /** @return array{0: CarbonImmutable, 1: CarbonImmutable} */
    public static function preset(string $key): array
    {
        $now = CarbonImmutable::now(config('app.timezone'));

        return match ($key) {
            'this_month' => [$now->startOfMonth(), $now->endOfDay()],
            'last_month' => [$now->subMonthNoOverflow()->startOfMonth(), $now->subMonthNoOverflow()->endOfMonth()],
            'this_quarter' => [$now->firstOfQuarter()->startOfDay(), $now->endOfDay()],
            'year_to_date' => [$now->startOfYear(), $now->endOfDay()],
            'last_year' => [$now->subYear()->startOfYear(), $now->subYear()->endOfYear()],
            default => [$now->subMonthsNoOverflow(11)->startOfMonth(), $now->endOfDay()],
        };
    }

    /** Completed searches in the period, with what is needed for the figures. */
    public function completedSearches(CarbonImmutable $from, CarbonImmutable $until, ?int $companyId = null): Collection
    {
        return DB::table('order_searches as s')->join('orders as o', 'o.id', '=', 's.order_id')
            ->whereNull('s.deleted_at')->whereNull('o.deleted_at')
            ->where('s.status', 'completed')->whereBetween('s.completed_at', [$from, $until])
            ->when($companyId, fn ($q) => $q->where('o.company_id', $companyId))
            ->selectRaw("exists (select 1 from product_result_fields f where f.product_id = s.product_id and f.is_record_flag = 1 and f.flag_when = 'no') as found_is_good")
            ->addSelect(['s.id', 's.order_id', 's.product_id', 's.quantity', 's.unit_price', 's.third_party_fee', 's.billing_status', 's.record_found',
                's.completed_at', 's.completed_by', 's.reopen_count', 'o.company_id', 'o.requested_at'])
            ->get()
            ->map(function ($s) {
                $s->value = $s->billing_status === 'no_charge' ? 0 : Money::times((int) $s->quantity, (string) $s->unit_price) + Money::cents($s->third_party_fee);
                $s->completed_at = CarbonImmutable::parse($s->completed_at);
                $s->days = $s->requested_at ? BusinessDays::between(CarbonImmutable::parse($s->requested_at), $s->completed_at) : null;
                $s->month = $s->completed_at->format('Y-m');
                // Where a record found is the good answer (verifications) it is not a finding.
                $s->found_is_good = (bool) $s->found_is_good;
                if ($s->found_is_good) {
                    $s->record_found = null;
                }

                return $s;
            });
    }

    /** Orders completed in the period (turnaround and package prices). */
    public function completedOrders(CarbonImmutable $from, CarbonImmutable $until, ?int $companyId = null): Collection
    {
        return DB::table('orders')->whereNull('deleted_at')->where('status', 'completed')->whereBetween('completed_at', [$from, $until])
            ->when($companyId, fn ($q) => $q->where('company_id', $companyId))
            ->get(['id', 'company_id', 'requested_at', 'completed_at', 'bundle_price'])
            ->map(function ($o) {
                $o->completed_at = CarbonImmutable::parse($o->completed_at);
                $o->days = $o->requested_at ? BusinessDays::between(CarbonImmutable::parse($o->requested_at), $o->completed_at) : null;
                $o->package = Money::cents($o->bundle_price);
                $o->month = $o->completed_at->format('Y-m');

                return $o;
            });
    }

    /** Orders placed in the period (not cancelled). */
    public function placedOrders(CarbonImmutable $from, CarbonImmutable $until, ?int $companyId = null): Collection
    {
        return DB::table('orders')->whereNull('deleted_at')->where('status', '!=', 'cancelled')->whereBetween('created_at', [$from, $until])
            ->when($companyId, fn ($q) => $q->where('company_id', $companyId))
            ->get(['id', 'company_id', 'created_at'])
            ->map(function ($o) {
                $o->month = CarbonImmutable::parse($o->created_at)->format('Y-m');

                return $o;
            });
    }

    /** Net invoiced (issued invoices less credit memos) per company and month. */
    public function invoiced(CarbonImmutable $from, CarbonImmutable $until, ?int $companyId = null): Collection
    {
        return DB::table('invoices')->whereNull('deleted_at')->whereIn('status', ['issued', 'partially_paid', 'paid'])
            ->whereBetween('issue_date', [$from->startOfDay(), $until->endOfDay()])
            ->when($companyId, fn ($q) => $q->where('company_id', $companyId))
            ->get(['company_id', 'issue_date', 'total'])
            ->map(function ($i) {
                $i->amount = Money::cents($i->total);
                $i->month = substr((string) $i->issue_date, 0, 7);

                return $i;
            });
    }

    /** Everything the Insights page shows, for one period. */
    public function report(CarbonImmutable $from, CarbonImmutable $until, ?int $companyId = null): array
    {
        $searches = $this->completedSearches($from, $until, $companyId);
        $orders = $this->completedOrders($from, $until, $companyId);
        $placed = $this->placedOrders($from, $until, $companyId);
        $invoiced = $this->invoiced($from, $until, $companyId);

        $value = $searches->sum('value') + $orders->sum('package');

        return [
            'kpis' => [
                'placed' => $placed->count(),
                'completed_orders' => $orders->count(),
                'completed_searches' => $searches->count(),
                'value' => $value,
                'invoiced' => $invoiced->sum('amount'),
                'avg_days' => self::avg($orders->pluck('days')),
                'record_rate' => self::recordRate($searches),
                'reopened' => $searches->where('reopen_count', '>', 0)->count(),
            ],
            'months' => $this->months($from, $until, $searches, $orders, $placed, $invoiced),
            'clients' => $this->byClient($searches, $orders, $placed, $invoiced),
            'products' => $this->byProduct($searches),
        ];
    }

    private function months(CarbonImmutable $from, CarbonImmutable $until, Collection $searches, Collection $orders, Collection $placed, Collection $invoiced): Collection
    {
        $rows = collect();
        for ($m = $from->startOfMonth(); $m->lte($until); $m = $m->addMonthNoOverflow()) {
            $key = $m->format('Y-m');
            $monthOrders = $orders->where('month', $key);
            $monthSearches = $searches->where('month', $key);
            $rows->push([
                'month' => $key,
                'label' => $m->format('M Y'),
                'short' => $m->format('M'),
                'placed' => $placed->where('month', $key)->count(),
                'completed' => $monthOrders->count(),
                'searches' => $monthSearches->count(),
                'avg_days' => self::avg($monthOrders->pluck('days')),
                'record_rate' => self::recordRate($monthSearches),
                'value' => $monthSearches->sum('value') + $monthOrders->sum('package'),
                'invoiced' => $invoiced->where('month', $key)->sum('amount'),
            ]);
        }

        return $rows;
    }

    private function byClient(Collection $searches, Collection $orders, Collection $placed, Collection $invoiced): Collection
    {
        $ids = $searches->pluck('company_id')->merge($orders->pluck('company_id'))->merge($placed->pluck('company_id'))->merge($invoiced->pluck('company_id'))->unique()->filter();
        $names = DB::table('companies')->whereIn('id', $ids)->pluck('name', 'id');

        return $ids->map(function ($id) use ($searches, $orders, $placed, $invoiced, $names) {
            $s = $searches->where('company_id', $id);
            $o = $orders->where('company_id', $id);

            return [
                'id' => $id, 'name' => $names[$id] ?? 'Client #'.$id,
                'placed' => $placed->where('company_id', $id)->count(),
                'completed' => $o->count(),
                'searches' => $s->count(),
                'avg_days' => self::avg($o->pluck('days')),
                'record_rate' => self::recordRate($s),
                'value' => $s->sum('value') + $o->sum('package'),
                'invoiced' => $invoiced->where('company_id', $id)->sum('amount'),
            ];
        })->sortByDesc('value')->values();
    }

    private function byProduct(Collection $searches): Collection
    {
        $names = DB::table('products')->whereIn('id', $searches->pluck('product_id')->unique())->pluck('name', 'id');

        return $searches->groupBy('product_id')->map(fn (Collection $s, $id) => [
            'id' => $id, 'name' => $names[$id] ?? 'Search #'.$id,
            'completed' => $s->count(),
            'records' => $s->where('record_found', true)->count(),
            'record_rate' => self::recordRate($s),
            'avg_days' => self::avg($s->pluck('days')),
            'reopened' => $s->where('reopen_count', '>', 0)->count(),
            'value' => $s->sum('value'),
        ])->sortByDesc('completed')->values();
    }

    /** Share of completed record searches (verifications excluded) that found a record. */
    private static function recordRate(Collection $searches): ?float
    {
        $records = $searches->where('found_is_good', false);

        return self::rate($records->where('record_found', true)->count(), $records->count());
    }

    public static function avg(Collection $values): ?float
    {
        $values = $values->filter(fn ($v) => $v !== null);

        return $values->isEmpty() ? null : round($values->avg(), 1);
    }

    public static function rate(int $part, int $whole): ?float
    {
        return $whole ? round($part / $whole * 100, 1) : null;
    }
}
