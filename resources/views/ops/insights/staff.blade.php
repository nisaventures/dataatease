@php
    $q = array_filter(['period' => $preset === 'custom' ? null : $preset, 'from' => $preset === 'custom' ? $from->toDateString() : null, 'until' => $preset === 'custom' ? $until->toDateString() : null]);
    $days = fn ($d) => $d === null ? '—' : number_format($d, 1);
@endphp
<x-layouts.ops title="Staff quality">
    <div class="page-header">
        <div>
            <h1>Staff quality</h1>
            <p>Searches each staff member completed, by type; how many were later reopened or had their findings corrected; and the average business days from the applicant's submission to completion. Never shown to clients.</p>
        </div>
        <div class="page-actions"><a href="{{ route('ops.insights.staff.export', $q) }}" class="btn"><x-icon name="download" /> Export CSV</a></div>
    </div>
    @include('ops.insights._tabs')

    <div class="table-wrap">
        @include('ops.insights._period', ['route' => 'ops.insights.staff'])
        <div class="table-scroll">
            <table class="table">
                <thead><tr><th>Staff member</th><th class="text-right">Completed</th><th>By search type</th><th class="text-right">Reopened later</th><th class="text-right">Corrected later</th><th>Reopen rate</th><th class="text-right">Corrections made</th><th class="text-right">Avg days</th></tr></thead>
                <tbody>
                @forelse ($rows as $r)
                    <tr>
                        <td class="cell-primary"><a href="{{ route('ops.insights.staff.show', ['staff' => $r['staff']->id] + $q) }}">{{ $r['staff']->name }}</a>@unless ($r['staff']->is_active)<span class="cell-sub">Inactive</span>@endunless</td>
                        <td class="text-right num"><strong>{{ number_format($r['completed']) }}</strong></td>
                        <td><div class="type-list">@foreach ($r['by_type']->take(4) as $type => $n)<span class="type-chip">{{ $type }} <strong>{{ $n }}</strong></span>@endforeach @if ($r['by_type']->count() > 4)<span class="small muted">+{{ $r['by_type']->count() - 4 }} more</span>@endif</div></td>
                        <td class="text-right num {{ $r['reopened'] ? 'text-danger' : '' }}">{{ $r['reopened'] }}</td>
                        <td class="text-right num {{ $r['corrected'] ? 'text-danger' : '' }}">{{ $r['corrected'] }}</td>
                        <td><span class="row nowrap"><x-meter :value="$r['reopen_rate'] ?? 0" /> <span class="small num">{{ $r['reopen_rate'] === null ? '—' : number_format($r['reopen_rate'], 1).'%' }}</span></span></td>
                        <td class="text-right num">{{ $r['corrections_made'] }}</td>
                        <td class="text-right num">{{ $days($r['avg_days']) }}</td>
                    </tr>
                @empty
                    <tr><td colspan="8"><div class="empty"><x-icon name="trending" /><h3>No completed searches</h3><p>Nobody completed a search in this period.</p></div></td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
    </div>
</x-layouts.ops>
