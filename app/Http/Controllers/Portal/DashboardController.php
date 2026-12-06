<?php

namespace App\Http\Controllers\Portal;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Company;
use App\Models\Invoice;
use App\Models\Order;
use App\Models\OrderStatusHistory;
use App\Support\Features;
use App\Support\Money;
use Carbon\CarbonInterface;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\View\View;

/** Client dashboard (CP-01): counts, recent orders, what needs attention and recent activity. No ETAs (CP-16). */
class DashboardController extends Controller
{
    public function index(Request $request): View
    {
        $user = $request->user('client')->load('company');

        return view('portal.dashboard', ['user' => $user] + self::data($user->company));
    }

    /** Shared with the read-only "View as client" preview. */
    public static function data(Company $company): array
    {
        return [
            'company' => $company,
            'teamSize' => $company->users()->where('is_active', true)->count(),
            'counts' => Order::forCompany($company)->selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status'),
            'recent' => Order::forCompany($company)->with('applicant')->latest('id')->limit(6)->get(),
            'attention' => self::attention($company),
            'activity' => self::activity($company),
            'pipeline' => self::pipeline($company),
            'spend' => self::spend($company),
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
                $lines = OrderController::timeline($order);

                return ['order' => $order, 'lines' => $lines->take($perOrder), 'more' => max(0, $lines->count() - $perOrder), 'last' => $lines->first()['at'] ?? $order->updated_at];
            })
            ->sortByDesc(fn ($g) => sprintf('%012d-%012d', $g['last']->getTimestamp(), $g['order']->id))->take($orders)->values();
    }

    /** Orders placed and completed in each of the last six months (Section 13). Counts only: no turnaround (CP-16). */
    public static function pipeline(Company $company): Collection
    {
        $start = now()->subMonthsNoOverflow(5)->startOfMonth();
        $placed = Order::forCompany($company)->where('created_at', '>=', $start)->where('status', '!=', 'cancelled')->pluck('created_at')->countBy(fn ($d) => $d->format('Y-m'));
        $completed = Order::forCompany($company)->where('completed_at', '>=', $start)->where('status', 'completed')->pluck('completed_at')->countBy(fn ($d) => $d->format('Y-m'));

        return collect(range(0, 5))->map(function ($i) use ($start, $placed, $completed) {
            $m = $start->copy()->addMonthsNoOverflow($i);

            return ['label' => $m->format('F Y'), 'short' => $m->format('M'), 'placed' => $placed[$m->format('Y-m')] ?? 0, 'completed' => $completed[$m->format('Y-m')] ?? 0];
        });
    }

    /** Spend summary from issued invoices: this year, open balance and the last six months (Section 13). */
    public static function spend(Company $company): array
    {
        $start = now()->subMonthsNoOverflow(5)->startOfMonth();
        $issued = Invoice::issued()->where('company_id', $company->id)->get(['id', 'type', 'status', 'issue_date', 'due_date', 'total', 'amount_paid']);
        $byMonth = $issued->filter(fn ($i) => $i->issue_date && $i->issue_date->gte($start))->groupBy(fn ($i) => $i->issue_date->format('Y-m'))->map(fn ($g) => $g->sum(fn ($i) => Money::cents($i->total)));

        return [
            'year' => $issued->filter(fn ($i) => $i->issue_date?->year === now()->year)->sum(fn ($i) => Money::cents($i->total)),
            'outstanding' => $issued->where('type', 'invoice')->whereIn('status', ['issued', 'partially_paid'])->sum(fn ($i) => Money::cents($i->balance())),
            'overdue' => $issued->where('type', 'invoice')->filter(fn ($i) => $i->isOverdue())->count(),
            'months' => collect(range(0, 5))->map(function ($i) use ($start, $byMonth) {
                $m = $start->copy()->addMonthsNoOverflow($i);

                return ['label' => $m->format('F Y'), 'short' => $m->format('M'), 'invoiced' => max(0, $byMonth[$m->format('Y-m')] ?? 0)];
            }),
        ];
    }

    /**
     * Orders needing the client's action: expired or unopened invitation links,
     * forms to fill on the applicant's behalf, unread messages from Data@Ease.
     *
     * @return Collection<int, array{order: Order, reason: string, tone: string}>
     */
    public static function attention(Company $company): Collection
    {
        $items = collect();
        $invited = Order::forCompany($company)->where('status', 'invited')->with(['applicant', 'invitations'])->latest('id')->limit(50)->get();
        foreach ($invited as $order) {
            $link = $order->invitations->first();
            if (! $link && $order->fill_mode === 'client') {
                $items->push(['order' => $order, 'reason' => 'Form to complete on the applicant\'s behalf', 'tone' => 'info']);
            } elseif ($link && $link->expires_at->isPast()) {
                $items->push(['order' => $order, 'reason' => 'Invitation link expired: resend it', 'tone' => 'danger']);
            } elseif ($link && ! $link->opened_at && $link->created_at->lt(now()->subDays(3))) {
                $items->push(['order' => $order, 'reason' => 'Applicant has not opened the link yet', 'tone' => 'warning']);
            }
        }

        $unread = ! Features::clientMessages() ? collect() : Order::forCompany($company)
            ->whereHas('messages', fn ($m) => $m->where('author_type', 'staff_user')->whereNull('read_by_client_at'))
            ->with('applicant')->limit(20)->get();
        foreach ($unread as $order) {
            $items->push(['order' => $order, 'reason' => 'New message from Data@Ease', 'tone' => 'accent']);
        }

        return $items->take(10);
    }
}
