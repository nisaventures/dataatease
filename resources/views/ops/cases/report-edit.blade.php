@php
    $reports = app(\App\Services\Reports::class);
    $applicant = $order->applicant;
    $dob = old('applicant.date_of_birth', $applicant->date_of_birth ? \App\Support\DateFormat::forInput($applicant->date_of_birth, 'date') : null);
@endphp
<x-layouts.ops title="Edit Report">
    <div class="page-header">
        <div>
            <div class="breadcrumbs"><a href="{{ route('ops.cases.index') }}">Work Queues</a> <span>/</span> <a href="{{ route('ops.cases.show', [$order, 'tab' => 'documents']) }}">{{ $applicant->fullName() }} · {{ $order->reference }}</a> <span>/</span> <span>Edit Report</span></div>
            <h1>Edit Report</h1>
            <p>Correct a typo or a detail in this completed report. When you save, the client downloads the corrected PDF; the earlier version is kept under Files on the Documents &amp; Report tab. The report stays Completed.</p>
        </div>
        <div class="page-actions"><a href="{{ route('ops.cases.report', $order) }}" class="btn"><x-icon name="download" /> Current PDF</a></div>
    </div>
    @if ($errors->any())<div class="alert alert-danger" role="alert"><x-icon name="alert" /><span>Some details need attention. {{ $errors->first() }}</span></div>@endif
    @if ($order->reportUploads->isNotEmpty())
        <div class="alert alert-warning"><x-icon name="alert" /><span>The client currently downloads an uploaded PDF. When you save, it is replaced by the corrected report and kept as an earlier version.</span></div>
    @endif

    <form method="POST" action="{{ route('ops.cases.report.update', $order) }}" class="stack" novalidate>
        @csrf @method('PUT')
        <section class="card">
            <div class="card-header"><h3>Applicant</h3></div>
            <div class="card-body">
                <div class="grid grid-3">
                    <x-field name="applicant[first_name]" label="First Name" id="ra-first" required :value="old('applicant.first_name', $applicant->first_name)" />
                    <x-field name="applicant[middle_name]" label="Middle Name" id="ra-middle" :value="old('applicant.middle_name', $applicant->middle_name)" />
                    <x-field name="applicant[last_name]" label="Last Name" id="ra-last" required :value="old('applicant.last_name', $applicant->last_name)" />
                </div>
                <div class="grid grid-3">
                    <x-field name="applicant[date_of_birth]" label="Date of Birth" type="date" id="ra-dob" :value="$dob" hint="The report shows the year only." />
                </div>
                @foreach (['applicant.first_name', 'applicant.last_name', 'applicant.date_of_birth'] as $key)
                    @error($key)<p class="field-error">{{ $message }}</p>@enderror
                @endforeach
                <p class="small muted mb-0">Employer, school and reference names come from the applicant's information: correct them on the <a href="{{ route('ops.cases.show', [$order, 'tab' => 'applicant']) }}">Applicant tab</a>; the report picks up the change.</p>
            </div>
        </section>

        @foreach ($order->searches as $search)
            @php $finals = $search->results->where('state', 'final')->sortBy('id'); @endphp
            @continue($finals->isEmpty())
            <section class="card">
                <div class="card-header"><h3>{{ $search->product->name }}</h3><span class="small muted">Completed {{ $search->completed_at?->appDate() }}</span></div>
                <div class="card-body stack">
                    @foreach ($finals as $result)
                        <div>
                            @if ($title = $reports->entryTitle($result->entry))<h4 class="report-edit-entry">{{ $title }}</h4>@endif
                            <div class="{{ $search->product->result_layout === 'questions' ? 'form-qa' : 'form-grid' }}">
                                @foreach ($search->product->resultFields as $field)
                                    @php
                                        $name = 'results['.$result->id.']['.$field->key.']';
                                        $dot = 'results.'.$result->id.'.'.$field->key;
                                        $id = 're-'.$result->id.'-'.$field->key;
                                        $v = old($dot, $result->data[$field->key] ?? null);
                                        $err = $errors->first($dot);
                                    @endphp
                                    <div class="{{ $field->type === 'textarea' ? 'span-full' : '' }} qa-row">
                                        @switch($field->type)
                                            @case('yes_no')
                                                <fieldset class="field {{ $err ? 'has-error' : '' }}">
                                                    <legend class="label">{{ $field->label }}@if ($field->is_required)<span class="req" aria-hidden="true">*</span>@endif</legend>
                                                    <div class="row">
                                                        <label class="check"><input type="radio" name="{{ $name }}" value="yes" @checked($v === 'yes')> Yes</label>
                                                        <label class="check"><input type="radio" name="{{ $name }}" value="no" @checked($v === 'no')> No</label>
                                                    </div>
                                                    @if ($err)<span class="field-error">{{ $err }}</span>@endif
                                                </fieldset>
                                                @break
                                            @case('select')
                                                <div class="field {{ $err ? 'has-error' : '' }}">
                                                    <label class="label" for="{{ $id }}">{{ $field->label }}@if ($field->is_required)<span class="req" aria-hidden="true">*</span>@endif</label>
                                                    <select id="{{ $id }}" name="{{ $name }}" class="select">
                                                        <option value="">—</option>
                                                        @foreach ($field->options ?? [] as $opt)<option value="{{ $opt }}" @selected($v === $opt)>{{ $opt }}</option>@endforeach
                                                    </select>
                                                    @if ($err)<span class="field-error">{{ $err }}</span>@endif
                                                </div>
                                                @break
                                            @case('date')
                                            @case('end_date')
                                                @php $current = $field->type === 'end_date' && (old($dot.'__current') !== null ? (bool) old($dot.'__current') : $v === 'present'); @endphp
                                                <div class="field {{ $err ? 'has-error' : '' }}">
                                                    <label class="label" for="{{ $id }}">{{ $field->label }}@if ($field->is_required)<span class="req" aria-hidden="true">*</span>@endif</label>
                                                    @if ($field->type === 'end_date')
                                                        <label class="check"><input type="checkbox" name="results[{{ $result->id }}][{{ $field->key }}__current]" value="1" @checked($current)> Currently employed</label>
                                                    @endif
                                                    <div @if ($field->type === 'end_date') data-show-when="results[{{ $result->id }}][{{ $field->key }}__current]|!=|1" @endif>
                                                        <div class="input-group date-input" data-date-input="date" data-date-format="{{ \App\Support\DateFormat::php() }}">
                                                            <input id="{{ $id }}" name="{{ $name }}" type="text" inputmode="numeric" autocomplete="off" class="input" maxlength="10"
                                                                   value="{{ $v === 'present' ? '' : (preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $v) ? \App\Support\DateFormat::forInput($v, 'date') : $v) }}" placeholder="{{ \App\Support\DateFormat::placeholder() }}">
                                                            <input type="date" class="date-native" tabindex="-1" aria-hidden="true" data-date-native>
                                                            <button type="button" class="input-action" data-date-picker aria-label="Choose a date from a calendar"><x-icon name="calendar" /></button>
                                                        </div>
                                                    </div>
                                                    @if ($err)<span class="field-error">{{ $err }}</span>@endif
                                                </div>
                                                @break
                                            @case('textarea')
                                                <div class="field {{ $err ? 'has-error' : '' }}">
                                                    <label class="label" for="{{ $id }}">{{ $field->label }}@if ($field->is_required)<span class="req" aria-hidden="true">*</span>@endif</label>
                                                    <textarea id="{{ $id }}" name="{{ $name }}" class="textarea" rows="4">{{ $v }}</textarea>
                                                    @if ($err)<span class="field-error">{{ $err }}</span>@endif
                                                </div>
                                                @break
                                            @default
                                                <div class="field {{ $err ? 'has-error' : '' }}">
                                                    <label class="label" for="{{ $id }}">{{ $field->label }}@if ($field->is_required)<span class="req" aria-hidden="true">*</span>@endif</label>
                                                    <input id="{{ $id }}" name="{{ $name }}" type="{{ $field->type === 'number' ? 'number' : 'text' }}" class="input" value="{{ $v }}">
                                                    @if ($err)<span class="field-error">{{ $err }}</span>@endif
                                                </div>
                                        @endswitch
                                    </div>
                                @endforeach
                            </div>
                        </div>
                    @endforeach
                </div>
            </section>
        @endforeach

        <section class="card">
            <div class="card-body">
                <x-field name="reason" label="What Was Corrected" id="report-reason" required hint="For example: “Typo in the applicant's last name.” Recorded in the case history." />
            </div>
            <div class="card-footer row-between">
                <a href="{{ route('ops.cases.show', [$order, 'tab' => 'documents']) }}" class="btn btn-ghost">Cancel</a>
                <button type="submit" class="btn btn-primary"><x-icon name="check" /> Save and Update the Report</button>
            </div>
        </section>
    </form>
</x-layouts.ops>
