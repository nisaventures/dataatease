<x-layouts.ops title="Dashboard">
    <div class="page-header">
        <div>
            <h1>Good {{ now()->hour < 12 ? 'morning' : (now()->hour < 17 ? 'afternoon' : 'evening') }}, {{ strtok(auth('staff')->user()->name, ' ') }}</h1>
            <p>{{ now()->format('l, j F Y') }} · Atlanta time {{ now()->format('g:i A T') }}</p>
        </div>
        <div class="page-actions">
            <a href="{{ route('ops.design-system') }}" class="btn"><x-icon name="palette" /> Design system</a>
        </div>
    </div>

    <div class="grid grid-4 mb-2">
        <div class="card stat">
            <div class="stat-label"><span class="stat-icon tone-accent"><x-icon name="building" /></span> Active clients</div>
            <div class="stat-value">{{ number_format($stats['clients']) }}</div>
            <div class="stat-foot">Client management arrives in Part 2</div>
        </div>
        <div class="card stat">
            <div class="stat-label"><span class="stat-icon tone-info"><x-icon name="users" /></span> Client users</div>
            <div class="stat-value">{{ number_format($stats['clientUsers']) }}</div>
            <div class="stat-foot">Active portal accounts</div>
        </div>
        <div class="card stat">
            <div class="stat-label"><span class="stat-icon tone-success"><x-icon name="shield" /></span> Staff</div>
            <div class="stat-value">{{ number_format($stats['staff']) }}</div>
            <div class="stat-foot">All protected by two-step login</div>
        </div>
        <div class="card stat">
            <div class="stat-label"><span class="stat-icon tone-warning"><x-icon name="activity" /></span> Audit events today</div>
            <div class="stat-value">{{ number_format($stats['eventsToday']) }}</div>
            <div class="stat-foot">Every change is recorded</div>
        </div>
    </div>

    <div class="grid grid-3">
        <section class="card span-2">
            <div class="card-header"><h3>Order pipeline</h3><span class="badge badge-info no-dot">Part 5</span></div>
            <div class="card-body">
                <div class="grid grid-4">
                    @foreach (['invited', 'requested', 'ongoing', 'completed'] as $s)
                        <div class="card stat">
                            <x-status-badge :status="$s" />
                            <div class="stat-value mt-1">0</div>
                        </div>
                    @endforeach
                </div>
                <p class="small muted mt-2 mb-0">Work queues, the case workspace and the days-pending counter are built in Part 5. These tiles will then show live numbers.</p>
            </div>
        </section>

        <section class="card">
            <div class="card-header"><h3>Recent activity</h3></div>
            <div class="card-body">
                @if ($activity->isEmpty())
                    <div class="empty"><x-icon name="activity" /><p>No activity yet.</p></div>
                @else
                    <ul class="list">
                        @foreach ($activity as $log)
                            <li class="list-item">
                                <span class="icon-wrap tone-{{ str_contains($log->event, 'fail') ? 'danger' : 'accent' }}"><x-icon :name="str_contains($log->event, 'login') ? 'key' : 'activity'" /></span>
                                <div>
                                    <div class="small"><strong>{{ $log->actor_name ?? 'Someone' }}</strong> · {{ str_replace('_', ' ', $log->event) }}</div>
                                    <div class="xsmall muted">{{ $log->created_at->diffForHumans() }} · {{ $log->ip_address }}</div>
                                </div>
                            </li>
                        @endforeach
                    </ul>
                @endif
            </div>
        </section>
    </div>
</x-layouts.ops>
