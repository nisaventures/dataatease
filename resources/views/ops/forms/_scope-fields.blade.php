<div class="grid grid-2">
    <x-field name="country_code" label="Country" type="select" required>
        @foreach ($countries as $country)
            <option value="{{ $country->code }}" @selected(old('country_code', $template->country_code) === $country->code)>{{ $country->name }}</option>
        @endforeach
    </x-field>
    <x-field name="state" label="State (optional)" :value="$template->state" hint="Two-letter code, e.g., CA." />
</div>
<x-field name="company_id" label="Client (optional)" type="select" hint="Only this client's orders use the form.">
    <option value="">All clients</option>
    @foreach ($companies as $company)
        <option value="{{ $company->id }}" @selected((int) old('company_id', $template->company_id) === $company->id)>{{ $company->name }}</option>
    @endforeach
</x-field>
<label class="check mb-2"><input type="checkbox" name="is_default" value="1" @checked(old('is_default', $template->is_default))> Default form for the country (only when no state or client is set)</label>
