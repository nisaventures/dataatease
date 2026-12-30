@forelse ($timeOff as $off)
    <div class="row-between small widget-row">
        <span><strong>{{ $off->staff?->name }}</strong><span class="muted"> · {{ \App\Models\TimeOffRequest::TYPES[$off->type] ?? ucfirst($off->type) }}</span></span>
        <span class="muted nowrap">{{ $off->start_date->appDate() }}@if (! $off->end_date->isSameDay($off->start_date)) – {{ $off->end_date->appDate() }}@endif</span>
    </div>
@empty
    <div class="empty"><x-icon name="calendar" /><p>Nobody is off in the next 7 days.</p></div>
@endforelse
