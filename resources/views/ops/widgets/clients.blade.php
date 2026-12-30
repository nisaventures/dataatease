@php
    $periodText = ['30d' => 'Last 30 days', 'week' => 'This week', 'month' => 'This month', 'ytd' => 'Year to date', 'year' => 'Last 12 months'];
    $maxReports = max(1, (int) $byClient['rows']->max('reports'));
    $maxSearches = max(1, (int) $byClient['rows']->max('searches'));
    $top = $byClient['rows']->take(10);
@endphp
<p class="small muted mt-0">{{ $periodText[$periods['clients']] }} (since {{ $byClient['from']->appDate() }}) · {{ number_format($byClient['rows']->sum('reports')) }} {{ str('report')->plural($byClient['rows']->sum('reports')) }} · {{ number_format($byClient['rows']->sum('searches')) }} {{ str('search')->plural($byClient['rows']->sum('searches')) }}</p>
@if ($top->isEmpty())
    <div class="empty"><x-icon name="building" /><p>No orders in this period.</p></div>
@else
    <table class="client-bars">
        <thead><tr><th scope="col">Client</th><th scope="col">Reports</th><th scope="col">Searches</th></tr></thead>
        <tbody>
            @foreach ($top as $row)
                <tr>
                    <th scope="row"><a href="{{ route('ops.clients.show', $row['company']) }}">{{ $row['company']->name }}</a></th>
                    <td><span class="hbar-track" aria-hidden="true"><span class="w-{{ (int) (round($row['reports'] / $maxReports * 20) * 5) }}"></span></span><span class="num">{{ number_format($row['reports']) }}</span></td>
                    <td><span class="hbar-track is-alt" aria-hidden="true"><span class="w-{{ (int) (round($row['searches'] / $maxSearches * 20) * 5) }}"></span></span><span class="num">{{ number_format($row['searches']) }}</span></td>
                </tr>
            @endforeach
        </tbody>
    </table>
    @if ($byClient['rows']->count() > 10)<p class="xsmall muted mb-0 mt-1">The 10 clients with the most reports are shown; {{ $byClient['rows']->count() - 10 }} more ordered in this period.</p>@endif
@endif
