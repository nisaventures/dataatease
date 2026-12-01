<x-layouts.applicant title="Applicant form preview" company="Sample Client Inc.">
    <div class="stepper" aria-label="Progress">
        <div class="stepper-bar"><span class="w-40"></span></div>
        <span class="stepper-label">Step 4 of 10</span>
    </div>
    <div class="step-list" aria-hidden="true">
        <span class="step-chip is-done"><x-icon name="check" class="icon" /> Welcome</span>
        <span class="step-chip is-done"><x-icon name="check" class="icon" /> Disclosure</span>
        <span class="step-chip is-done"><x-icon name="check" class="icon" /> Authorization</span>
        <span class="step-chip is-current">Current address</span>
        <span class="step-chip">Employment</span>
        <span class="step-chip">Documents</span>
    </div>

    <h1>Current address</h1>
    <p class="muted">Start typing your address and choose it from the list. You can also enter it manually.</p>

    <form class="mt-2" action="#" data-preview-only>
        <x-field name="line1" label="Address line 1" required hint="Address suggestions appear while you type (Part 3)." autocomplete="address-line1" />
        <x-field name="line2" label="Address line 2" autocomplete="address-line2" />
        <div class="grid grid-2">
            <x-field name="zip" label="ZIP code" required inputmode="numeric" autocomplete="postal-code" />
            <x-field name="country" label="Country" type="select" required>
                @foreach ($countries as $country)
                    <option value="{{ $country->code }}" @selected($country->code === 'US')>{{ $country->name }}</option>
                @endforeach
            </x-field>
        </div>
        <div class="grid grid-2">
            <x-field name="city" label="City" required autocomplete="address-level2" />
            <x-field name="state" label="State" required autocomplete="address-level1" />
        </div>
        <div class="row-between mt-2">
            <button type="button" class="btn btn-lg">Back</button>
            <button type="submit" class="btn btn-primary btn-lg">Save and continue</button>
        </div>
    </form>
</x-layouts.applicant>
