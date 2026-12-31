<x-layouts.ops title="Work Queues">
    <h1 class="sr-only">Work Queues</h1>

    <nav class="tabs tabs-center" aria-label="Queues">
        @foreach (\App\Http\Controllers\Ops\Cases\CaseController::QUEUES as $key => $label)
            <a href="{{ route('ops.cases.index', array_filter(['queue' => $key, 'q' => $search, 'client' => request('client'), 'assignee' => request('assignee'), 'sort' => $sort !== 'queue' ? $sort : null] + $filters)) }}" class="tab" @if ($queue === $key) aria-current="page" @endif>
                {{ $label }}@if (isset($counts[$key]) && $counts[$key])<span class="badge badge-accent no-dot">{{ $counts[$key] }}</span>@endif
            </a>
        @endforeach
    </nav>

    @if ($records)
        <div class="alert alert-info filter-note" role="status"><x-icon name="flag" /><span>Showing cases with a record found in searches completed {{ $records->range() }}. <a href="{{ route('ops.cases.index', array_filter(['queue' => $queue, 'q' => $search, 'client' => request('client'), 'assignee' => request('assignee')])) }}">Show all cases</a></span></div>
    @endif
    <form method="POST" action="{{ route('ops.cases.bulk') }}" id="bulk-form">@csrf</form>
    <div class="table-wrap">
        <form class="table-toolbar" method="GET" action="{{ route('ops.cases.index') }}" data-no-loading data-live-search="#cases-results">
            <input type="hidden" name="queue" value="{{ $queue }}">
            @if ($records)<input type="hidden" name="records" value="1"><input type="hidden" name="from" value="{{ $records->from->toDateString() }}"><input type="hidden" name="to" value="{{ $records->to->toDateString() }}">@endif
            <div class="row">
                <label class="search-box"><span class="sr-only">Search Cases</span><x-icon name="search" class="icon" /><input type="search" name="q" value="{{ $search }}" class="input" placeholder="Name, email, Order ID"></label>
                <label class="sr-only" for="client">Client</label>
                <select id="client" name="client" class="select" data-autosubmit-select>
                    <option value="">All clients</option>
                    @foreach ($clients as $c)<option value="{{ $c->id }}" @selected((int) request('client') === $c->id)>{{ $c->name }}</option>@endforeach
                </select>
                <label class="sr-only" for="assignee">Assigned To</label>
                <select id="assignee" name="assignee" class="select" data-autosubmit-select>
                    <option value="">Anyone</option>
                    @foreach ($staff as $s)<option value="{{ $s->id }}" @selected((int) request('assignee') === $s->id)>{{ $s->name }}</option>@endforeach
                </select>
                <label class="sr-only" for="cases-sort">Sort By</label>
                <select id="cases-sort" name="sort" class="select sort-select" data-autosubmit-select>
                    @foreach (\App\Support\OrderSort::OPS as $key => $label)<option value="{{ $key }}" @selected($sort === $key)>Sort: {{ $label }}</option>@endforeach
                </select>
            </div>
            <details class="filters w-full" @if ($filters) open @endif>
                <summary class="small">More Filters @if ($n = count($filters))<span class="badge badge-accent no-dot">{{ $n }}</span>@endif</summary>
                <div class="filters-grid">
                    <x-field name="ordered_from" id="ordered-from" label="Ordered From" type="date" :value="$filters['ordered_from'] ?? null" />
                    <x-field name="ordered_until" id="ordered-until" label="Ordered Until" type="date" :value="$filters['ordered_until'] ?? null" data-date-link="ordered-from" />
                    <x-field name="product" id="filter-product" label="Search" type="select">
                        <option value="">Any search</option>
                        @foreach ($products as $p)<option value="{{ $p->id }}" @selected((int) ($filters['product'] ?? 0) === $p->id)>{{ $p->name }}</option>@endforeach
                    </x-field>
                </div>
                <div class="row"><button type="submit" class="btn btn-sm btn-primary">Apply Filters</button><a href="{{ route('ops.cases.index', ['queue' => $queue]) }}" class="btn btn-sm btn-ghost">Reset</a></div>
            </details>
            @can('cases.manage')
                <div class="row bulk-actions">
                    <span class="small muted" data-selected-count>0 selected</span>
                    @if (in_array($queue, ['requested', 'all', 'mine'], true))
                        <button type="submit" form="bulk-form" name="action" value="ongoing" class="btn btn-sm btn-primary"><x-icon name="check" /> Move to Ongoing</button>
                    @endif
                    <label class="sr-only" for="bulk-assignee">Assign To</label>
                    <select id="bulk-assignee" name="assignee" form="bulk-form" class="select select-sm">
                        <option value="">Unassigned</option>
                        @foreach ($staff as $s)<option value="{{ $s->id }}">{{ $s->name }}</option>@endforeach
                    </select>
                    <button type="submit" form="bulk-form" name="action" value="assign" class="btn btn-sm">Assign</button>
                </div>
            @endcan
        </form>
        @error('orders')<div class="alert alert-danger"><x-icon name="alert" /><span>{{ $message }}</span></div>@enderror
        <div id="cases-results" aria-live="polite">
        <div class="table-scroll">
            <table class="table">
                <thead><tr>
                    @can('cases.manage')<th class="col-check"><label class="check"><input type="checkbox" data-check-all="bulk"><span class="sr-only">Select all</span></label></th>@endcan
                    <th>Order ID</th><th>Applicant</th><th>Client</th><th>Searches</th><th>Status</th><th>Days</th>
                    <th class="col-assigned">
                        <div class="dropdown assigned-view">
                            <button type="button" class="th-toggle" data-dropdown-toggle aria-haspopup="menu" aria-expanded="false" title="Choose which assignment to show">
                                <span data-assigned-label>Report Assigned</span><x-icon name="chevron-down" class="icon" />
                            </button>
                            <div class="menu glass glass-strong assigned-view-menu" role="menu">
                                <button type="button" class="menu-item" role="menuitemradio" data-assigned-view="report">Report Assigned<span class="xsmall muted d-block">Who owns the whole case</span></button>
                                <button type="button" class="menu-item" role="menuitemradio" data-assigned-view="search">Search Assigned<span class="xsmall muted d-block">Who is assigned to its searches</span></button>
                            </div>
                        </div>
                    </th>
                    <th>Submitted</th>
                </tr></thead>
                <tbody>
                @forelse ($orders as $order)
                    @php $done = $order->searches->where('status', 'completed')->count(); $total = $order->searches->count(); @endphp
                    <tr>
                        @can('cases.manage')<td class="col-check"><label class="check"><input type="checkbox" name="orders[]" value="{{ $order->uuid }}" form="bulk-form" data-check-group="bulk"><span class="sr-only">Select {{ $order->applicant->fullName() }}</span></label></td>@endcan
                        <td class="nowrap"><a href="{{ route('ops.cases.show', $order) }}" class="order-ref">{{ $order->reference }}</a></td>
                        <td class="cell-primary"><a href="{{ route('ops.cases.show', $order) }}">{{ $order->applicant->fullName() }}</a></td>
                        <td>{{ $order->company->name }}</td>
                        <td><span class="search-progress"><span>{{ $done }}/{{ $total }} done</span>@if ($order->hasRecordFound())<span class="flag"><x-icon name="flag" class="icon" /> Record Found</span>@endif</span></td>
                        <td><x-status-badge :status="$order->status" /></td>
                        <td><x-days-badge :order="$order" /></td>
                        @php $searchPeople = $order->searches->pluck('assignee.name')->filter()->unique()->values(); @endphp
                        <td class="col-assigned"><span data-assigned="report">{{ $order->assignee?->name ?? '—' }}</span><span data-assigned="search">{{ $searchPeople->isNotEmpty() ? $searchPeople->implode(', ') : '—' }}</span></td>
                        <td class="nowrap">{{ $order->requested_at?->appDate() ?? '—' }}</td>
                    </tr>
                @empty
                    <tr><td colspan="9"><div class="empty"><x-icon name="inbox" /><p>Nothing in this queue.</p></div></td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
        {{ $orders->links() }}
        </div>
    </div>
</x-layouts.ops>
