<?php

namespace App\Http\Controllers\Ops;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Order;
use App\Models\OrderSearch;
use App\Models\SearchActivity;
use App\Models\StaffUser;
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
            'recordsThisMonth' => OrderSearch::where('record_found', true)->where('completed_at', '>=', now()->startOfMonth())->count(),
            'completedThisMonth' => Order::where('status', 'completed')->where('completed_at', '>=', now()->startOfMonth())->count(),
            'workload' => $workload,
            'activity' => AuditLog::latest('id')->limit(8)->get(),
        ]);
    }
}
