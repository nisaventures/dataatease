@php
    use App\Support\ActivityLabels;
    use App\Http\Controllers\Ops\Insights\ActivityController as Explorer;
    $active = count(array_filter($filters, fn ($v) => $v !== null && $v !== ''));
    $tones = ['additions' => 'badge-completed', 'edits' => 'badge-info', 'deletions' => 'badge-requested', 'status' => 'badge-accent', 'views' => 'badge-invited', 'security' => 'badge-ongoing'];
@endphp
<x-layouts.ops title="Activity Explorer">
    <div class="page-header">
        <div>
            <h1>{{ auth('staff')->user()->can('staff-quality.view') ? 'Team Management' : 'Activity Explorer' }}</h1>
            <p>Every addition, edit, deletion, status change, view, and download across the system, showing who made the change, when, the old and new values, and the reason. Entries can never be changed or removed.</p>
        </div>
        <div class="page-actions">
            <a href="{{ route('ops.activity.export', request()->query()) }}" class="btn"><x-icon name="download" /> Export CSV</a>
        </div>
    </div>
    @can('staff-quality.view')@include('ops.insights._tabs')@endcan
    <div class="table-wrap">
        <form class="table-toolbar" method="GET" action="{{ route('ops.activity.index') }}" data-no-loading data-live-search="#activity-results">
            <div class="row">
                <label class="search-box"><span class="sr-only">Search Reason, Person or IP Address</span><x-icon name="search" class="icon" /><input type="search" name="q" value="{{ $filters['q'] ?? '' }}" class="input" placeholder="Reason, person or IP address"></label>
                <label class="sr-only" for="action">Action</label>
                <select id="action" name="action" class="select" data-autosubmit-select>
                    <option value="">All actions</option>
                    <optgroup label="Kinds of action">
                        @foreach (ActivityLabels::GROUPS as $key => [$label])<option value="group:{{ $key }}" @selected(($filters['action'] ?? '') === 'group:'.$key)>{{ $label }}</option>@endforeach
                        <option value="group:other" @selected(($filters['action'] ?? '') === 'group:other')>Other</option>
                    </optgroup>
                    <optgroup label="One action">
                        @foreach ($events as $event)<option value="{{ $event }}" @selected(($filters['action'] ?? '') === $event)>{{ ActivityLabels::event($event) }}</option>@endforeach
                    </optgroup>
                </select>
                <label class="sr-only" for="actor">Done By</label>
                <select id="actor" name="actor" class="select" data-autosubmit-select>
                    <option value="">Anyone</option>
                    <optgroup label="Kind of user">
                        <option value="staff" @selected(($filters['actor'] ?? '') === 'staff')>Any Data At Ease staff</option>
                        <option value="client" @selected(($filters['actor'] ?? '') === 'client')>Any client user</option>
                        <option value="applicant" @selected(($filters['actor'] ?? '') === 'applicant')>Applicants</option>
                        <option value="system" @selected(($filters['actor'] ?? '') === 'system')>System (scheduled tasks)</option>
                    </optgroup>
                    <optgroup label="Staff member">
                        @foreach ($staff as $s)<option value="staff:{{ $s->id }}" @selected(($filters['actor'] ?? '') === 'staff:'.$s->id)>{{ $s->name }}</option>@endforeach
                    </optgroup>
                </select>
            </div>
            <details class="filters w-full" @if ($active > (isset($filters['q']) ? 1 : 0) + (isset($filters['action']) ? 1 : 0) + (isset($filters['actor']) ? 1 : 0)) open @endif>
                <summary class="small">More Filters @if ($active)<span class="badge badge-accent no-dot">{{ $active }}</span>@endif</summary>
                <div class="filters-grid">
                    <x-field name="from" label="From" type="date" :value="$filters['from'] ?? null" />
                    <x-field name="until" label="Until" type="date" :value="$filters['until'] ?? null" />
                    <x-field name="client" label="Client" type="select">
                        <option value="">All clients</option>
                        @foreach ($clients as $c)<option value="{{ $c->id }}" @selected((int) ($filters['client'] ?? 0) === $c->id)>{{ $c->name }}</option>@endforeach
                    </x-field>
                    <x-field name="case" label="Order ID" :value="$filters['case'] ?? null" placeholder="DAE-A-…" />
                    <x-field name="applicant" label="Applicant" :value="$filters['applicant'] ?? null" placeholder="Name or email" />
                    <x-field name="product" label="Search Type" type="select">
                        <option value="">Any search type</option>
                        @foreach ($products as $p)<option value="{{ $p->id }}" @selected((int) ($filters['product'] ?? 0) === $p->id)>{{ $p->name }}</option>@endforeach
                    </x-field>
                    <x-field name="record" label="Kind of Record" type="select">
                        <option value="">Any record</option>
                        @foreach ($records as $r)<option value="{{ $r }}" @selected(($filters['record'] ?? '') === $r)>{{ ActivityLabels::record($r) }}</option>@endforeach
                    </x-field>
                </div>
                <div class="row"><button type="submit" class="btn btn-sm btn-primary">Apply Filters</button><a href="{{ route('ops.activity.index') }}?view=all" class="btn btn-sm btn-ghost">Reset</a></div>
            </details>
        </form>
        <div id="activity-results" aria-live="polite">
        <div class="table-scroll">
            <table class="table">
                <caption class="sr-only">Activity, Newest First</caption>
                <thead><tr><th>When</th><th>Who</th><th>Action</th><th>Record</th><th>Changes</th><th>Reason</th></tr></thead>
                <tbody>
                @forelse ($logs as $log)
                    @php $link = Explorer::link($log); $group = ActivityLabels::groupOf($log->event); @endphp
                    <tr class="activity-row">
                        <td class="nowrap">{{ $log->created_at->appDate() }}<span class="cell-sub">{{ $log->created_at->format('g:i:s A') }}</span></td>
                        <td>{{ Explorer::who($log) }}<span class="cell-sub">{{ $log->actor_type === 'client' ? 'Client user' : ucfirst($log->actor_type ?? 'system') }}</span></td>
                        <td><span class="badge event-badge {{ $tones[$group] ?? '' }}">{{ ActivityLabels::event($log->event) }}</span></td>
                        <td>
                            @if ($link)<a href="{{ $link }}">{{ ActivityLabels::record($log->auditable_type) }}</a>@else{{ ActivityLabels::record($log->auditable_type) }}@endif
                            <span class="cell-sub">{{ collect([$log->order?->reference, $log->product?->name, $log->company?->name])->filter()->implode(' · ') }}</span>
                        </td>
                        <td>
                            <x-audit-diff :log="$log" />
                            <details>
                                <summary>Details</summary>
                                <dl class="activity-meta">
                                    <dt>Entry</dt><dd>#{{ $log->id }} · {{ $log->created_at->appDateTime() }}</dd>
                                    <dt>Record</dt><dd>{{ $log->auditable_type ?? '—' }} {{ $log->auditable_id }}</dd>
                                    <dt>IP Address</dt><dd>{{ $log->ip_address ?? '—' }}</dd>
                                    <dt>Page</dt><dd>{{ $log->url ?? '—' }}</dd>
                                    <dt>Browser</dt><dd>{{ $log->user_agent ?? '—' }}</dd>
                                </dl>
                                @if ($log->old_values)<div class="xsmall muted mt-1">Old values</div><pre class="json-block">{{ json_encode($log->old_values, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) }}</pre>@endif
                                @if ($log->new_values)<div class="xsmall muted mt-1">New values</div><pre class="json-block">{{ json_encode($log->new_values, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) }}</pre>@endif
                            </details>
                        </td>
                        <td class="small">{{ $log->reason ?? '—' }}</td>
                    </tr>
                @empty
                    <tr><td colspan="6"><div class="empty"><x-icon name="activity" /><h3>No Activity Found</h3><p>Try a wider date range or fewer filters.</p></div></td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
        {{ $logs->links() }}
        </div>
    </div>
</x-layouts.ops>
