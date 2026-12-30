<?php

namespace App\Http\Controllers\Ops;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Portal\DashboardController as PortalDashboard;
use App\Models\AuditLog;
use App\Models\Company;
use App\Models\Order;
use App\Models\OrderMessage;
use App\Models\OrderSearch;
use App\Models\SearchActivity;
use App\Models\StaffUser;
use App\Models\TimeOffRequest;
use App\Support\DashboardLayout;
use App\Support\RecordsFoundPeriod;
use Carbon\CarbonInterface;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\View\View;

/** Operations dashboard (OP-01): volumes, ageing against targets, records found, workload by staff member. */
class DashboardController extends Controller
{
    /** Periods for the client widgets. */
    public const PERIODS = ['30d' => 'Last 30 Days', 'week' => 'Weekly', 'month' => 'Monthly', 'ytd' => 'Year to Date', 'year' => 'Yearly'];

    public function index(Request $request): View
    {
        $period = fn (string $key, string $default) => array_key_exists((string) $request->query($key), self::PERIODS) ? (string) $request->query($key) : $default;
        $periods = ['clients' => $period('clients', '30d'), 'trend' => $period('trend', 'month')];
        $client = $request->integer('client') ? Company::find($request->integer('client')) : null;
        $records = RecordsFoundPeriod::fromDashboard($request);

        $open = Order::whereIn('status', ['requested', 'ongoing'])->with(['searches.product', 'applicant', 'company'])->limit(2000)->get();
        $counts = Order::selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status');

        $workload = StaffUser::where('is_active', true)->orderBy('name')->get()->map(fn (StaffUser $s) => [
            'staff' => $s,
            'open' => OrderSearch::where('assigned_to', $s->id)->whereIn('status', ['requested', 'ongoing'])->count(),
            'completed_week' => SearchActivity::where('staff_user_id', $s->id)->where('action', 'completed')->where('created_at', '>=', now()->startOfWeek())->count(),
        ])->filter(fn ($row) => $row['open'] || $row['completed_week'])->values();

        return view('ops.dashboard', [
            'counts' => $counts,
            'avgDays' => round((float) $open->map->businessDays()->filter(fn ($d) => $d !== null)->avg(), 1),
            'records' => $records,
            'recordsCount' => $records->count(),
            'completedThisMonth' => Order::where('status', 'completed')->where('completed_at', '>=', now()->startOfMonth())->count(),
            'workload' => $workload,
            'periods' => $periods,
            'byClient' => self::byClient($periods['clients']),
            'trendClient' => $client,
            'clients' => Company::orderBy('name')->get(['id', 'name']),
            'trend' => PortalDashboard::ordersOverTime($client, $periods['trend']),
            'activity' => self::groupedActivity(),
            // Round 25 widgets and the person's layout.
            'widgets' => DashboardLayout::for('ops', $request->user('staff')),
            'mySearches' => OrderSearch::where('assigned_to', $request->user('staff')->id)->whereIn('status', ['requested', 'ongoing'])
                ->whereHas('order')->with(['order.applicant', 'product'])->latest('id')->limit(8)->get(),
            'clientMessages' => OrderMessage::where('author_type', 'client_user')->whereNull('read_by_staff_at')
                ->whereHas('order')->with(['order.applicant', 'order.company'])->latest('id')->limit(8)->get(),
            'recentlyCompleted' => Order::where('status', 'completed')->with(['applicant', 'company'])->latest('completed_at')->limit(8)->get(),
            'timeOff' => TimeOffRequest::where('status', 'approved')->whereDate('end_date', '>=', today())->whereDate('start_date', '<=', today()->addDays(7))
                ->with('staff')->orderBy('start_date')->limit(10)->get(),
        ]);
    }

    public static function periodStart(string $period): CarbonInterface
    {
        return match ($period) {
            'week' => now()->startOfWeek(),
            'month' => now()->startOfMonth(),
            'ytd' => now()->startOfYear(),
            'year' => now()->subMonthsNoOverflow(12)->startOfDay(),
            default => now()->subDays(29)->startOfDay(),
        };
    }

    /**
     * Reports (orders) and searches ordered per client since the start of the
     * period, most first. Canceled orders are not counted.
     *
     * @return array{from: CarbonInterface, rows: Collection<int, array{company: Company, reports: int, searches: int}>}
     */
    public static function byClient(string $period): array
    {
        $from = self::periodStart($period);
        $reports = Order::where('created_at', '>=', $from)->where('status', '!=', 'cancelled')
            ->selectRaw('company_id, count(*) as total')->groupBy('company_id')->pluck('total', 'company_id');
        $searches = OrderSearch::query()->join('orders', 'orders.id', '=', 'order_searches.order_id')
            ->whereNull('orders.deleted_at')->where('orders.status', '!=', 'cancelled')->where('order_searches.created_at', '>=', $from)
            ->selectRaw('orders.company_id as company_id, count(*) as total')->groupBy('orders.company_id')->pluck('total', 'company_id');
        $companies = Company::whereIn('id', $reports->keys()->merge($searches->keys())->unique())->get(['id', 'name'])->keyBy('id');

        return ['from' => $from, 'rows' => $companies->map(fn (Company $c) => ['company' => $c, 'reports' => (int) ($reports[$c->id] ?? 0), 'searches' => (int) ($searches[$c->id] ?? 0)])
            ->sortBy(fn ($r) => sprintf('%09d-%09d-%s', 999999999 - $r['reports'], 999999999 - $r['searches'], mb_strtolower($r['company']->name)))->values()];
    }

    /**
     * Recent activity grouped by order: each group is one case (applicant,
     * reference, client) with its latest changes as sub-lines. Activity that
     * is not about an order (sign-ins, settings) is grouped at the end.
     *
     * @return Collection<int, array{order: ?Order, logs: Collection<int, AuditLog>, last: CarbonInterface}>
     */
    public static function groupedActivity(int $orders = 6, int $perOrder = 5): Collection
    {
        $logs = AuditLog::latest('id')->limit(300)->get();
        $byOrder = $logs->whereNotNull('order_id')->groupBy('order_id')->take($orders);
        $cases = Order::withTrashed()->with(['applicant', 'company'])->whereIn('id', $byOrder->keys())->get()->keyBy('id');

        $groups = $byOrder->map(function ($items, $id) use ($cases, $perOrder) {
            $lines = self::collapse($items);

            return ['order' => $cases[$id] ?? null, 'lines' => $lines->take($perOrder), 'more' => max(0, $lines->count() - $perOrder), 'last' => $items->first()->created_at];
        })->filter(fn ($g) => $g['order'])->values();

        $other = $logs->whereNull('order_id');
        if ($other->isNotEmpty()) {
            $groups->push(['order' => null, 'lines' => self::collapse($other)->take($perOrder), 'more' => 0, 'last' => $other->first()->created_at]);
        }

        return $groups;
    }

    /**
     * The same thing done several times ("Report downloaded" by three people) is one line
     * with a count and the people who did it (round 25), shown where it last happened.
     *
     * @return Collection<int, array{log: AuditLog, count: int, actors: list<string>}>
     */
    private static function collapse(Collection $logs): Collection
    {
        return $logs->groupBy(fn (AuditLog $l) => implode('|', [$l->event, $l->auditable_type, $l->product_id, $l->reason]))
            ->map(fn ($same) => ['log' => $same->first(), 'count' => $same->count(), 'actors' => $same->map(fn ($l) => $l->actor_name ?? 'System')->unique()->values()->all()])
            ->sortByDesc(fn ($line) => $line['log']->id)->values();
    }
}
