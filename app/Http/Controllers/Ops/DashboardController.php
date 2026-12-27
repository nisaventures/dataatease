<?php

namespace App\Http\Controllers\Ops;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Order;
use App\Models\OrderSearch;
use App\Models\SearchActivity;
use App\Models\StaffUser;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;
use Illuminate\View\View;

/** Operations dashboard (OP-01): volumes, ageing against targets, records found, workload by staff member. */
class DashboardController extends Controller
{
    public function index(): View
    {
        $open = Order::whereIn('status', ['requested', 'ongoing'])->with(['searches.product', 'applicant', 'company'])->limit(2000)->get();
        $counts = Order::selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status');

        $workload = StaffUser::where('is_active', true)->orderBy('name')->get()->map(fn (StaffUser $s) => [
            'staff' => $s,
            'open' => OrderSearch::where('assigned_to', $s->id)->whereIn('status', ['requested', 'ongoing'])->count(),
            'completed_week' => SearchActivity::where('staff_user_id', $s->id)->where('action', 'completed')->where('created_at', '>=', now()->startOfWeek())->count(),
        ])->filter(fn ($row) => $row['open'] || $row['completed_week'])->values();

        return view('ops.dashboard', [
            'counts' => $counts,
            'overdue' => $open->filter(fn ($o) => $o->ageTone() === 'danger')->sortByDesc(fn ($o) => $o->businessDays())->values(),
            'dueSoon' => $open->filter(fn ($o) => $o->ageTone() === 'warning')->count(),
            'avgDays' => round((float) $open->map->businessDays()->filter(fn ($d) => $d !== null)->avg(), 1),
            'recordsThisMonth' => OrderSearch::where('record_found', true)->whereDoesntHave('product.resultFields', fn ($q) => $q->where('is_record_flag', true)->where('flag_when', 'no'))->where('completed_at', '>=', now()->startOfMonth())->count(),
            'completedThisMonth' => Order::where('status', 'completed')->where('completed_at', '>=', now()->startOfMonth())->count(),
            'workload' => $workload,
            'activity' => self::groupedActivity(),
        ]);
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

        $groups = $byOrder->map(fn ($items, $id) => ['order' => $cases[$id] ?? null, 'logs' => $items->take($perOrder), 'more' => max(0, $items->count() - $perOrder), 'last' => $items->first()->created_at])
            ->filter(fn ($g) => $g['order'])->values();

        $other = $logs->whereNull('order_id')->take($perOrder);
        if ($other->isNotEmpty()) {
            $groups->push(['order' => null, 'logs' => $other, 'more' => 0, 'last' => $other->first()->created_at]);
        }

        return $groups;
    }
}
