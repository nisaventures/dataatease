<?php

namespace App\Http\Controllers\Portal;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\ClientUser;
use App\Models\Company;
use App\Models\Document;
use App\Models\Invoice;
use App\Models\Order;
use App\Models\OrderSearch;
use App\Models\OrderStatusHistory;
use App\Models\SystemSetting;
use App\Support\DashboardLayout;
use Carbon\CarbonInterface;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\View\View;

/** Client dashboard (CP-01): counts, recent orders, what needs attention and recent activity. No ETAs (CP-16). */
class DashboardController extends Controller
{
    public function index(Request $request): View
    {
        $user = $request->user('client')->load('company');

        return view('portal.dashboard', ['user' => $user, 'widgets' => DashboardLayout::for('portal', $user)] + self::data($user->company, $request->only(['orders', 'searches']), $user));
    }

    /** Shared with the read-only "View as client" preview. */
    public static function data(Company $company, array $filters = [], ?ClientUser $viewer = null): array
    {
        return [
            'company' => $company,
            'teamSize' => $company->users()->where('is_active', true)->count(),
            'counts' => Order::forCompany($company)->selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status'),
            'recent' => Order::forCompany($company)->with('applicant')->latest('id')->limit(6)->get(),
            'attention' => self::attention($company, $viewer),
            'activity' => self::activity($company),
            'periods' => $periods = ['orders' => self::period($filters['orders'] ?? null), 'searches' => self::period($filters['searches'] ?? null)],
            'ordersOverTime' => self::ordersOverTime($company, $periods['orders']),
            'searchesByType' => self::searchesByType($company, $periods['searches']),
            'reportsReady' => Order::forCompany($company)->where('status', 'completed')->with('applicant')->latest('completed_at')->limit(6)->get(),
            'openInvoices' => Invoice::where('company_id', $company->id)->whereIn('status', ['issued', 'partially_paid'])->orderBy('due_date')->get()
                ->filter(fn ($i) => (float) $i->balance() > 0)->values(),
        ];
    }

    /**
     * Recent activity grouped by order: the orders with the latest activity,
     * each with its newest history lines (the same client-safe lines as the
     * order page: no staff names, no turnaround).
     *
     * @return Collection<int, array{order: Order, lines: Collection, more: int, last: CarbonInterface}>
     */
    public static function activity(Company $company, int $orders = 5, int $perOrder = 4): Collection
    {
        $recentIds = OrderStatusHistory::whereIn('order_id', Order::forCompany($company)->select('id'))->latest('id')->limit(200)->pluck('order_id')
            ->merge(AuditLog::where('company_id', $company->id)->whereNotNull('order_id')->latest('id')->limit(200)->pluck('order_id'))
            ->unique()->take(20);

        return Order::forCompany($company)->whereIn('id', $recentIds)->with(['applicant', 'statusHistory', 'company'])->get()
            ->map(function (Order $order) use ($perOrder) {
                // Repeats ("Report downloaded x4, x3, x2…") show once, as the latest with its count.
                $lines = OrderController::timeline($order)->unique(fn ($l) => preg_replace('/ x\d+$/', '', $l['title']).'|'.($l['detail'] ?? ''))->values();

                return ['order' => $order, 'lines' => $lines->take($perOrder), 'more' => max(0, $lines->count() - $perOrder), 'last' => $lines->first()['at'] ?? $order->updated_at];
            })
            ->sortByDesc(fn ($g) => sprintf('%012d-%012d', $g['last']->getTimestamp(), $g['order']->id))->take($orders)->values();
    }

    private static function period(mixed $value): string
    {
        return array_key_exists((string) $value, self::PERIODS) ? (string) $value : 'month';
    }

    /** Periods offered by the dashboard filters. */
    public const PERIODS = ['week' => 'Weekly', 'month' => 'Monthly', 'ytd' => 'Year to Date', 'year' => 'Yearly'];

    /**
     * Orders placed, as bars (Section 13; counts only, no turnaround, CP-16):
     * weekly = last 8 weeks, monthly = last 12 months, year to date = each
     * month this year, yearly = last 5 years. Cancelled orders are not counted.
     */
    public static function ordersOverTime(?Company $company, string $period = 'month'): Collection
    {
        $now = now();
        [$start, $step, $count, $key, $short, $label] = match ($period) {
            '30d' => [$now->copy()->startOfDay()->subDays(29), 'addDays', 30, 'Y-m-d', 'j', 'D, M j, Y'],
            'week' => [$now->copy()->startOfWeek()->subWeeks(7), 'addWeeks', 8, 'o-W', 'M j', '\W\e\e\k \o\f M j, Y'],
            'ytd' => [$now->copy()->startOfYear(), 'addMonthsNoOverflow', $now->month, 'Y-m', 'M', 'F Y'],
            'year' => [$now->copy()->startOfYear()->subYears(4), 'addYears', 5, 'Y', 'Y', 'Y'],
            default => [$now->copy()->startOfMonth()->subMonthsNoOverflow(11), 'addMonthsNoOverflow', 12, 'Y-m', 'M', 'F Y'],
        };
        $placed = ($company ? Order::forCompany($company) : Order::query())->where('created_at', '>=', $start)->where('status', '!=', 'cancelled')
            ->pluck('created_at')->countBy(fn ($d) => $d->format($key));

        return collect(range(0, $count - 1))->map(function ($i) use ($start, $step, $key, $short, $label, $placed) {
            $d = $start->copy()->{$step}($i);

            return ['label' => $d->format($label), 'short' => $d->format($short), 'placed' => $placed[$d->format($key)] ?? 0];
        });
    }

    /**
     * Searches ordered in the period, by search type, most ordered first:
     * weekly = this week, monthly = this month, year to date, yearly = last 12 months.
     *
     * @return array{rows: Collection<int, array{name: string, count: int}>, total: int, from: CarbonInterface}
     */
    public static function searchesByType(Company $company, string $period = 'month'): array
    {
        $from = match ($period) {
            'week' => now()->startOfWeek(),
            'ytd' => now()->startOfYear(),
            'year' => now()->subMonthsNoOverflow(12)->startOfDay(),
            default => now()->startOfMonth(),
        };
        $rows = OrderSearch::query()->join('orders', 'orders.id', '=', 'order_searches.order_id')
            ->join('products', 'products.id', '=', 'order_searches.product_id')
            ->where('orders.company_id', $company->id)->whereNull('orders.deleted_at')->where('orders.status', '!=', 'cancelled')
            ->where('order_searches.created_at', '>=', $from)
            ->groupBy('products.name')->selectRaw('products.name as name, count(*) as total')
            ->orderByDesc('total')->orderBy('products.name')->get()
            ->map(fn ($r) => ['name' => $r->name, 'count' => (int) $r->total]);

        return ['rows' => $rows, 'total' => $rows->sum('count'), 'from' => $from];
    }

    /**
     * Orders needing the client's action: expired or unopened invitation links,
     * forms to fill on the applicant's behalf, unread messages from Data At Ease.
     *
     * @return Collection<int, array{order: Order, reason: string, tone: string}>
     */
    /** Reasons, in the order they are listed (most urgent first). */
    private const TONE_RANK = ['danger' => 0, 'warning' => 1, 'success' => 2, 'accent' => 3, 'info' => 4];

    /**
     * What needs the client's attention (round 25). Each item has a key; a person can dismiss an
     * item, and it otherwise disappears by itself once resolved (form submitted, file opened,
     * report downloaded…). A new event for the same order is a new key, so it shows again.
     *
     * @return Collection<int, array{key: string, order: Order, reason: string, tone: string, anchor: ?string}>
     */
    public static function attention(Company $company, ?ClientUser $user = null): Collection
    {
        $items = collect();
        $add = fn (string $key, Order $order, string $reason, string $tone, ?string $anchor = null) => $items->push(compact('key', 'order', 'reason', 'tone', 'anchor'));

        // Applications still with the applicant (or with the client, when completing it on their behalf).
        $invited = Order::forCompany($company)->where('status', 'invited')->with(['applicant', 'invitations'])->latest('id')->limit(50)->get();
        foreach ($invited as $order) {
            $link = $order->invitations->first();
            if (! $link && $order->fill_mode === 'client') {
                $releaseOnly = $user && OrderController::awaitingSignedRelease($order, $user);
                $add('behalf:'.$order->id.($releaseOnly ? ':release' : ''), $order, $releaseOnly ? 'Upload the signed Disclosure and Authorization' : 'Form to complete on the applicant\'s behalf', 'info', $releaseOnly ? 'signed-release' : null);
            } elseif ($link && $link->expires_at->isPast()) {
                $add('expired:'.$link->id, $order, 'Invitation link has expired; please resend it', 'danger');
            } elseif ($link && $link->opened_at && $link->opened_at->lt(now()->subDays(3))) {
                $add('stalled:'.$link->id, $order, 'Applicant opened the form more than 3 days ago but has not finished it', 'danger');
            } elseif ($link && $link->created_at->lt(now()->subDay())) {
                $add('waiting:'.$link->id, $order, $link->opened_at ? 'Applicant started the form but has not finished it' : 'Applicant has not opened the form link yet', 'warning');
            }
        }

        // Files Data At Ease shared that nobody at the company has opened yet (last 60 days).
        $opened = AuditLog::where('company_id', $company->id)->where('event', 'document_downloaded')->where('actor_type', 'client')
            ->where('created_at', '>=', now()->subDays(60))->get(['new_values'])->pluck('new_values.document')->filter()->flip();
        $files = Document::where('owner_type', 'order')->whereIn('owner_id', Order::forCompany($company)->select('id'))
            ->where('uploaded_by_type', 'staff_user')->where('created_at', '>=', now()->subDays(60))->visibleToClients()->latest('id')->limit(30)->get();
        $orders = Order::whereIn('id', $files->pluck('owner_id'))->with('applicant')->get()->keyBy('id');
        foreach ($files as $doc) {
            if (! isset($opened[$doc->uuid]) && ($order = $orders->get($doc->owner_id))) {
                $add('file:'.$doc->uuid, $order, 'New file from Data At Ease: '.$doc->original_name, 'accent', 'documents');
            }
        }

        // Reports completed in the last 60 days that nobody at the company has downloaded yet.
        $completed = Order::forCompany($company)->where('status', 'completed')->where('completed_at', '>=', now()->subDays(60))->with('applicant')->latest('completed_at')->limit(30)->get();
        $downloaded = AuditLog::whereIn('order_id', $completed->pluck('id'))->where('event', 'report_downloaded')->where('actor_type', 'client')->pluck('order_id')->flip();
        foreach ($completed as $order) {
            if (! isset($downloaded[$order->id])) {
                $add('report:'.$order->id.':'.$order->completed_at?->getTimestamp(), $order, 'Report completed and ready to download', 'success');
            }
        }

        $dismissed = $user ? array_flip(self::dismissed($user)) : [];

        return $items->reject(fn ($i) => isset($dismissed[$i['key']]))
            ->sortBy(fn ($i) => self::TONE_RANK[$i['tone']] ?? 9, SORT_NUMERIC)->values();
    }

    /** @return list<string> keys this person dismissed */
    public static function dismissed(ClientUser $user): array
    {
        return (array) SystemSetting::get('attention_dismissed.'.$user->id, []);
    }

    /** Hide one item from Needs Your Attention for this person. */
    public function dismiss(Request $request): RedirectResponse|JsonResponse
    {
        $user = $request->user('client');
        $key = (string) $request->validate(['key' => ['required', 'string', 'max:120', 'regex:/^[a-z]+:[A-Za-z0-9:-]+$/']])['key'];
        $keys = array_values(array_unique(array_merge([$key], self::dismissed($user))));
        SystemSetting::put('attention_dismissed.'.$user->id, array_slice($keys, 0, 300));

        return $request->expectsJson() ? response()->json(['dismissed' => true]) : redirect()->to(route('portal.dashboard').'#attention-widget');
    }
}
