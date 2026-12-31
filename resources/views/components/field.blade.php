@props([
    'name',
    'label',
    'type' => 'text',
    'value' => null,
    'hint' => null,
    'required' => false,
    'autocomplete' => null,
    'inputClass' => '',
    'old' => true, // false: another form on the page shares these names, so ignore its old input and errors
])
@php
    $id = $attributes->get('id', 'f-'.str_replace(['[', ']', '.'], '-', $name));
    $error = $old ? $errors->first($name) : null;
    $current = $old ? old($name, $value) : $value;
    $describedBy = trim(($hint ? $id.'-hint ' : '').($error ? $id.'-error' : ''));
@endphp
<div class="field {{ $error ? 'has-error' : '' }}">
    <label class="label" for="{{ $id }}">{{ $label }}@if ($required)<span class="req" aria-hidden="true">*</span>@endif</label>
    @if ($type === 'password')
        <div class="input-group">
            <input id="{{ $id }}" name="{{ $name }}" type="password" class="input {{ $inputClass }}"
                   @if ($autocomplete) autocomplete="{{ $autocomplete }}" @endif
                   @if ($required) required @endif
                   @if ($describedBy) aria-describedby="{{ $describedBy }}" @endif
                   @if ($error) aria-invalid="true" @endif
                   {{ $attributes->except('id') }}>
            <button type="button" class="input-action" data-toggle-password aria-label="Show password" aria-pressed="false"><x-icon name="eye" /></button>
        </div>
    @elseif (in_array($type, ['date', 'month'], true))
        {{-- Typed in the system date format (System settings); a calendar button opens the browser picker. --}}
        <div class="input-group date-input" data-date-input="{{ $type }}" data-date-format="{{ $type === 'month' ? \App\Support\DateFormat::monthPhp() : \App\Support\DateFormat::php() }}">
            <input id="{{ $id }}" name="{{ $name }}" type="text" inputmode="numeric" autocomplete="{{ $autocomplete ?? 'off' }}"
                   value="{{ \App\Support\DateFormat::forInput($current, $type) }}" class="input {{ $inputClass }}"
                   placeholder="{{ \App\Support\DateFormat::placeholder($type) }}" maxlength="{{ $type === 'month' ? 7 : 10 }}"
                   @if ($required) required @endif
                   aria-describedby="{{ trim($id.'-format '.$describedBy) }}"
                   @if ($error) aria-invalid="true" @endif
                   {{ $attributes->except(['id', 'placeholder', 'min', 'max']) }}>
            <input type="{{ $type }}" class="date-native" tabindex="-1" aria-hidden="true" data-date-native>
            <button type="button" class="input-action" data-date-picker aria-haspopup="dialog" aria-expanded="false" aria-label="{{ $type === 'month' ? 'Choose a month from a calendar' : 'Choose a date from a calendar' }}"><x-icon name="calendar" /></button>
        </div>
        <span class="sr-only" id="{{ $id }}-format">Format {{ \App\Support\DateFormat::placeholder($type) }}</span>
    @elseif ($type === 'textarea')
        <textarea id="{{ $id }}" name="{{ $name }}" class="textarea {{ $inputClass }}" @if ($required) required @endif
                  @if ($describedBy) aria-describedby="{{ $describedBy }}" @endif
                  {{ $attributes->except('id') }}>{{ $current }}</textarea>
    @elseif ($type === 'select')
        <select id="{{ $id }}" name="{{ $name }}" class="select {{ $inputClass }}" @if ($required) required @endif
                @if ($describedBy) aria-describedby="{{ $describedBy }}" @endif
                {{ $attributes->except('id') }}>
            {{ $slot }}
        </select>
    @else
        <input id="{{ $id }}" name="{{ $name }}" type="{{ $type }}" value="{{ $current }}" class="input {{ $inputClass }}"
               @if ($autocomplete) autocomplete="{{ $autocomplete }}" @endif
               @if ($required) required @endif
               @if ($describedBy) aria-describedby="{{ $describedBy }}" @endif
               @if ($error) aria-invalid="true" @endif
               {{ $attributes->except('id') }}>
    @endif
    @if ($hint)<span class="hint" id="{{ $id }}-hint">{{ $hint }}</span>@endif
    @if ($error)<span class="field-error" id="{{ $id }}-error">{{ $error }}</span>@endif
</div>
