@forelse ($activity as $group)
    <div class="activity-group">
        <div class="activity-group-head">
            @if ($group['order'])
                <a href="{{ route('ops.cases.show', $group['order']) }}"><strong>{{ $group['order']->applicant?->fullName() }}</strong></a>
                <span class="small muted">{{ $group['order']->reference }} · {{ $group['order']->company?->name }}</span>
            @else
                <strong>Sign-ins and settings</strong>
            @endif
            <span class="xsmall muted activity-group-time">{{ $group['last']->diffForHumans() }}</span>
        </div>
        <ul class="activity-sublist">
            @foreach ($group['lines'] as $line)
                @php
                    $log = $line['log'];
                    $people = count($line['actors']) > 3
                        ? implode(', ', array_slice($line['actors'], 0, 2)).' and '.(count($line['actors']) - 2).' others'
                        : \Illuminate\Support\Arr::join($line['actors'], ', ', ' and ');
                    $when = $log->created_at->isToday() ? $log->created_at->format('g:i A') : $log->created_at->appDateTime();
                @endphp
                <li>
                    <span class="small"><strong>{{ \App\Support\ActivityLabels::event($log->event) }}{{ \App\Support\Text::times($line['count']) }}</strong>@if ($log->auditable_type && $log->auditable_type !== 'order') · {{ \App\Support\ActivityLabels::record($log->auditable_type) }}@endif
                    @if ($log->product_id && ($p = \App\Models\Product::withTrashed()->find($log->product_id)) && $log->auditable_type !== 'product') · {{ $p->name }}@endif</span>
                    <span class="xsmall muted">{{ $people }} · {{ $line['count'] > 1 ? 'Latest '.$when : $when }}@if ($log->reason) · {{ \Illuminate\Support\Str::limit($log->reason, 60) }}@endif</span>
                </li>
            @endforeach
            @if ($group['more'])<li class="xsmall muted activity-more">+ {{ $group['more'] }} more @if ($group['order'])· <a href="{{ route('ops.cases.show', [$group['order'], 'tab' => 'history']) }}">See the case history</a>@endif</li>@endif
        </ul>
    </div>
@empty
    <p class="muted mb-0">No activity yet.</p>
@endforelse
