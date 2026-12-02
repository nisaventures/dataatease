@php
    use App\Support\Money;
    $k = $report['kpis'];
    $q = array_filter(['period' => $preset === 'custom' ? null : $preset, 'from' => $preset === 'custom' ? $from->toDateString() : null, 'until' => $preset === 'custom' ? $until->toDateString() : null, 'client' => $client?->id]);
    $days = fn ($d) => $d === null ? '—' : number_format($d, 1);
    $pct = fn ($p) => $p === null ? '—' : number_format($p, 1).'%';
    $usd = fn (int $c) => Money::format(Money::decimal($c));
@endphp
<x-layouts.ops title="Insights">
    <div class="page-header">
        <div>
            <h1>Insights</h1>
            <p>Orders, value and turnaround by client, search type and month. Turnaround is in business days from the applicant's submission (weekends and holidays excluded). Staff only — never shown to clients.</p>
        </div>
    </div>
    @include('ops.insights._tabs')

    <div class="table-wrap mb-2">
        @include('ops.insights._period', ['route' => 'ops.insights.overview', 'extra' => ['client' => $client?->id]])
        <form class="table-toolbar" method="GET" action="{{ route('ops.insights.overview') }}" data-no-loading>
            @foreach (array_diff_key($q, ['client' => 1]) as $key => $v)<input type="hidden" name="{{ $key }}" value="{{ $v }}">@endforeach
            <label class="sr-only" for="client">Client</label>
            <select id="client" name="client" class="select" data-autosubmit-select>
                <option value="">All clients</option>
                @foreach ($clients as $c)<option value="{{ $c->id }}" @selected($client?->id === $c->id)>{{ $c->name }}</option>@endforeach
            </select>
            @if ($client)<span class="small muted">Showing {{ $client->name }} only</span>@endif
        </form>
    </div>

    <div class="grid grid-4 mb-2">
        <div class="card stat"><div class="stat-label"><span class="stat-icon tone-info"><x-icon name="inbox" /></span> Orders placed</div><div class="stat-value num">{{ number_format($k['placed']) }}</div><div class="stat-foot">{{ number_format($k['completed_orders']) }} completed · {{ number_format($k['completed_searches']) }} searches</div></div>
        <div class="card stat"><div class="stat-label"><span class="stat-icon tone-accent"><x-icon name="clock" /></span> Avg turnaround</div><div class="stat-value num">{{ $days($k['avg_days']) }}<span class="small muted"> business days</span></div><div class="stat-foot">Submission to completed report</div></div>
        <div class="card stat"><div class="stat-label"><span class="stat-icon tone-warning"><x-icon name="alert" /></span> Records found</div><div class="stat-value num">{{ $pct($k['record_rate']) }}</div><div class="stat-foot">of completed searches · {{ number_format($k['reopened']) }} reopened</div></div>
        <div class="card stat"><div class="stat-label"><span class="stat-icon tone-success"><x-icon name="receipt" /></span> Value of completed work</div><div class="stat-value num">{{ $usd($k['value']) }}</div><div class="stat-foot">Invoiced (net): {{ $usd($k['invoiced']) }}</div></div>
    </div>

    <div class="grid grid-2 mb-2">
        <div class="card chart-card">
            <div class="card-header"><h2>Orders by month</h2></div>
            <div class="card-body">
                <x-chart :rows="$report['months']" :bars="['placed' => 'Placed', 'completed' => 'Completed']" :line="['avg_days' => 'Avg business days']" line-suffix=" days"
                         summary="Orders placed and completed per month, with average turnaround. The monthly table below has the same figures." />
            </div>
        </div>
        <div class="card chart-card">
            <div class="card-header"><h2>Value by month</h2></div>
            <div class="card-body">
                <x-chart :rows="$report['months']" :bars="['value' => 'Completed work', 'invoiced' => 'Invoiced']" :money="true"
                         summary="Value of completed work and net invoiced per month. The monthly table below has the same figures." />
            </div>
        </div>
    </div>

    <div class="table-wrap mb-2">
        <div class="table-toolbar"><strong>By client</strong><a href="{{ route('ops.insights.export', ['table' => 'clients'] + $q) }}" class="btn btn-sm"><x-icon name="download" /> CSV</a></div>
        <div class="table-scroll">
            <table class="table">
                <thead><tr><th>Client</th><th class="text-right">Placed</th><th class="text-right">Completed</th><th class="text-right">Searches</th><th class="text-right">Avg days</th><th class="text-right">Records found</th><th class="text-right">Completed work</th><th class="text-right">Invoiced</th></tr></thead>
                <tbody>
                @forelse ($report['clients'] as $r)
                    <tr>
                        <td class="cell-primary"><a href="{{ route('ops.insights.overview', ['client' => $r['id']] + array_diff_key($q, ['client' => 1])) }}">{{ $r['name'] }}</a></td>
                        <td class="text-right num">{{ number_format($r['placed']) }}</td>
                        <td class="text-right num">{{ number_format($r['completed']) }}</td>
                        <td class="text-right num">{{ number_format($r['searches']) }}</td>
                        <td class="text-right num">{{ $days($r['avg_days']) }}</td>
                        <td class="text-right num">{{ $pct($r['record_rate']) }}</td>
                        <td class="text-right num">{{ $usd($r['value']) }}</td>
                        <td class="text-right num">{{ $usd($r['invoiced']) }}</td>
                    </tr>
                @empty
                    <tr><td colspan="8"><div class="empty"><x-icon name="chart" /><p>No orders in this period.</p></div></td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
    </div>

    <div class="table-wrap mb-2">
        <div class="table-toolbar"><strong>By search type</strong><a href="{{ route('ops.insights.export', ['table' => 'products'] + $q) }}" class="btn btn-sm"><x-icon name="download" /> CSV</a></div>
        <div class="table-scroll">
            <table class="table">
                <thead><tr><th>Search type</th><th class="text-right">Completed</th><th class="text-right">Records found</th><th>Record-found rate</th><th class="text-right">Avg days</th><th class="text-right">Reopened</th><th class="text-right">Value</th></tr></thead>
                <tbody>
                @forelse ($report['products'] as $r)
                    <tr>
                        <td class="cell-primary">{{ $r['name'] }}</td>
                        <td class="text-right num">{{ number_format($r['completed']) }}</td>
                        <td class="text-right num">{{ number_format($r['records']) }}</td>
                        <td><span class="row nowrap"><x-meter :value="$r['record_rate'] ?? 0" /> <span class="small num">{{ $pct($r['record_rate']) }}</span></span></td>
                        <td class="text-right num">{{ $days($r['avg_days']) }}</td>
                        <td class="text-right num">{{ number_format($r['reopened']) }}</td>
                        <td class="text-right num">{{ $usd($r['value']) }}</td>
                    </tr>
                @empty
                    <tr><td colspan="7"><div class="empty"><x-icon name="box" /><p>No completed searches in this period.</p></div></td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
    </div>

    <div class="table-wrap">
        <div class="table-toolbar"><strong>By month</strong><a href="{{ route('ops.insights.export', ['table' => 'months'] + $q) }}" class="btn btn-sm"><x-icon name="download" /> CSV</a></div>
        <div class="table-scroll">
            <table class="table">
                <thead><tr><th>Month</th><th class="text-right">Placed</th><th class="text-right">Completed</th><th class="text-right">Searches</th><th class="text-right">Avg days</th><th class="text-right">Records found</th><th class="text-right">Completed work</th><th class="text-right">Invoiced</th></tr></thead>
                <tbody>
                @foreach ($report['months']->reverse() as $r)
                    <tr>
                        <td class="cell-primary nowrap">{{ $r['label'] }}</td>
                        <td class="text-right num">{{ number_format($r['placed']) }}</td>
                        <td class="text-right num">{{ number_format($r['completed']) }}</td>
                        <td class="text-right num">{{ number_format($r['searches']) }}</td>
                        <td class="text-right num">{{ $days($r['avg_days']) }}</td>
                        <td class="text-right num">{{ $pct($r['record_rate']) }}</td>
                        <td class="text-right num">{{ $usd($r['value']) }}</td>
                        <td class="text-right num">{{ $usd($r['invoiced']) }}</td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        </div>
    </div>
</x-layouts.ops>
