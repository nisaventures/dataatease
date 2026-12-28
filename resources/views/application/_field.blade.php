{{-- One applicant form field rendered from config('screening.section_fields'). --}}
@php
    $value = old($key, $values[$key] ?? ($field['default'] ?? null));
    if (($field['type'] ?? null) === 'tel' && is_string($value)) {
        $value = \App\Support\Phone::format($value); // older answers were stored as typed
    }
    $id = ($prefix ?? 'f').'-'.$key;
    $required = ($field['required'] ?? false) && empty($field['show_when']) ? true : false;
    $error = $errors->first($key);
    $showWhen = isset($field['show_when']) ? implode('|', $field['show_when']) : null;
    $addressPart = in_array($key, ['line1', 'line2', 'city', 'state', 'postal_code', 'country_code'], true) ? $key : null;
@endphp
<div class="{{ ($field['half'] ?? false) ? '' : 'span-full' }}" @if ($showWhen) data-show-when="{{ $showWhen }}" @endif>
@switch($field['type'])
    @case('country')
        <x-field :name="$key" :label="$field['label']" type="select" :id="$id" :required="$required" :hint="$field['hint'] ?? null" :data-address-part="$addressPart">
            @foreach ($countries as $country)
                <option value="{{ $country->code }}" @selected($value === $country->code)>{{ $country->name }}</option>
            @endforeach
        </x-field>
        @break
    @case('state')
        <x-field :name="$key" :label="$field['label']" :value="$value" :id="$id" :required="$required" :hint="$field['hint'] ?? 'For the US, the 2-letter code, e.g., GA.'" list="us-states" autocomplete="{{ $field['autocomplete'] ?? 'off' }}" :data-address-part="$addressPart" />
        @break
    @case('yes_no')
        <fieldset class="field {{ $error ? 'has-error' : '' }}">
            <legend class="label">{{ $field['label'] }}@if ($field['required'] ?? false)<span class="req" aria-hidden="true">*</span>@endif</legend>
            <div class="row">
                <label class="check"><input type="radio" name="{{ $key }}" value="yes" @checked($value === 'yes')> Yes</label>
                <label class="check"><input type="radio" name="{{ $key }}" value="no" @checked($value === 'no')> No</label>
            </div>
            @if ($error)<span class="field-error">{{ $error }}</span>@endif
        </fieldset>
        @break
    @case('checkbox')
        <div class="field">
            @if ($field['half'] ?? false)<span class="label" aria-hidden="true">&nbsp;</span>@endif
            <input type="hidden" name="{{ $key }}" value="0">
            <label class="check"><input type="checkbox" name="{{ $key }}" value="1" @checked($value === '1')> {{ $field['label'] }}</label>
        </div>
        @break
    @case('textarea')
        <x-field :name="$key" :label="$field['label']" type="textarea" rows="3" :value="$value" :id="$id" :required="$required" :hint="$field['hint'] ?? null" />
        @break
    @case('national_id')
        <x-field :name="$key" :label="$field['label']" :value="null" :id="$id" :required="$required && empty($storedId)" autocomplete="off" inputmode="numeric" data-format="ssn"
                 :hint="! empty($storedId) ? 'On file: '.$storedId.'. Leave empty to keep it.' : ($field['hint'] ?? null)" />
        @break
    @case('address_line1')
        <div class="autocomplete" data-autocomplete>
            <x-field :name="$key" :label="$field['label']" :value="$value" :id="$id" :required="$required" :hint="$field['hint'] ?? null"
                     autocomplete="{{ $field['autocomplete'] ?? 'address-line1' }}" data-address-part="line1" data-address-search="{{ route('lookup.address') }}"
                     role="combobox" aria-autocomplete="list" aria-expanded="false" aria-controls="{{ $id }}-list" />
            <ul class="autocomplete-list glass glass-strong" id="{{ $id }}-list" role="listbox" hidden></ul>
        </div>
        @break
    @case('school')
        <div class="autocomplete" data-autocomplete>
            <x-field :name="$key" :label="$field['label']" :value="$value" :id="$id" :required="$required" :hint="$field['hint'] ?? null"
                     autocomplete="off" data-school-search="{{ route('lookup.school') }}"
                     role="combobox" aria-autocomplete="list" aria-expanded="false" aria-controls="{{ $id }}-list" />
            <ul class="autocomplete-list glass glass-strong" id="{{ $id }}-list" role="listbox" hidden></ul>
        </div>
        @break
    @case('postal_code')
        <x-field :name="$key" :label="$field['label']" :value="$value" :id="$id" :required="$required" :hint="$field['hint'] ?? 'City and state are filled in automatically.'"
                 autocomplete="{{ $field['autocomplete'] ?? 'postal-code' }}" data-address-part="postal_code" data-postal-lookup="{{ route('lookup.postal-code') }}" />
        @break
    @default
        @php $type = ['month' => 'month', 'date' => 'date', 'email' => 'email', 'tel' => 'tel', 'number' => 'number'][$field['type']] ?? 'text'; @endphp
        <x-field :name="$key" :label="$field['label']" :type="$type" :value="$value" :id="$id" :required="$required" :hint="$field['hint'] ?? (in_array($type, ['month', 'date'], true) ? \App\Support\DateFormat::placeholder($type) : null)"
                 autocomplete="{{ $field['autocomplete'] ?? 'off' }}" :data-address-part="$addressPart"
                 :min="$type === 'number' ? ($field['min'] ?? 0) : null" :max="$type === 'number' ? ($field['max'] ?? 9999) : null" />
@endswitch
</div>
