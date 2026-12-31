<x-layouts.ops title="Sales">
    <div class="page-header">
        <div>
            <h1>Sales</h1>
            <p>Companies we have reached out to. Open a company to see every contact attempt and to add the next one.</p>
        </div>
        <div class="page-actions">
            <button type="button" class="btn btn-primary" data-modal-open="add-company"><x-icon name="plus" /> Add Company</button>
        </div>
    </div>

    <div class="table-wrap">
        <form class="table-toolbar" method="GET" action="{{ route('ops.sales.index') }}" data-no-loading>
            <label class="search-box sales-search">
                <span class="sr-only">Search Sales</span>
                <x-icon name="search" class="icon" />
                <input type="search" name="q" value="{{ $q }}" class="input" placeholder="Search companies and contacts">
            </label>
        </form>
        <div class="table-scroll">
            <table class="table">
                <thead><tr><th>Company</th><th>Latest Contact</th><th class="text-right">Entries</th><th>Last Entry</th><th><span class="sr-only">Actions</span></th></tr></thead>
                <tbody>
                @forelse ($leads as $lead)
                    @php $last = $lead->latestContact; $when = $lead->last_contact_at ?? $lead->created_at; @endphp
                    <tr>
                        <td class="cell-primary"><a href="{{ route('ops.sales.show', $lead) }}">{{ $lead->company_name }}</a></td>
                        <td>
                            @if ($last && ($last->person_name || $last->email || $last->phone))
                                {{ $last->person_name ?: ($last->email ?: $last->phone) }}
                                @if ($last->person_name && ($last->email || $last->phone))<span class="cell-sub">{{ $last->email ?: $last->phone }}</span>@endif
                            @else
                                <span class="muted">—</span>
                            @endif
                        </td>
                        <td class="text-right num">{{ $lead->contacts_count }}</td>
                        <td class="nowrap">{{ $when->appDate() }}<span class="cell-sub">{{ $when->format('g:i A') }}</span></td>
                        <td class="text-right"><a href="{{ route('ops.sales.show', $lead) }}" class="btn btn-sm btn-ghost">Open <x-icon name="chevron-right" /></a></td>
                    </tr>
                @empty
                    <tr><td colspan="5"><div class="empty"><x-icon name="globe" /><p>{{ $q !== '' ? 'No companies match.' : 'No companies yet. Use Add Company to record the first outreach.' }}</p></div></td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
        {{ $leads->links() }}
    </div>

    <dialog class="modal" id="add-company" aria-labelledby="add-company-title" @if ($errors->any()) data-open-on-load @endif>
        <form method="POST" action="{{ route('ops.sales.store') }}">
            @csrf
            <div class="modal-header"><h3 id="add-company-title">Add Company</h3><button type="button" class="btn btn-ghost btn-icon" data-modal-close aria-label="Close"><x-icon name="x" /></button></div>
            <div class="modal-body stack">
                <x-field name="company_name" label="Company Name" id="add-company-name" required maxlength="255" autocomplete="off" />
                <p class="small muted mt-0">First contact (optional). The date and time are recorded automatically.</p>
                @include('ops.sales._entry-fields', ['p' => 'add-', 'c' => null])
            </div>
            <div class="modal-footer"><button type="button" class="btn" data-modal-close>Cancel</button><button type="submit" class="btn btn-primary"><x-icon name="check" /> Add Company</button></div>
        </form>
    </dialog>
</x-layouts.ops>
