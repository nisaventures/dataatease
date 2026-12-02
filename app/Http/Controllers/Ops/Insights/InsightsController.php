<?php

namespace App\Http\Controllers\Ops\Insights;

use App\Http\Controllers\Controller;
use App\Models\Company;
use App\Services\Insights;
use App\Support\Audit;
use App\Support\Csv;
use App\Support\Money;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Management dashboard (Section 13): orders and revenue by client, search type and month; turnaround; record-found rates. */
class InsightsController extends Controller
{
    use ResolvesPeriod;

    public function __construct(private Insights $insights) {}

    public function overview(Request $request): View
    {
        [$from, $until, $preset] = $this->period($request);
        $companyId = $request->integer('client') ?: null;

        return view('ops.insights.overview', [
            'report' => $this->insights->report($from, $until, $companyId),
            'from' => $from, 'until' => $until, 'preset' => $preset,
            'clients' => Company::orderBy('name')->get(['id', 'name']),
            'client' => $companyId ? Company::find($companyId) : null,
        ]);
    }

    public function export(Request $request, string $table): StreamedResponse
    {
        [$from, $until] = $this->period($request);
        $companyId = $request->integer('client') ?: null;
        $report = $this->insights->report($from, $until, $companyId);
        Audit::event('insights_exported', null, ['table' => $table, 'from' => $from->toDateString(), 'until' => $until->toDateString(), 'client' => $companyId]);

        $money = fn (int $cents) => Money::decimal($cents);
        $name = "insights-{$table}-{$from->format('Ymd')}-{$until->format('Ymd')}.csv";

        return match ($table) {
            'clients' => Csv::download($name,
                ['Client', 'Orders placed', 'Orders completed', 'Searches completed', 'Avg business days (order)', 'Record found %', 'Value of completed work', 'Invoiced (net)'],
                $report['clients']->map(fn ($r) => [$r['name'], $r['placed'], $r['completed'], $r['searches'], $r['avg_days'], $r['record_rate'], $money($r['value']), $money($r['invoiced'])])),
            'products' => Csv::download($name,
                ['Search type', 'Completed', 'Records found', 'Record found %', 'Avg business days', 'Reopened', 'Value'],
                $report['products']->map(fn ($r) => [$r['name'], $r['completed'], $r['records'], $r['record_rate'], $r['avg_days'], $r['reopened'], $money($r['value'])])),
            default => Csv::download($name,
                ['Month', 'Orders placed', 'Orders completed', 'Searches completed', 'Avg business days (order)', 'Record found %', 'Value of completed work', 'Invoiced (net)'],
                $report['months']->map(fn ($r) => [$r['month'], $r['placed'], $r['completed'], $r['searches'], $r['avg_days'], $r['record_rate'], $money($r['value']), $money($r['invoiced'])])),
        };
    }
}
