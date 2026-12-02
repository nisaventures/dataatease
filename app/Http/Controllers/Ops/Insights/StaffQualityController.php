<?php

namespace App\Http\Controllers\Ops\Insights;

use App\Http\Controllers\Controller;
use App\Models\StaffUser;
use App\Services\StaffQuality;
use App\Support\Audit;
use App\Support\Csv;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Staff quality and productivity view (OP-23c). */
class StaffQualityController extends Controller
{
    use ResolvesPeriod;

    public function __construct(private StaffQuality $quality) {}

    public function index(Request $request): View
    {
        [$from, $until, $preset] = $this->period($request, 'this_month');

        return view('ops.insights.staff', [
            'rows' => $this->quality->summary($from, $until),
            'from' => $from, 'until' => $until, 'preset' => $preset,
        ]);
    }

    public function show(Request $request, int $staff): View
    {
        $member = StaffUser::withTrashed()->findOrFail($staff);
        [$from, $until, $preset] = $this->period($request, 'this_month');

        return view('ops.insights.staff-show', [
            'member' => $member,
            'detail' => $this->quality->detail($member->id, $from, $until),
            'from' => $from, 'until' => $until, 'preset' => $preset,
        ]);
    }

    public function export(Request $request): StreamedResponse
    {
        [$from, $until] = $this->period($request, 'this_month');
        Audit::event('insights_exported', null, ['table' => 'staff quality', 'from' => $from->toDateString(), 'until' => $until->toDateString()]);

        return Csv::download("staff-quality-{$from->format('Ymd')}-{$until->format('Ymd')}.csv",
            ['Staff member', 'Searches completed', 'By search type', 'Reopened later', 'Findings corrected later', 'Reopened or corrected %', 'Corrections made', 'Avg business days to complete'],
            $this->quality->summary($from, $until)->map(fn ($r) => [
                $r['staff']->name, $r['completed'], $r['by_type']->map(fn ($n, $type) => "{$type}: {$n}")->implode('; '),
                $r['reopened'], $r['corrected'], $r['reopen_rate'], $r['corrections_made'], $r['avg_days'],
            ]));
    }
}
