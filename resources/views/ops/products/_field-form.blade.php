<div class="grid grid-2">
    <x-field name="label" label="Label" :value="$field->label" :id="$prefix.'-label'" required />
    <x-field name="type" label="Type" type="select" :id="$prefix.'-type'" required>
        @foreach (config('screening.field_types') as $key => $label)
            <option value="{{ $key }}" @selected($field->type === $key)>{{ $label }}</option>
        @endforeach
    </x-field>
</div>
<x-field name="options" label="Choices (for a Choice List, One per Line)" type="textarea" rows="3" :id="$prefix.'-options'" :value="implode(PHP_EOL, $field->options ?? [])" />
<x-field name="flag" label="Flag for Review" type="select" :id="$prefix.'-flag'" hint="Yes / No questions only. Criminal and other record searches flag a Yes (record found); verifications flag a No (could not be verified). The first flag question also decides how the search is counted in Records Found.">
    <option value="none" @selected(! $field->is_record_flag)>No flag</option>
    <option value="yes" @selected($field->flagAnswer() === 'yes')>Flag when the answer is Yes</option>
    <option value="no" @selected($field->flagAnswer() === 'no')>Flag when the answer is No</option>
</x-field>
<label class="check"><input type="checkbox" name="is_required" value="1" @checked($field->is_required)> Required</label>
