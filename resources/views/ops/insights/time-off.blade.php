@php
    use App\Models\TimeOffRequest as T;
    use App\Http\Controllers\Ops\Insights\TimeOffController as C;
    $badge = ['pending' => 'badge-ongoing', 'approved' => 'badge-completed', 'rejected' => 'badge-requested', 'canceled' => ''];
    $months = [1 => 'Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'];
    $num = fn ($d) => $d ? rtrim(rtrim(number_format($d, 1), '0'), '.') : '—';
@endphp
<x-layouts.ops title="Time Off">
    <div class="page-header">
        <div>
            <h1>{{ $me->can('staff-quality.view') ? 'Staff Quality' : 'Time Off' }}</h1>
            <p>Request time off and follow its review.@if ($reviewer) Approve or reject requests, and see the days each employee has taken by month or for the year.@endif Weekends and holidays are not counted as days off.</p>
        </div>
    </div>
    @can('staff-quality.view')@include('ops.insights._tabs')@endcan

    <div class="grid grid-2">
        <section class="card" id="request">
            <div class="card-header"><h3>Request Time Off</h3></div>
            <form method="POST" action="{{ route('ops.time-off.store') }}#request" class="card-body stack">
                @csrf
                <div class="grid grid-2">
                    <x-field name="type" id="to-type" label="Type" type="select" required>
                        @foreach (T::TYPES as $key => $label)<option value="{{ $key }}" @selected(old('type') === $key)>{{ $label }}</option>@endforeach
                    </x-field>
                    <x-field name="duration" id="to-duration" label="Full or Half Day" type="select" required hint="A half day is a single day.">
                        @foreach (T::DURATIONS as $key => $label)<option value="{{ $key }}" @selected(old('duration', 'full_day') === $key)>{{ $label }}</option>@endforeach
                    </x-field>
                    <x-field name="start_date" id="to-start" label="Start Date" type="date" required :value="old('start_date')" />
                    <div data-show-when="duration|=|full_day">
                        <x-field name="end_date" id="to-end" label="End Date" type="date" :value="old('end_date')" hint="Leave empty for a single day." />
                    </div>
                </div>
                <x-field name="reason" id="to-reason" label="Reason (Optional)" type="textarea" rows="3" maxlength="2000" :value="old('reason')" />
                <div class="text-right"><button class="btn btn-primary"><x-icon name="calendar" /> Submit Request</button></div>
            </form>
        </section>

        <section class="card">
            <div class="card-header"><h3>My Requests</h3></div>
            <div class="card-body">
                <ul class="attribution">
                    @forelse ($mine as $r)
                        <li>
                            <span><strong>{{ T::TYPES[$r->type] ?? $r->type }}</strong> · {{ $r->period() }} · {{ C::days($r->days) }}@if ($r->isHalfDay()) ({{ T::DURATIONS[$r->duration] }})@endif
                                @if ($r->review_note)<span class="xsmall muted"><br>Note: {{ $r->review_note }}</span>@endif</span>
                            <span class="row nowrap">
                                <span class="badge {{ $badge[$r->status] }}">{{ T::STATUSES[$r->status] }}</span>
                                @if (in_array($r->status, ['pending', 'approved'], true) && $r->end_date->gte(today()))
                                    <form method="POST" action="{{ route('ops.time-off.cancel', $r->id) }}" data-confirm="Cancel this time off request?">@csrf<button class="btn btn-sm btn-ghost">Cancel</button></form>
                                @endif
                            </span>
                        </li>
                    @empty
                        <li class="muted">No requests yet.</li>
                    @endforelse
                </ul>
            </div>
        </section>
    </div>

    @if ($reviewer)
        <section class="card mt-2" id="review">
            <div class="card-header"><h3>Waiting for Review</h3>@if ($pending->isNotEmpty())<span class="badge badge-accent no-dot">{{ $pending->count() }}</span>@endif</div>
            <div class="card-body">
                @forelse ($pending as $r)
                    <div class="review-row">
                        <div><strong>{{ $r->staff->name }}</strong> · {{ T::TYPES[$r->type] ?? $r->type }} · {{ $r->period() }} · {{ C::days($r->days) }}@if ($r->isHalfDay()) ({{ T::DURATIONS[$r->duration] }})@endif
                            <div class="xsmall muted">Requested {{ $r->created_at->appDateTime() }}@if ($r->reason) · {{ $r->reason }}@endif</div></div>
                        <form method="POST" action="{{ route('ops.time-off.review', $r->id) }}#review" class="row">
                            @csrf @method('PUT')
                            <label class="sr-only" for="note-{{ $r->id }}">Note for {{ $r->staff->name }}</label>
                            <input id="note-{{ $r->id }}" name="review_note" class="input input-sm" maxlength="1000" placeholder="Note (optional)">
                            <button name="decision" value="rejected" class="btn btn-sm btn-danger">Reject</button>
                            <button name="decision" value="approved" class="btn btn-sm btn-primary"><x-icon name="check" /> Approve</button>
                        </form>
                    </div>
                @empty
                    <p class="muted mb-0">No requests are waiting for review.</p>
                @endforelse
            </div>
        </section>

        <div class="table-wrap mt-2" id="report">
            <form class="table-toolbar" method="GET" action="{{ route('ops.time-off.index') }}#report" data-no-loading>
                <strong>Days Off by Employee</strong>
                <div class="row filter-row">
                    <x-field name="year" id="to-year" label="Year" type="select">
                        @foreach (range(now()->year + 1, now()->year - 4) as $y)<option value="{{ $y }}" @selected($year === $y)>{{ $y }}</option>@endforeach
                    </x-field>
                    <x-field name="month" id="to-month" label="Month" type="select">
                        <option value="">Whole Year</option>
                        @foreach (range(1, 12) as $m)<option value="{{ $m }}" @selected($month === $m)>{{ \Illuminate\Support\Carbon::create(2000, $m, 1)->format('F') }}</option>@endforeach
                    </x-field>
                    <x-field name="staff" id="to-staff" label="Employee" type="select">
                        <option value="">All Employees</option>
                        @foreach ($staffList as $s)<option value="{{ $s->id }}" @selected($staffFilter === $s->id)>{{ $s->name }}{{ $s->is_active ? '' : ' (Inactive)' }}</option>@endforeach
                    </x-field>
                    <button class="btn btn-primary">Show</button>
                </div>
            </form>
            <div class="table-scroll">
                <table class="table">
                    <thead><tr><th>Employee</th><th class="text-right">Approved Days</th>@foreach (T::TYPES as $label)<th class="text-right">{{ $label }}</th>@endforeach<th class="text-right">Pending Days</th><th class="text-right">Rejected</th></tr></thead>
                    <tbody>
                    @forelse ($summary as $row)
                        <tr>
                            <td class="cell-primary">{{ $row['staff']->name }}</td>
                            <td class="text-right num"><strong>{{ $num($row['approved']) }}</strong></td>
                            @foreach (T::TYPES as $key => $label)<td class="text-right num">{{ $num($row['types'][$key] ?? 0) }}</td>@endforeach
                            <td class="text-right num">{{ $num($row['pending']) }}</td>
                            <td class="text-right num">{{ $row['rejected'] ?: '—' }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="{{ count(T::TYPES) + 4 }}"><div class="empty"><x-icon name="calendar" /><p>No time off in {{ $month ? \Illuminate\Support\Carbon::create($year, $month, 1)->format('F Y') : $year }}.</p></div></td></tr>
                    @endforelse
                    </tbody>
                </table>
            </div>
        </div>

        @if (! $month && $summary)
            <div class="table-wrap mt-2">
                <div class="table-toolbar"><strong>Approved Days by Month, {{ $year }}</strong></div>
                <div class="table-scroll">
                    <table class="table">
                        <thead><tr><th>Employee</th>@foreach ($months as $label)<th class="text-right">{{ $label }}</th>@endforeach<th class="text-right">Total</th></tr></thead>
                        <tbody>
                        @foreach ($summary as $row)
                            <tr><td class="cell-primary">{{ $row['staff']->name }}</td>@foreach ($months as $m => $label)<td class="text-right num">{{ $num($row['months'][$m] ?? 0) }}</td>@endforeach<td class="text-right num"><strong>{{ $num($row['approved']) }}</strong></td></tr>
                        @endforeach
                        </tbody>
                    </table>
                </div>
            </div>
        @endif

        <div class="table-wrap mt-2">
            <div class="table-toolbar"><strong>Requests in This Period</strong><span class="small muted">{{ $requests->count() }} {{ str('request')->plural($requests->count()) }}</span></div>
            <div class="table-scroll">
                <table class="table">
                    <thead><tr><th>Employee</th><th>Type</th><th>Dates</th><th class="text-right">Days</th><th>Status</th><th>Reviewed</th></tr></thead>
                    <tbody>
                    @forelse ($requests as $r)
                        <tr>
                            <td class="cell-primary">{{ $r->staff->name }}@if ($r->reason)<span class="cell-sub">{{ \Illuminate\Support\Str::limit($r->reason, 80) }}</span>@endif</td>
                            <td>{{ T::TYPES[$r->type] ?? $r->type }}@if ($r->isHalfDay())<span class="cell-sub">{{ T::DURATIONS[$r->duration] }}</span>@endif</td>
                            <td class="nowrap">{{ $r->period() }}</td>
                            <td class="text-right num">{{ $num($r->days) }}</td>
                            <td><span class="badge {{ $badge[$r->status] }}">{{ T::STATUSES[$r->status] }}</span></td>
                            <td class="small">@if ($r->reviewed_at){{ $r->reviewer?->name }}<span class="cell-sub">{{ $r->reviewed_at->appDateTime() }}@if ($r->review_note) · {{ $r->review_note }}@endif</span>@else — @endif</td>
                        </tr>
                    @empty
                        <tr><td colspan="6"><div class="empty"><p>No requests in this period.</p></div></td></tr>
                    @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    @endif
</x-layouts.ops>
