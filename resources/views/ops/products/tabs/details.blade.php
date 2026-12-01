<form method="POST" action="{{ route('ops.products.update', $product) }}" class="stack">
    @csrf @method('PUT')
    <section class="card"><div class="card-body">@include('ops.products._details-fields')</div></section>
    <section class="card">
        <div class="card-header"><h3>Consents and disclosures</h3></div>
        <div class="card-body">
            <p class="small muted mt-0">The applicant must accept these before the search can run. Their wording is managed under Consent texts.</p>
            @php $selected = old('consents', $product->consents->pluck('id')->all()); @endphp
            <div class="check-grid">
                @foreach ($consents as $consent)
                    <label class="check"><input type="checkbox" name="consents[]" value="{{ $consent->id }}" @checked(in_array($consent->id, $selected))> {{ $consent->title }} <span class="xsmall muted">{{ $consent->jurisdiction }}</span></label>
                @endforeach
            </div>
        </div>
    </section>
    <section class="card">
        <div class="card-body">
            <x-field name="reason" label="Reason (required when the standard price changes)" type="textarea" rows="2" />
        </div>
        <div class="card-footer text-right"><button type="submit" class="btn btn-primary"><x-icon name="check" /> Save details</button></div>
    </section>
</form>
