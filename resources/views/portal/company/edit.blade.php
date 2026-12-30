<x-layouts.portal title="Company Profile">
    <div class="page-header">
        <div>
            <h1>Company Profile</h1>
            <p>Your company's contact details and email preferences.</p>
        </div>
    </div>

    <form method="POST" action="{{ route('portal.company.update') }}" class="stack">
        @csrf @method('PUT')
        <section class="card">
            <div class="card-header"><h3>Details</h3></div>
            <div class="card-body">
                <div class="grid grid-2">
                    <div class="field"><span class="label">Company Name</span><div class="input is-static">{{ $company->name }}</div><span class="hint">Contact Data At Ease to change the company name.</span></div>
                    <x-field name="legal_name" label="Legal Name" :value="$company->legal_name" />
                    <x-field name="email" label="Main Email" type="email" :value="$company->email" />
                    <x-field name="phone" label="Phone" type="tel" :value="$company->phone" />
                </div>
                <fieldset class="fieldset" data-address-group>
                    <legend>Address</legend>
                    <div class="grid grid-2">
                        <x-field name="address_line1" label="Address Line 1" :value="$company->address_line1" autocomplete="address-line1" />
                        <x-field name="address_line2" label="Address Line 2" :value="$company->address_line2" autocomplete="address-line2" />
                        <x-field name="postal_code" label="ZIP / Postal Code" :value="$company->postal_code" autocomplete="postal-code" data-address-part="postal_code" data-postal-lookup="{{ route('lookup.postal-code') }}" />
                        <x-field name="country_code" label="Country" type="select" required data-address-part="country_code">
                            @foreach ($countries as $country)
                                <option value="{{ $country->code }}" @selected(old('country_code', $company->country_code) === $country->code)>{{ $country->name }}</option>
                            @endforeach
                        </x-field>
                        <x-field name="city" label="City" :value="$company->city" autocomplete="address-level2" data-address-part="city" />
                        <x-field name="state" label="State / Region" :value="$company->state" autocomplete="address-level1" data-address-part="state" />
                    </div>
                </fieldset>
            </div>
        </section>
        <section class="card">
            <div class="card-header"><h3>Email Notifications</h3></div>
            <div class="card-body">
                @foreach (\App\Http\Controllers\Portal\CompanyController::CLIENT_NOTIFICATIONS as $key => [$label, $text])
                    <div class="setting-row">
                        <div class="setting-text"><strong>{{ $label }}</strong>{{ $text }}</div>
                        <input type="hidden" name="notify[{{ $key }}]" value="0">
                        <label class="check"><input type="checkbox" name="notify[{{ $key }}]" value="1" @checked($company->setting($key))><span class="sr-only">{{ $label }}</span></label>
                    </div>
                @endforeach
            </div>
        </section>
        <div class="text-right"><button type="submit" class="btn btn-primary"><x-icon name="check" /> Save</button></div>
    </form>

    @if ($members)
        @php $active = $members->where('is_active', true)->count(); @endphp
        <section class="mt-3" id="team" aria-labelledby="team-title">
            <div class="section-head">
                <h2 id="team-title">Team</h2>
                <p class="small muted mb-0">People at {{ $company->name }} who can use the Client Portal · {{ $active }} of {{ $company->max_users }} active {{ str('user')->plural($company->max_users) }}</p>
            </div>
            @include('portal.team._list')
        </section>
    @endif
</x-layouts.portal>
