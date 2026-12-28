{{-- Fields of a reporting template. Expects $t (template or new), $prefix, $bag. --}}
@php $err = $errors->getBag($bag); $old = fn ($k, $d) => $err->any() ? old($k, $d) : $d; @endphp
@if ($err->any())<div class="alert alert-danger" role="alert"><x-icon name="alert" /><span>{{ implode(' ', $err->all()) }}</span></div>@endif
<div class="grid grid-2">
    <x-field name="title" :id="$prefix.'-title'" label="Template Name" required maxlength="80" :value="$old('title', $t->title)" placeholder="e.g., No Record Found" />
    <x-field name="product_id" :id="$prefix.'-product'" label="Used For" type="select">
        <option value="">All Searches</option>
        @foreach ($products as $p)<option value="{{ $p->id }}" @selected((int) $old('product_id', $t->product_id) === $p->id)>{{ $p->name }}</option>@endforeach
    </x-field>
</div>
<x-field name="body" :id="$prefix.'-body'" label="Text" type="textarea" rows="5" required maxlength="5000" :value="$old('body', $t->body)" placeholder="No records were found for the applicant in the jurisdictions searched." />
<div class="row">
    <x-field name="sort" :id="$prefix.'-sort'" label="Order in Lists" type="number" min="0" max="999" :value="$old('sort', $t->sort ?? 0)" />
    <label class="check"><input type="hidden" name="is_active" value="0"><input type="checkbox" name="is_active" value="1" @checked($old('is_active', $t->exists ? $t->is_active : true))> In use</label>
</div>
