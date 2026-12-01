<div class="grid grid-2">
    <x-field name="label" label="Label" :value="$field->label" :id="$prefix.'-label'" required />
    <x-field name="type" label="Type" type="select" :id="$prefix.'-type'" required>
        @foreach (config('screening.field_types') as $key => $label)
            <option value="{{ $key }}" @selected($field->type === $key)>{{ $label }}</option>
        @endforeach
    </x-field>
</div>
<x-field name="options" label="Choices (for a choice list, one per line)" type="textarea" rows="3" :id="$prefix.'-options'" :value="implode(PHP_EOL, $field->options ?? [])" />
<div class="row">
    <label class="check"><input type="checkbox" name="is_required" value="1" @checked($field->is_required)> Required</label>
    <label class="check"><input type="checkbox" name="is_record_flag" value="1" @checked($field->is_record_flag)> Record flag (yes/no fields only)</label>
</div>
