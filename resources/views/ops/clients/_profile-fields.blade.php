<div class="grid grid-2">
    <x-field name="name" label="Display name" :value="$company->name" required />
    <x-field name="legal_name" label="Legal name" :value="$company->legal_name" hint="Shown on invoices if different from the display name." />
    <x-field name="email" label="Main email" type="email" :value="$company->email" />
    <x-field name="phone" label="Phone" type="tel" :value="$company->phone" />
</div>
<fieldset class="fieldset">
    <legend>Address</legend>
    <div class="grid grid-2">
        <x-field name="address_line1" label="Address line 1" :value="$company->address_line1" autocomplete="address-line1" />
        <x-field name="address_line2" label="Address line 2" :value="$company->address_line2" autocomplete="address-line2" />
        <x-field name="city" label="City" :value="$company->city" autocomplete="address-level2" />
        <x-field name="state" label="State / region" :value="$company->state" autocomplete="address-level1" />
        <x-field name="postal_code" label="ZIP / postal code" :value="$company->postal_code" autocomplete="postal-code" />
        <x-field name="country_code" label="Country" type="select" required>
            @foreach ($countries as $country)
                <option value="{{ $country->code }}" @selected(old('country_code', $company->country_code) === $country->code)>{{ $country->name }}</option>
            @endforeach
        </x-field>
    </div>
</fieldset>
<div class="grid grid-2">
    <x-field name="tax_id" label="Tax ID" :value="$company->tax_id" />
</div>
