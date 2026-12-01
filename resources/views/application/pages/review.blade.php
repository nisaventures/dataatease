@php
    $applicant = $order->applicant;
    $identity = new \App\Services\Application\SectionSchema('identity');
@endphp
<p>Please check your answers. Use <strong>Edit</strong> to change anything before you submit.</p>

<section class="card mt-2">
    <div class="card-header"><h3>Personal details</h3>@if ($p = $form->pages()->firstWhere('section', 'identity'))<a href="{{ $ctx->route('page', ['page' => $p->key]) }}" class="btn btn-sm">Edit</a>@endif</div>
    <div class="card-body">
        <dl class="summary">
            <dt>Name</dt><dd>{{ $applicant->fullName() }}</dd>
            @if ($applicant->other_names)<dt>Other names</dt><dd>{{ $applicant->other_names }}</dd>@endif
            <dt>Date of birth</dt><dd>{{ $applicant->date_of_birth ? \Carbon\Carbon::parse($applicant->date_of_birth)->format('M j, Y') : '—' }}</dd>
            <dt>Email</dt><dd>{{ $applicant->email }}</dd>
            <dt>Phone</dt><dd>{{ $applicant->phone ?: '—' }}</dd>
            <dt>ID number</dt><dd>{{ $applicant->maskedNationalId() ?? '—' }}</dd>
        </dl>
    </div>
</section>

@foreach ($form->pages()->where('type', 'section') as $p)
    @continue($p->section === 'identity')
    @php $schema = $p->schema(); $items = $entriesBySection->get($p->section, collect()); @endphp
    <section class="card mt-2">
        <div class="card-header"><h3>{{ $p->title }}</h3><a href="{{ $ctx->route('page', ['page' => $p->key]) }}" class="btn btn-sm">Edit</a></div>
        <div class="card-body">
            @forelse ($items as $entry)
                <dl class="summary {{ ! $loop->first ? 'mt-2' : '' }}">
                    @foreach ($schema->fields() as $key => $field)
                        @continue(! array_key_exists($key, $entry->data) || $entry->data[$key] === null || $entry->data[$key] === '')
                        <dt>{{ $field['label'] }}</dt><dd>{{ $schema->display($key, $entry->data[$key]) }}</dd>
                    @endforeach
                </dl>
            @empty
                <p class="muted mb-0">Nothing entered.</p>
            @endforelse
        </div>
    </section>
@endforeach

@if ($allDocuments->isNotEmpty())
    <section class="card mt-2">
        <div class="card-header"><h3>Documents</h3></div>
        <div class="card-body"><ul class="small mb-0">@foreach ($allDocuments as $doc)<li>{{ $doc->categoryLabel() }}: {{ $doc->original_name }}</li>@endforeach</ul></div>
    </section>
@endif

<form method="POST" action="{{ $ctx->route('submit') }}" class="mt-3">
    @csrf
    @if (! $ready)
        <div class="alert alert-warning"><x-icon name="alert" /><span>Some pages are not complete yet. <a href="{{ $ctx->route('page', ['page' => $form->firstIncomplete()->key]) }}">Go to the first one</a>.</span></div>
    @endif
    <label class="check"><input type="checkbox" name="attest" value="1" required> {{ $ctx->isApplicant() ? 'I confirm that the information I have given is true and complete.' : 'I confirm the information given is true and complete to the best of my knowledge, as provided by the applicant.' }}</label>
    @include('application._nav', ['label' => 'Submit'])
</form>
