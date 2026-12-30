@forelse ($activity as $group)
    <div class="activity-group">
        <div class="activity-group-head">
            <a href="{{ empty($portalPreview) ? route('portal.orders.show', $group['order']) : '#main' }}"><strong>{{ $group['order']->applicant?->fullName() }}</strong></a>
            <span class="small muted">{{ $group['order']->reference }}</span>
            <x-status-badge :status="$group['order']->status" />
            <span class="xsmall muted activity-group-time">{{ $group['last']->diffForHumans() }}</span>
        </div>
        <ul class="activity-sublist">
            @foreach ($group['lines'] as $line)
                <li><span class="small"><strong>{{ $line['title'] }}</strong>@if ($line['detail']) · {{ $line['detail'] }}@endif</span><span class="xsmall muted">{{ $line['at']->appDateTime() }}</span></li>
            @endforeach
            @if ($group['more'] && empty($portalPreview))<li class="xsmall activity-more"><a href="{{ route('portal.orders.show', $group['order']) }}#history">+ {{ $group['more'] }} earlier · Full history</a></li>@endif
        </ul>
    </div>
@empty
    <p class="muted mb-0">No activity yet.</p>
@endforelse
