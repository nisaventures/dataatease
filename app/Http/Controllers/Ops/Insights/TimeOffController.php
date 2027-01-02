<?php

namespace App\Http\Controllers\Ops\Insights;

use App\Http\Controllers\Controller;
use App\Models\StaffUser;
use App\Models\TimeOffRequest;
use App\Services\Notifier;
use App\Support\DateFormat;
use Carbon\CarbonPeriod;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Time off: every staff member requests time off and sees their own
 * requests; reviewers (staff.manage, the Owner) approve or reject requests
 * and see the days taken by employee, per month or for the year.
 */
class TimeOffController extends Controller
{
    public function index(Request $request): View
    {
        /** @var StaffUser $me */
        $me = $request->user('staff');
        $reviewer = $me->can('time-off.review');
        $year = (int) $request->integer('year', now()->year);
        $year = $year >= 2000 && $year <= 2100 ? $year : now()->year;
        $month = $request->integer('month');
        $month = $month >= 1 && $month <= 12 ? $month : null;
        $takes = $me->takesTimeOff();
        $data = ['me' => $me, 'takes' => $takes, 'reviewer' => $reviewer, 'year' => $year, 'month' => $month];
        if ($takes) {
            $data += ['mine' => TimeOffRequest::where('staff_user_id', $me->id)->latest('start_date')->limit(50)->get()] + $this->myDays($request, $me);
        }

        if ($reviewer) {
            $from = Carbon::create($year, $month ?? 1, 1)->startOfDay();
            $until = $month ? $from->copy()->endOfMonth() : $from->copy()->endOfYear();
            $inPeriod = TimeOffRequest::with('staff', 'reviewer')->fromEmployees()
                ->whereDate('start_date', '<=', $until)->whereDate('end_date', '>=', $from)
                ->when($request->integer('staff'), fn ($q, $id) => $q->where('staff_user_id', $id))
                ->orderBy('start_date')->get();
            $data += [
                'pending' => TimeOffRequest::with('staff')->fromEmployees()->where('status', 'pending')->orderBy('start_date')->get(),
                'requests' => $inPeriod->sortByDesc('start_date')->values(),
                'summary' => $this->summary($inPeriod, $from, $until),
                'staffList' => StaffUser::whoTakeTimeOff()->orderBy('name')->get(['id', 'name', 'is_active']),
                'staffFilter' => $request->integer('staff') ?: null,
            ];
        }

        return view('ops.insights.time-off', $data);
    }

    /** Periods for "My Days Off": this month, year to date, the last 12 months, or a whole year. */
    public const MY_PERIODS = ['month' => 'This Month', 'ytd' => 'Year to Date', 'last12' => 'Last 12 Months'];

    /**
     * The signed-in person's own days off in a period (every staff member sees this).
     *
     * @return array<string, mixed>
     */
    private function myDays(Request $request, StaffUser $me): array
    {
        $choice = (string) $request->query('my', 'ytd');
        $today = Carbon::today();
        [$from, $until, $label] = match (true) {
            $choice === 'month' => [$today->copy()->startOfMonth(), $today->copy()->endOfMonth(), $today->format('F Y')],
            $choice === 'last12' => [$today->copy()->subMonthsNoOverflow(11)->startOfMonth(), $today->copy()->endOfMonth(), 'the last 12 months'],
            ctype_digit($choice) && (int) $choice >= $today->year - 5 && (int) $choice <= $today->year => [Carbon::create((int) $choice, 1, 1), Carbon::create((int) $choice, 12, 31), $choice],
            default => [$today->copy()->startOfYear(), $today->copy()->endOfDay(), $today->year.' so far'],
        };
        if (! isset(self::MY_PERIODS[$choice]) && ! ctype_digit($choice)) {
            $choice = 'ytd';
        }
        $requests = TimeOffRequest::where('staff_user_id', $me->id)->whereIn('status', ['approved', 'pending'])
            ->whereDate('start_date', '<=', $until)->whereDate('end_date', '>=', $from)->get();

        $totals = ['approved' => 0.0, 'pending' => 0.0, 'types' => [], 'months' => []];
        foreach ($requests as $r) {
            foreach (CarbonPeriod::create(max($r->start_date, $from), min($r->end_date, $until)) as $day) {
                if (! TimeOffRequest::isWorkingDay($day)) {
                    continue;
                }
                $d = $r->isHalfDay() ? 0.5 : 1.0;
                if ($r->status === 'pending') {
                    $totals['pending'] += $d;

                    continue;
                }
                $totals['approved'] += $d;
                $totals['types'][$r->reportType()] = ($totals['types'][$r->reportType()] ?? 0) + $d;
                $totals['months'][$day->format('Y-m')] = ($totals['months'][$day->format('Y-m')] ?? 0) + $d;
            }
        }
        $months = [];
        for ($m = $from->copy()->startOfMonth(); $m->lte($until); $m->addMonth()) {
            $months[$m->format('Y-m')] = $m->format('M Y');
        }

        return ['myChoice' => $choice, 'myLabel' => $label, 'myTotals' => $totals, 'myMonths' => $months];
    }

    /**
     * Days per employee in the period: approved by type and by month, pending, rejected.
     *
     * @return list<array<string, mixed>>
     */
    private function summary($requests, Carbon $from, Carbon $until): array
    {
        $rows = [];
        foreach ($requests as $r) {
            $row = $rows[$r->staff_user_id] ??= ['staff' => $r->staff, 'approved' => 0.0, 'pending' => 0.0, 'rejected' => 0, 'types' => [], 'months' => []];
            if ($r->status === 'rejected') {
                $row['rejected']++;
            }
            foreach ($r->daysByMonth() as $ym => $days) {
                if ($ym < $from->format('Y-m') || $ym > $until->format('Y-m')) {
                    continue;
                }
                if ($r->status === 'approved') {
                    $row['approved'] += $days;
                    $row['types'][$r->reportType()] = ($row['types'][$r->reportType()] ?? 0) + $days;
                    $row['months'][(int) substr($ym, 5)] = ($row['months'][(int) substr($ym, 5)] ?? 0) + $days;
                } elseif ($r->status === 'pending') {
                    $row['pending'] += $days;
                }
            }
            $rows[$r->staff_user_id] = $row;
        }

        return collect($rows)->sortBy(fn ($r) => $r['staff']->name)->values()->all();
    }

    public function store(Request $request, Notifier $notifier): RedirectResponse
    {
        abort_unless($request->user('staff')->takesTimeOff(), 403, 'Owners do not request time off.');
        $request->merge(['start_date' => DateFormat::toIso($request->input('start_date')), 'end_date' => DateFormat::toIso($request->input('end_date') ?: $request->input('start_date'))]);
        $data = $request->validate([
            'type' => ['required', Rule::in(array_keys(TimeOffRequest::TYPES))],
            'start_date' => ['required', 'date'],
            'end_date' => ['required', 'date', 'after_or_equal:start_date'],
            'duration' => ['required', Rule::in(array_keys(TimeOffRequest::DURATIONS))],
            'reason' => ['nullable', 'string', 'max:2000'],
        ], [
            'start_date.required' => 'Enter the first day off.',
            'start_date.date' => 'Enter the first day off as '.DateFormat::placeholder().'.',
            'end_date.date' => 'Enter the last day off as '.DateFormat::placeholder().'.',
            'end_date.after_or_equal' => 'The end date cannot be before the start date.',
        ]);
        if ($data['duration'] !== 'full_day' && $data['start_date'] !== $data['end_date']) {
            return back()->withInput()->withErrors(['duration' => 'A half day is a single day: use the same start and end date.']);
        }
        $days = TimeOffRequest::workingDays($data['start_date'], $data['end_date'], $data['duration']);
        if ($days <= 0) {
            return back()->withInput()->withErrors(['start_date' => 'These dates fall on Sundays only, so no time off is needed.']);
        }

        $timeOff = TimeOffRequest::create($data + ['staff_user_id' => $request->user('staff')->id, 'days' => $days, 'status' => 'pending']);
        $notifier->timeOffRequested($timeOff);

        return to_route('ops.time-off.index')->with('status', 'Time off requested ('.self::days($days).'). You will be notified when it is reviewed.');
    }

    public function review(Request $request, int $timeOff, Notifier $notifier): RedirectResponse
    {
        $item = TimeOffRequest::findOrFail($timeOff);
        $data = $request->validate([
            'decision' => ['required', Rule::in(['approved', 'rejected'])],
            'review_note' => ['nullable', 'string', 'max:1000'],
        ]);
        if ($item->status !== 'pending') {
            return back()->with('warning', 'This request has already been '.strtolower(TimeOffRequest::STATUSES[$item->status]).'.');
        }
        $item->update(['status' => $data['decision'], 'review_note' => $data['review_note'] ?? null, 'reviewed_by' => $request->user('staff')->id, 'reviewed_at' => now()]);
        $notifier->timeOffReviewed($item);

        return back()->with('status', 'Time off for '.$item->staff->name.' '.$data['decision'].'.');
    }

    public function cancel(Request $request, int $timeOff): RedirectResponse
    {
        $item = TimeOffRequest::where('staff_user_id', $request->user('staff')->id)->findOrFail($timeOff);
        // Only a request still waiting for review can be withdrawn; approved time off stays (round 26).
        if ($item->status !== 'pending') {
            return back()->with('warning', 'Only a request that is waiting for review can be canceled.');
        }
        $item->update(['status' => 'canceled']);

        return back()->with('status', 'Time off request canceled.');
    }

    public static function days(float $days): string
    {
        $n = rtrim(rtrim(number_format($days, 1), '0'), '.');

        return $n.' '.($days == 1 ? 'day' : 'days');
    }
}
