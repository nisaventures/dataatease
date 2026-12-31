@if ($offView === 'pto')
@php $fmtDays = fn ($d) => rtrim(rtrim(number_format($d, 1), '0'), '.'); @endphp
    <p class="small muted mt-0">{{ $ptoPeriod === 'year' ? now()->year : now()->format('F Y') }} · Approved days, working days only · {{ $fmtDays($ptoBalance->sum('total')) }} {{ $ptoBalance->sum('total') == 1 ? 'day' : 'days' }} in total</p>
    @if ($ptoBalance->isEmpty())
        <div class="empty"><x-icon name="calendar" /><p>No active employees.</p></div>
    @else
        <div class="pto-scroll">
            <table class="table table-compact pto-table">
                <thead><tr><th scope="col">Employee</th>@foreach (\App\Models\TimeOffRequest::TYPES as $label)<th scope="col" class="num">{{ $label }}</th>@endforeach<th scope="col" class="num">Total</th></tr></thead>
                <tbody>
                    @foreach ($ptoBalance as $row)
                        <tr>
                            <td class="pto-name">{{ $row['staff']->name }}</td>
                            @foreach (array_keys(\App\Models\TimeOffRequest::TYPES) as $type)<td class="num">{{ $row['types'][$type] ? $fmtDays($row['types'][$type]) : '—' }}</td>@endforeach
                            <td class="num"><strong>{{ $fmtDays($row['total']) }}</strong></td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif
    <p class="xsmall muted mb-0 mt-1"><a href="{{ route('ops.time-off.index') }}">Open Time Off</a> for requests and details by month.</p>
@else
@forelse ($timeOff as $off)
    <div class="row-between small widget-row">
        <span><strong>{{ $off->staff?->name }}</strong><span class="muted"> · {{ \App\Models\TimeOffRequest::TYPES[$off->type] ?? ucfirst($off->type) }}</span></span>
        <span class="muted nowrap">{{ $off->start_date->appDate() }}@if (! $off->end_date->isSameDay($off->start_date)) – {{ $off->end_date->appDate() }}@endif</span>
    </div>
@empty
    <div class="empty"><x-icon name="calendar" /><p>Nobody is off in the next 7 days.</p></div>
@endforelse
@endif
