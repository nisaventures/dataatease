<x-layouts.ops :title="$lead->company_name.' · Sales'">
    <div class="page-header">
        <div>
            <div class="breadcrumbs"><a href="{{ route('ops.sales.index') }}">Sales</a> <span>/</span> <span>{{ $lead->company_name }}</span></div>
            <h1>{{ $lead->company_name }}</h1>
            <p>{{ $lead->contacts->count() }} {{ Str::plural('entry', $lead->contacts->count()) }} · Added {{ $lead->created_at->appDateTime() }}@if ($lead->creator) by {{ $lead->creator->name }}@endif</p>
        </div>
        <div class="page-actions">
            <button type="button" class="btn" data-modal-open="edit-company"><x-icon name="pencil" /> Edit Company</button>
            <form method="POST" action="{{ route('ops.sales.destroy', $lead) }}" data-confirm="Remove {{ $lead->company_name }} and all of its entries from Sales?">@csrf @method('DELETE')<button type="submit" class="btn btn-ghost"><x-icon name="trash" /> Remove</button></form>
        </div>
    </div>

    @if ($lead->notes)
        <div class="alert alert-info"><x-icon name="info" /><span class="pre-wrap">{{ $lead->notes }}</span></div>
    @endif

    <div class="stack">
        <section class="card">
            <div class="card-header"><h3>Contact History</h3><span class="small muted">Newest first</span></div>
            <div class="table-scroll">
                <table class="table sales-entries">
                    <thead><tr><th>Date &amp; Time</th><th>Contact</th><th>Link</th><th>Note</th><th><span class="sr-only">Actions</span></th></tr></thead>
                    <tbody>
                    @forelse ($lead->contacts as $c)
                        <tr id="entry-{{ $c->id }}">
                            <td class="nowrap">{{ $c->created_at->appDate() }}<span class="cell-sub">{{ $c->created_at->format('g:i A') }}@if ($c->staff) · {{ Str::of($c->staff->name)->before(' ') }}@endif</span></td>
                            <td class="sales-contact">
                                @if ($c->person_name)<strong>{{ $c->person_name }}</strong>@endif
                                @if ($c->email)<a href="mailto:{{ $c->email }}">{{ Str::before($c->email, '@') }}<wbr>{{ '@'.Str::after($c->email, '@') }}</a>@endif
                                @if ($c->phone)<a href="tel:{{ preg_replace('/[^0-9+]/', '', $c->phone) }}" class="nowrap">{{ $c->phone }}</a>@endif
                                @unless ($c->person_name || $c->email || $c->phone)<span class="muted">—</span>@endunless
                            </td>
                            <td class="sales-link">@if ($c->link)<a href="{{ $c->link }}" target="_blank" rel="noopener noreferrer nofollow" title="{{ $c->link }}">{!! str_replace('/', '/<wbr>', e($c->linkLabel())) !!}&nbsp;<x-icon name="external" /></a>@else <span class="muted">—</span> @endif</td>
                            <td class="pre-wrap">{{ $c->note ?: '—' }}</td>
                            <td class="text-right nowrap">
                                <button type="button" class="btn btn-sm btn-ghost btn-icon" data-modal-open="entry-{{ $c->id }}-edit" aria-label="Edit entry"><x-icon name="pencil" /></button>
                                <form method="POST" action="{{ route('ops.sales.contacts.destroy', [$lead, $c->id]) }}" class="inline-form" data-confirm="Remove this entry?">@csrf @method('DELETE')<button type="submit" class="btn btn-sm btn-ghost btn-icon" aria-label="Remove entry"><x-icon name="trash" /></button></form>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="5"><div class="empty"><x-icon name="globe" /><p>No entries yet. Add the first contact below.</p></div></td></tr>
                    @endforelse
                    </tbody>
                </table>
            </div>
        </section>

        <section class="card" id="add-entry">
            <div class="card-header"><h3>Add Entry</h3><span class="small muted">The date and time are recorded automatically</span></div>
            <div class="card-body">
                <form method="POST" action="{{ route('ops.sales.contacts.store', $lead) }}" class="stack">
                    @csrf
                    @include('ops.sales._entry-fields', ['p' => 'new-', 'c' => null])
                    <div class="text-right"><button type="submit" class="btn btn-primary"><x-icon name="plus" /> Add Entry</button></div>
                </form>
            </div>
        </section>
    </div>

    @foreach ($lead->contacts as $c)
        @php $bag = $errors->getBag('contact'.$c->id); @endphp
        <dialog class="modal" id="entry-{{ $c->id }}-edit" aria-labelledby="entry-{{ $c->id }}-title" @if ($bag->any()) data-open-on-load @endif>
            <form method="POST" action="{{ route('ops.sales.contacts.update', [$lead, $c->id]) }}">
                @csrf @method('PUT')
                <div class="modal-header"><h3 id="entry-{{ $c->id }}-title">Edit Entry · {{ $c->created_at->appDateTime() }}</h3><button type="button" class="btn btn-ghost btn-icon" data-modal-close aria-label="Close"><x-icon name="x" /></button></div>
                <div class="modal-body stack">
                    @if ($bag->any())<div class="alert alert-danger"><x-icon name="alert" /><span>{{ $bag->first() }}</span></div>@endif
                    @include('ops.sales._entry-fields', ['p' => 'e'.$c->id.'-', 'c' => $c])
                </div>
                <div class="modal-footer"><button type="button" class="btn" data-modal-close>Cancel</button><button type="submit" class="btn btn-primary"><x-icon name="check" /> Save</button></div>
            </form>
        </dialog>
    @endforeach

    <dialog class="modal" id="edit-company" aria-labelledby="edit-company-title" @if (old('_form') === 'company' && $errors->any()) data-open-on-load @endif>
        <form method="POST" action="{{ route('ops.sales.update', $lead) }}">
            @csrf @method('PUT')
            <input type="hidden" name="_form" value="company">
            <div class="modal-header"><h3 id="edit-company-title">Edit Company</h3><button type="button" class="btn btn-ghost btn-icon" data-modal-close aria-label="Close"><x-icon name="x" /></button></div>
            <div class="modal-body stack">
                <x-field name="company_name" label="Company Name" id="edit-company-name" required maxlength="255" :value="$lead->company_name" />
                <x-field name="notes" label="Notes About the Company" id="edit-company-notes" type="textarea" rows="3" maxlength="5000" :value="$lead->notes" hint="Shown at the top of this page, for example: what they do or who decides." />
            </div>
            <div class="modal-footer"><button type="button" class="btn" data-modal-close>Cancel</button><button type="submit" class="btn btn-primary"><x-icon name="check" /> Save</button></div>
        </form>
    </dialog>
</x-layouts.ops>
