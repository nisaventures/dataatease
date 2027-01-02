@php
    $q = array_filter(['period' => $preset === 'custom' ? null : $preset, 'from' => $preset === 'custom' ? $from->toDateString() : null, 'until' => $preset === 'custom' ? $until->toDateString() : null]);
    $days = fn ($d) => $d === null ? '—' : number_format($d, 1);
    $d = $detail;
@endphp
<x-layouts.ops :title="$member->name.' – Staff quality'">
    <nav class="breadcrumbs" aria-label="Breadcrumb"><a href="{{ route('ops.insights.staff', $q) }}">Team Management</a><span aria-hidden="true">/</span><span>{{ $member->name }}</span></nav>
    <div class="page-header">
        <div><h1>{{ $member->name }}</h1><p>Quality and productivity for the chosen period.</p></div>
        <div class="page-actions">@can('audit.view')<a href="{{ route('ops.activity.index', ['actor' => 'staff:'.$member->id, 'from' => $from->toDateString(), 'until' => $until->toDateString()]) }}" class="btn"><x-icon name="activity" /> Their Activity</a>@endcan</div>
    </div>

    <div class="table-wrap mb-2">@include('ops.insights._period', ['route' => 'ops.insights.staff.show', 'routeParams' => ['staff' => $member->id]])</div>

    <div class="grid grid-4 mb-2">
        <div class="card stat"><div class="stat-label"><span class="stat-icon tone-success"><x-icon name="check-circle" /></span> Completed</div><div class="stat-value num">{{ number_format($d['completed']) }}</div><div class="stat-foot">searches</div></div>
        <div class="card stat"><div class="stat-label"><span class="stat-icon tone-danger"><x-icon name="refresh" /></span> Reopened later</div><div class="stat-value num">{{ $d['reopened'] }}</div><div class="stat-foot">{{ $d['corrected'] }} with findings corrected</div></div>
        <div class="card stat"><div class="stat-label"><span class="stat-icon tone-info"><x-icon name="form" /></span> Corrections made</div><div class="stat-value num">{{ $d['corrections_made'] }}</div><div class="stat-foot">edits to completed findings</div></div>
        <div class="card stat"><div class="stat-label"><span class="stat-icon tone-accent"><x-icon name="clock" /></span> Avg business days</div><div class="stat-value num">{{ $days($d['avg_days']) }}</div><div class="stat-foot">submission to completion</div></div>
    </div>

    <div class="table-wrap mb-2">
        <div class="table-toolbar"><strong>By search type</strong></div>
        <div class="table-scroll">
            <table class="table">
                <thead><tr><th>Search Type</th><th class="text-right">Completed</th><th class="text-right">Reopened Later</th><th class="text-right">Corrected Later</th><th class="text-right">Avg Business Days</th></tr></thead>
                <tbody>
                @forelse ($d['by_type'] as $r)
                    <tr><td class="cell-primary">{{ $r['name'] }}</td><td class="text-right num">{{ $r['completed'] }}</td><td class="text-right num">{{ $r['reopened'] }}</td><td class="text-right num">{{ $r['corrected'] }}</td><td class="text-right num">{{ $days($r['avg_days']) }}</td></tr>
                @empty
                    <tr><td colspan="5"><div class="empty"><x-icon name="box" /><p>No searches completed in this period.</p></div></td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
    </div>

    <div class="table-wrap">
        <div class="table-toolbar"><strong>Reopened or corrected afterwards</strong><span class="small muted">Searches this person completed that someone later reopened or corrected</span></div>
        <div class="table-scroll">
            <table class="table">
                <thead><tr><th>Order ID</th><th>Search</th><th>Completed</th><th>What Happened</th><th>Reason</th></tr></thead>
                <tbody>
                @forelse ($d['issues'] as $i)
                    <tr>
                        <td class="nowrap"><a href="{{ route('ops.cases.show', $i['uuid']) }}">{{ $i['reference'] }}</a></td>
                        <td>{{ $i['search'] }}</td>
                        <td class="nowrap">{{ $i['completed_at']->appDate() }}</td>
                        <td>{{ $i['what'] }}<span class="cell-sub">{{ $i['when']->appDate() }}</span></td>
                        <td class="small">{{ $i['reason'] ?? '—' }}</td>
                    </tr>
                @empty
                    <tr><td colspan="5"><div class="empty"><x-icon name="check-circle" /><p>Nothing reopened or corrected.</p></div></td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
    </div>
</x-layouts.ops>
