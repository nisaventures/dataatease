@php
    $a = $source->applicant;
    $sections = collect(config('screening.sections'));
    $onFileList = collect();
    if ($a->date_of_birth || $a->national_id_last4) { $onFileList->push($sections['identity']['label']); }
    foreach ($onFile as $key => $count) {
        if ($key === 'identity' || ! isset($sections[$key])) { continue; }
        $onFileList->push($sections[$key]['label'].(($sections[$key]['repeatable'] ?? false) ? ' ('.$count.')' : ''));
    }
    $notesRequired = (bool) auth('client')->user()->company->setting('order_notes_required');
@endphp
<x-layouts.portal title="Reorder">
    <div class="page-header">
        <div>
            <div class="breadcrumbs"><a href="{{ route('portal.orders.index') }}">Orders</a> <span>/</span> <a href="{{ route('portal.orders.reorder') }}">Reorder</a> <span>/</span> <span>{{ $source->reference }}</span></div>
            <h1>Reorder for {{ $a->fullName() }}</h1>
            <p>Based on order <a href="{{ route('portal.orders.show', $source) }}">{{ $source->reference }}</a> of {{ $source->created_at->appDate() }}. Keep, remove or add searches, then place the order.</p>
        </div>
    </div>

    <form method="POST" action="{{ route('portal.orders.reorder.store', $source) }}" class="stack">
        @csrf
        <section class="card">
            <div class="card-header"><h3>1. Applicant</h3></div>
            <div class="card-body stack">
                <div class="grid grid-2">
                    <div class="field"><span class="label">Name</span><p class="mt-0 mb-0">{{ $a->fullName() }}</p></div>
                    <x-field name="email" label="Applicant's Email" type="email" required :value="$a->email" autocomplete="off" hint="Check it is still current: the secure form link is sent here." />
                </div>
                <div class="reorder-onfile">
                    <span class="label">Reused From {{ $source->reference }}</span>
                    @if ($onFileList->isNotEmpty())
                        <div class="type-list">@foreach ($onFileList as $label)<span class="type-chip"><x-icon name="check" /> {{ $label }}</span>@endforeach</div>
                        @if ($covered->isNotEmpty())<p class="small muted mt-0 mb-0">Covers: {{ $covered->implode(', ') }}.</p>@endif
                    @else
                        <p class="small muted mt-0 mb-0">The earlier form was not filled in, so the details are asked for as on a new order.</p>
                    @endif
                    <p class="small muted mt-1 mb-0">Anything the searches below need that is not on file (for example, education for an Education Verification) is asked for next. A new signed authorization is always required; earlier signatures and uploaded files are not reused.</p>
                </div>
            </div>
        </section>

        <section class="card">
            <div class="card-header"><h3>2. Searches</h3></div>
            <div class="card-body stack">
                <p class="small muted mt-0 mb-0">The searches of {{ $source->reference }} are selected. Uncheck any you do not want to run again, and check any new ones.</p>
                @if ($unavailable->isNotEmpty())<div class="alert alert-warning"><x-icon name="alert" /><span>No longer offered, so not included: {{ $unavailable->implode(', ') }}.</span></div>@endif
                @error('products')<div class="alert alert-danger"><x-icon name="alert" /><span>{{ $message }}</span></div>@enderror
                @include('portal._search-picker', ['products' => $products, 'selected' => old('products', $selected), 'openFirst' => false])
            </div>
        </section>

        <section class="card">
            <div class="card-header"><h3>3. Who Completes What Is Missing?</h3></div>
            <div class="card-body stack">
                <label class="choice"><input type="radio" name="fill_mode" value="applicant" @checked(old('fill_mode', 'applicant') === 'applicant')>
                    <span><strong>Email the Applicant a Secure Link</strong><span class="small muted">The applicant sees the details on file, fills in only what is missing, and signs the new authorization electronically.</span></span></label>
                <label class="choice"><input type="radio" name="fill_mode" value="client" @checked(old('fill_mode') === 'client')>
                    <span><strong>I Will Complete It on the Applicant's Behalf</strong><span class="small muted">The form opens with the details on file filled in. Add anything missing and upload the new authorization signed by the applicant.</span></span></label>
                <x-field name="instructions" :label="$notesRequired ? 'Notes for Data At Ease' : 'Notes for Data At Ease (Optional)'" type="textarea" rows="2" :required="$notesRequired" />
            </div>
        </section>

        <div class="row-between">
            <a href="{{ route('portal.orders.reorder') }}" class="btn btn-ghost">Back</a>
            <button type="submit" class="btn btn-primary btn-lg"><x-icon name="check" /> Place Order</button>
        </div>
    </form>
</x-layouts.portal>
