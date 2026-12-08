{{-- Fields of a verification email template. Expects $t (template or new), $prefix, $bag. --}}
@php $err = $errors->getBag($bag); $old = fn ($k, $d) => $err->any() ? old($k, $d) : $d; @endphp
@if ($err->any())<div class="alert alert-danger" role="alert"><x-icon name="alert" /><span>{{ implode(' ', $err->all()) }}</span></div>@endif
<div class="grid grid-2">
    <x-field name="name" :id="$prefix.'-name'" label="Template name" required maxlength="120" :value="$old('name', $t->name)" placeholder="e.g., Employment verification request" />
    <x-field name="section" :id="$prefix.'-section'" label="Used for" type="select">
        <option value="">Any entry</option>
        @foreach (\App\Models\VerificationTemplate::SECTIONS as $key => $label)<option value="{{ $key }}" @selected($old('section', $t->section) === $key)>{{ $label }}</option>@endforeach
    </x-field>
</div>
<x-field name="subject" :id="$prefix.'-subject'" label="Subject" required maxlength="255" :value="$old('subject', $t->subject)" />
<x-field name="body" :id="$prefix.'-body'" label="Email text" type="textarea" rows="12" required maxlength="10000" :value="$old('body', $t->body)" />
<div class="placeholder-picker">
    <span class="small muted">Click to insert at the cursor:</span>
    @foreach ($placeholders as $group => $items)
        <div class="placeholder-group">
            <span class="xsmall muted">{{ $group }}</span>
            <div class="type-list">@foreach ($items as $key => $label)<button type="button" class="type-chip placeholder-chip" data-insert-placeholder="{{ '{'.$key.'}' }}" data-insert-target="{{ $prefix }}-body" title="{{ $label }}">{{ '{'.$key.'}' }}</button>@endforeach</div>
        </div>
    @endforeach
</div>
<div class="row">
    <x-field name="sort" :id="$prefix.'-sort'" label="Order in lists" type="number" min="0" max="999" :value="$old('sort', $t->sort ?? 0)" />
    <label class="check"><input type="hidden" name="is_active" value="0"><input type="checkbox" name="is_active" value="1" @checked($old('is_active', $t->exists ? $t->is_active : true))> In use</label>
</div>
