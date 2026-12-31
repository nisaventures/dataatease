@php
    $editable = auth('staff')->user()->can('applicants.edit');
    // Verification email templates offered per kind of entry (employment, education, …).
    $verificationTemplates = collect(\App\Models\VerificationTemplate::SECTIONS)->keys()->mapWithKeys(fn ($s) => [$s => \App\Models\VerificationTemplate::query()->for($s)->get()]);
@endphp
<div class="grid grid-2">
    <section class="card">
        <div class="card-header"><h3>Personal Details</h3>@if ($editable)<a href="{{ route('ops.cases.applicant', [$order, 'identity']) }}" class="btn btn-sm"><x-icon name="pencil" /> Edit</a>@endif</div>
        <div class="card-body">
            <dl class="kv">
                <dt>Name</dt><dd>{{ $applicant->fullName() }}</dd>
                @if ($applicant->other_names)<dt>Other Names</dt><dd>{{ $applicant->other_names }}</dd>@endif
                <dt>Date of Birth</dt><dd>{{ $applicant->date_of_birth ? \App\Support\DateFormat::display($applicant->date_of_birth) : '—' }}</dd>
                <dt>Email</dt><dd>{{ $applicant->email }}</dd>
                <dt>Phone</dt><dd>{{ $applicant->phone ?: '—' }}</dd>
                <dt>SSN</dt>
                <dd>
                    <span id="full-id" class="reveal">{{ $applicant->maskedNationalId() ?? '—' }}</span>
                    @if ($applicant->national_id_last4)<button type="button" class="btn btn-sm btn-ghost" data-reveal-id="{{ route('ops.cases.reveal-id', $order) }}" aria-controls="full-id"><x-icon name="eye" /> Show Full Number</button>@endif
                </dd>
            </dl>
            <p class="xsmall muted mb-0">Showing the full number is recorded in the audit history.</p>
        </div>
    </section>
    @foreach (array_diff(array_keys(config('screening.sections')), ['identity', 'documents']) as $section)
        @php $schema = new \App\Services\Application\SectionSchema($section); $items = $entriesBySection->get($section, collect()); @endphp
        @continue($items->isEmpty() && ! in_array($section, $order->searches->flatMap(fn ($s) => $s->product->requirements->pluck('section_key'))->push('address')->all(), true))
        <section class="card">
            <div class="card-header"><h3>{{ $schema->label() }}</h3>@if ($editable)<a href="{{ route('ops.cases.applicant', [$order, $section]) }}" class="btn btn-sm"><x-icon name="pencil" /> Edit</a>@endif</div>
            <div class="card-body">
                @forelse ($items as $entry)
                    <div class="{{ $schema->isRepeatable() ? 'finding-entry' : '' }}">
                    @if ($schema->isRepeatable() && ($summary = $schema->summary($entry->data)))<h4 class="finding-title">{{ $summary }}</h4>@endif
                    <dl class="kv">
                        @foreach ($schema->fields() as $key => $field)
                            @continue(! isset($entry->data[$key]) || $entry->data[$key] === '')
                            <dt>{{ $field['label'] }}</dt><dd>{{ $schema->display($key, $entry->data[$key]) }}@if (isset($entry->original_data[$key]) && $entry->original_data[$key] !== $entry->data[$key]) <span class="xsmall muted">(applicant: {{ $schema->display($key, $entry->original_data[$key]) }})</span>@endif</dd>
                        @endforeach
                    </dl>
                    @if (($verificationTemplates[$section] ?? collect())->isNotEmpty() && auth('staff')->user()->can('cases.manage'))
                        <div class="verify-actions">
                            {{-- One button per entry; with several templates, the email page lets you switch between them. --}}
                            @php $vts = $verificationTemplates[$section]; @endphp
                            <a href="{{ route('ops.cases.verification-email', [$order, $entry->id]) }}" class="btn btn-sm" @if ($vts->count() > 1) title="{{ $vts->count() }} templates: choose one on the next page" @endif><x-icon name="mail" /> {{ $vts->count() === 1 ? $vts->first()->name : 'Send Verification Email' }}</a>
                        </div>
                    @endif
                    </div>
                @empty
                    <p class="muted mb-0">Nothing entered.</p>
                @endforelse
            </div>
        </section>
    @endforeach
</div>
