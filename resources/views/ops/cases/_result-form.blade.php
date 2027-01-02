{{-- Findings form for one result (whole search, or one applicant entry). --}}
@php
    $result = $results->get($entry?->id ?? 0);
    $prefix = 'r'.($entry?->id ?? 0);
    $oldFor = (int) old('entry_id', -1) === ($entry?->id ?? 0) || (old('entry_id') === null && ! $entry);
    $value = fn ($key) => $oldFor && old('fields.'.$key) !== null ? old('fields.'.$key) : ($result?->data[$key] ?? null);
    // Drafts are open to everyone who enters findings; completed findings need "Edit completed findings".
    $locked = $search->isCompleted() && $result && ! auth('staff')->user()->can('results.edit');
    $canSave = auth('staff')->user()->can('results.enter') && ! $locked;
@endphp
{{-- Round 26: completed findings the role may not change show as a grayed-out, read-only form (no notice). --}}
<form method="POST" action="{{ route('ops.cases.search.save', [$order, $search->id]) }}" novalidate @class(['is-locked' => $locked])>
    @csrf
    @if ($entry)<input type="hidden" name="entry_id" value="{{ $entry->id }}">@endif
    <fieldset class="{{ $search->product->result_layout === 'questions' ? 'form-qa' : 'form-grid' }}" @disabled(! $canSave || $order->status === 'invited')>
        @php $contactWho = ['employment' => 'employer', 'education' => 'school'][$entry?->section_key] ?? null; @endphp
        @if ($contactWho && $search->product->resultFields->firstWhere('key', 'comment'))
            <div class="span-full qa-row contact-note">
                <span>If the applicant did not authorize Data At Ease to contact the {{ $contactWho }}:</span>
                <button type="button" class="btn btn-sm" data-fill-text="{{ $prefix }}-comment" data-text="The applicant did not authorize Data At Ease to contact the {{ $contactWho }}."><x-icon name="alert" /> Contact Not Authorized</button>
            </div>
        @endif
        @foreach ($search->product->resultFields as $field)
            @php $id = $prefix.'-'.$field->key; $v = $value($field->key); $err = $oldFor ? $errors->first('fields.'.$field->key) ?: $errors->first($field->key) : null; @endphp
            <div class="{{ in_array($field->type, ['textarea'], true) ? 'span-full' : '' }} qa-row">
                @switch($field->type)
                    @case('yes_no')
                        {{-- A radio group labelled by its question, laid out on the same grid as the other answers. --}}
                        <div class="field field-choice {{ $err ? 'has-error' : '' }}" role="radiogroup" aria-labelledby="{{ $id }}-label" @if ($field->is_required) aria-required="true" @endif>
                            <span class="label" id="{{ $id }}-label">{{ $field->label }}&#8288;@if ($field->is_required)<span class="req" aria-hidden="true">*</span>@endif @if ($field->is_record_flag)<span class="label-note">Flags {{ $field->flagAnswer() === 'no' ? 'No' : 'Yes' }}</span>@endif</span>
                            <div class="choice-row">
                                <label class="check"><input type="radio" name="fields[{{ $field->key }}]" value="yes" @checked($v === 'yes')> Yes</label>
                                <label class="check"><input type="radio" name="fields[{{ $field->key }}]" value="no" @checked($v === 'no')> No</label>
                            </div>
                            @if ($err)<span class="field-error">{{ $err }}</span>@endif
                        </div>
                        @break
                    @case('select')
                        <div class="field {{ $err ? 'has-error' : '' }}">
                            <label class="label" for="{{ $id }}">{{ $field->label }}@if ($field->is_required)<span class="req" aria-hidden="true">*</span>@endif</label>
                            <select id="{{ $id }}" name="fields[{{ $field->key }}]" class="select">
                                <option value="">—</option>
                                @foreach ($field->options ?? [] as $opt)<option value="{{ $opt }}" @selected($v === $opt)>{{ $opt }}</option>@endforeach
                            </select>
                            @if ($err)<span class="field-error">{{ $err }}</span>@endif
                        </div>
                        @break
                    @case('date')
                        <x-field name="fields[{{ $field->key }}]" :label="$field->label" type="date" :value="$v" :id="$id" :required="$field->is_required" />
                        @break
                    @case('end_date')
                        @php $current = $oldFor && old('fields') !== null ? (bool) old('fields.'.$field->key.'__current') : $v === 'present'; @endphp
                        <div class="field {{ $err ? 'has-error' : '' }}">
                            <label class="label" for="{{ $id }}">{{ $field->label }}@if ($field->is_required)<span class="req" aria-hidden="true">*</span>@endif</label>
                            <label class="check"><input type="checkbox" name="fields[{{ $field->key }}__current]" value="1" @checked($current)> Currently employed</label>
                            <div data-show-when="fields[{{ $field->key }}__current]|!=|1">
                                <div class="input-group date-input" data-date-input="date" data-date-format="{{ \App\Support\DateFormat::php() }}">
                                    <input id="{{ $id }}" name="fields[{{ $field->key }}]" type="text" inputmode="numeric" autocomplete="off" class="input" maxlength="10"
                                           value="{{ $v === 'present' ? '' : \App\Support\DateFormat::forInput($v, 'date') }}" placeholder="{{ \App\Support\DateFormat::placeholder() }}" aria-label="{{ $field->label }}">
                                    <input type="date" class="date-native" tabindex="-1" aria-hidden="true" data-date-native>
                                    <button type="button" class="input-action" data-date-picker aria-label="Choose a date from a calendar"><x-icon name="calendar" /></button>
                                </div>
                            </div>
                            @if ($err)<span class="field-error">{{ $err }}</span>@endif
                        </div>
                        @break
                    @case('textarea')
                        <div class="field {{ $err ? 'has-error' : '' }}">
                            @if (($reportingTemplates ?? collect())->isNotEmpty())
                                {{-- Reporting Templates: picking one adds its text to this box at the cursor. --}}
                                <div class="field-head">
                                    <label class="label" for="{{ $id }}">{{ $field->label }}@if ($field->is_required)<span class="req" aria-hidden="true">*</span>@endif</label>
                                    <label class="sr-only" for="{{ $id }}-template">Add a reporting template to {{ $field->label }}</label>
                                    <select id="{{ $id }}-template" class="select select-sm template-select" data-insert-template="{{ $id }}">
                                        <option value="">Insert a Template</option>
                                        @foreach ($reportingTemplates as $rt)<option value="{{ $rt->body }}">{{ $rt->title }}</option>@endforeach
                                    </select>
                                </div>
                            @else
                                <label class="label" for="{{ $id }}">{{ $field->label }}@if ($field->is_required)<span class="req" aria-hidden="true">*</span>@endif</label>
                            @endif
                            <textarea id="{{ $id }}" name="fields[{{ $field->key }}]" class="textarea" rows="4">{{ $v }}</textarea>
                            @if ($err)<span class="field-error">{{ $err }}</span>@endif
                        </div>
                        @break
                    @default
                        <div class="field {{ $err ? 'has-error' : '' }}">
                            <label class="label" for="{{ $id }}">{{ $field->label }}@if ($field->is_required)<span class="req" aria-hidden="true">*</span>@endif</label>
                            <input id="{{ $id }}" name="fields[{{ $field->key }}]" type="{{ $field->type === 'number' ? 'number' : 'text' }}" class="input" value="{{ $v }}">
                            @if ($err)<span class="field-error">{{ $err }}</span>@endif
                        </div>
                @endswitch
            </div>
        @endforeach
        @if ($search->isCompleted() && $result && ! $locked)
            <div class="span-full"><x-field name="reason" label="Reason for Changing Completed Findings" :id="$prefix.'-reason'" required hint="Saving changes to a completed search is recorded with this reason." /></div>
        @elseif ($result && $canSave)
            <div class="span-full"><x-field name="reason" label="Reason for Changing Findings" :id="$prefix.'-reason'" :value="$oldFor ? old('reason') : ''" maxlength="500" hint="Needed when you change saved findings. Kept in the case activity for staff; clients never see it." /></div>
        @endif
    </fieldset>
    @if ($canSave && $order->status !== 'invited')
        <div class="save-actions">
            <button type="submit" name="save" value="ongoing" class="btn btn-ongoing"><x-icon name="clock" /> Save &amp; Keep Going</button>
            <button type="submit" name="save" value="complete" class="btn btn-primary"><x-icon name="check-circle" /> Save &amp; Complete</button>
        </div>
    @endif
</form>
@if ($result && auth('staff')->user()->can('results.delete'))
    <details class="mt-1"><summary class="xsmall muted">Delete These Findings</summary>
        <form method="POST" action="{{ route('ops.cases.search.result.destroy', [$order, $search->id, $result->id]) }}" class="row mt-1">
            @csrf @method('DELETE')
            <input type="text" name="reason" class="input w-auto-grow" placeholder="Reason (required)" required minlength="5" aria-label="Reason for deleting">
            <button type="submit" class="btn btn-sm btn-danger"><x-icon name="trash" /> Delete</button>
        </form>
    </details>
@endif
