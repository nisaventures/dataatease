<div class="grid grid-5">
    @foreach (['invited' => 'Waiting on the Applicant', 'requested' => 'Waiting to Start', 'ongoing' => 'In Progress', 'completed' => 'Completed (All Time)'] as $status => $caption)
        <a class="card stat is-interactive" href="{{ route('ops.cases.index', ['queue' => $status]) }}">
            <x-status-badge :status="$status" />
            <div class="stat-value mt-1">{{ number_format($counts[$status] ?? 0) }}</div>
            <div class="stat-foot">{{ $caption }}</div>
        </a>
    @endforeach
    {{-- Records Found: choose the period; click the card to open those cases in the Work Queues. --}}
    <div class="card stat stat-records is-interactive" id="records-widget">
        <a class="stat-link" href="{{ route('ops.cases.index', $records->queueQuery()) }}" aria-label="Open the cases with records found, {{ strtolower($records->caption()) }}">
            <div class="stat-label"><span class="stat-icon tone-accent"><x-icon name="flag" /></span> Records Found</div>
        </a>
        <form method="GET" action="{{ route('ops.dashboard') }}#records-widget" class="stat-period" data-records-period data-no-loading>
            @foreach (request()->only(['clients', 'trend', 'client']) as $key => $value)<input type="hidden" name="{{ $key }}" value="{{ $value }}">@endforeach
            <a class="stat-value" href="{{ route('ops.cases.index', $records->queueQuery()) }}" tabindex="-1">{{ number_format($recordsCount) }}</a>
            <label class="sr-only" for="records-period">Records Found Period</label>
            <select id="records-period" name="records" class="select select-sm stat-select" data-records-select>
                @foreach (\App\Support\RecordsFoundPeriod::PERIODS as $key => $label)<option value="{{ $key }}" @selected($records->period === $key)>{{ $label }}</option>@endforeach
            </select>
            <div class="stat-custom" data-records-custom @if ($records->period !== 'custom') hidden @endif>
                <x-field name="records_from" id="records-from" label="From" type="date" :value="$records->period === 'custom' ? $records->from->toDateString() : null" />
                <x-field name="records_to" id="records-to" label="To" type="date" :value="$records->period === 'custom' ? $records->to->toDateString() : null" />
                <button type="submit" class="btn btn-sm">Apply</button>
            </div>
        </form>
        <div class="stat-foot">{{ $records->caption() }}</div>
    </div>
</div>
