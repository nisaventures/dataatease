<x-layouts.ops title="Holidays">
    <div class="page-header">
        <div>
            <h1>Holiday calendar</h1>
            <p>Days excluded from the internal business-day counter. Only staff see the counter; clients never do.</p>
        </div>
        <div class="page-actions">
            <a href="{{ route('ops.holidays.index', ['year' => $year - 1]) }}" class="btn btn-icon" aria-label="Previous year"><x-icon name="chevron-right" class="icon flip" /></a>
            <strong class="num">{{ $year }}</strong>
            <a href="{{ route('ops.holidays.index', ['year' => $year + 1]) }}" class="btn btn-icon" aria-label="Next year"><x-icon name="chevron-right" /></a>
        </div>
    </div>

    <div class="grid grid-3">
        <div class="table-wrap span-2">
            <div class="table-scroll">
                <table class="table">
                    <thead><tr><th>Date</th><th>Holiday</th><th><span class="sr-only">Actions</span></th></tr></thead>
                    <tbody>
                    @forelse ($holidays as $holiday)
                        <tr>
                            <td class="nowrap">{{ $holiday->date->format('D') . ' ' . $holiday->date->appDate() }}</td>
                            <td class="cell-primary">{{ $holiday->name }}</td>
                            <td class="text-right">
                                <form method="POST" action="{{ route('ops.holidays.destroy', $holiday) }}" class="inline-form" data-confirm="Remove {{ $holiday->name }}?">
                                    @csrf @method('DELETE')
                                    <button type="submit" class="btn btn-sm btn-ghost" aria-label="Remove {{ $holiday->name }}"><x-icon name="trash" /></button>
                                </form>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="3"><div class="empty"><x-icon name="calendar" /><p>No holidays for {{ $year }} yet.</p></div></td></tr>
                    @endforelse
                    </tbody>
                </table>
            </div>
        </div>

        <div class="stack">
            <form method="POST" action="{{ route('ops.holidays.store') }}" class="card">
                @csrf
                <div class="card-header"><h3>Add a day</h3></div>
                <div class="card-body">
                    <x-field name="date" label="Date" type="date" required />
                    <x-field name="name" label="Name" required />
                </div>
                <div class="card-footer text-right"><button type="submit" class="btn btn-primary"><x-icon name="plus" /> Add</button></div>
            </form>
            <form method="POST" action="{{ route('ops.holidays.federal') }}" class="card">
                @csrf
                <input type="hidden" name="year" value="{{ $year }}">
                <div class="card-body">
                    <p class="small mt-0">Add the eleven US federal holidays for {{ $year }}, using observed dates when a holiday falls on a weekend.</p>
                    <button type="submit" class="btn w-full"><x-icon name="calendar" /> Add US federal holidays for {{ $year }}</button>
                </div>
            </form>
        </div>
    </div>
</x-layouts.ops>
