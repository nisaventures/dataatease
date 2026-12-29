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
    @case('choice')
        @php $options = $field['options'] ?? []; if ($value && ! in_array($value, $options, true)) { $options[] = $value; } // an earlier typed answer stays selectable @endphp
        <x-field :name="$key" :label="$field['label']" type="select" :id="$id" :required="$required" :hint="$field['hint'] ?? null">
            <option value="">Choose…</option>
            @foreach ($options as $option)<option value="{{ $option }}" @selected($value === $option)>{{ $option }}</option>@endforeach
        </x-field>
        @break
    @case('month_select')
        @php
            [$selYear, $selMonth] = preg_match('/^(\d{4})-(\d{2})$/', (string) $value, $mm) ? [$mm[1], $mm[2]] : ['', ''];
            $selMonth = old($key.'_month', $selMonth);
            $selYear = old($key.'_year', $selYear);
            $mustAnswer = (bool) ($field['required'] ?? false); // shown only when it applies (e.g. after "Yes, I graduated"), then required
        @endphp
        <fieldset class="field month-select {{ $error ? 'has-error' : '' }}">
            <legend class="label">{{ $field['label'] }}@if ($mustAnswer)<span class="req" aria-hidden="true">*</span>@endif</legend>
            <div class="month-select-row">
                <label class="sr-only" for="{{ $id }}-month">{{ $field['label'] }}: Month</label>
                <select id="{{ $id }}-month" name="{{ $key }}_month" class="select" @if ($mustAnswer) required @endif>
                    <option value="">Month</option>
                    @foreach (range(1, 12) as $m)<option value="{{ sprintf('%02d', $m) }}" @selected((string) $selMonth === sprintf('%02d', $m))>{{ \Illuminate\Support\Carbon::create(2000, $m, 1)->format('F') }}</option>@endforeach
                </select>
                <label class="sr-only" for="{{ $id }}-year">{{ $field['label'] }}: Year</label>
                <select id="{{ $id }}-year" name="{{ $key }}_year" class="select" @if ($mustAnswer) required @endif>
                    <option value="">Year</option>
                    @foreach (range((int) now()->year + (($field['past'] ?? false) ? 0 : 6), 1950) as $y)<option value="{{ $y }}" @selected((string) $selYear === (string) $y)>{{ $y }}</option>@endforeach
                </select>
            </div>
            @if ($error)<span class="field-error" role="alert">{{ $error }}</span>@endif
        </fieldset>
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
