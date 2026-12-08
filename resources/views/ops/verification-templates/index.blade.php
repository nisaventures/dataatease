<x-layouts.ops title="Verification emails">
    <div class="page-header">
        <div>
            <h1>Verification emails</h1>
            <p>Ready-made emails to employers, schools, references, and licensing boards. On a case's Applicant tab, each entry offers the templates for its kind; the email opens filled with the applicant's information, ready to check and send.</p>
        </div>
    </div>

    <details class="card details-card mb-2" id="new-template" @if ($errors->getBag('newTemplate')->any() || $templates->isEmpty()) open @endif>
        <summary><span><x-icon name="plus" class="icon" /> New template</span><span class="small muted">Use placeholders such as {applicant_name}</span></summary>
        <form method="POST" action="{{ route('ops.verification-templates.store') }}#new-template" class="card-body stack">
            @csrf
            @include('ops.verification-templates._form', ['t' => new \App\Models\VerificationTemplate, 'prefix' => 'new', 'bag' => 'newTemplate'])
            <div class="text-right"><button class="btn btn-primary"><x-icon name="plus" /> Add template</button></div>
        </form>
    </details>

    @foreach ($templates as $t)
        <section class="card mb-2" id="template-{{ $t->id }}">
            <div class="card-header row-between">
                <div><h3>{{ $t->name }} @unless ($t->is_active)<span class="badge">Not in use</span>@endunless</h3>
                    <span class="small muted">{{ $t->section ? \App\Models\VerificationTemplate::SECTIONS[$t->section] : 'Any entry' }} · {{ $t->subject }}@if ($t->usesFullSsn()) · <span class="text-danger">includes the full SSN</span>@endif</span></div>
            </div>
            <div class="card-body">
                <details @if ($errors->getBag('template'.$t->id)->any()) open @endif>
                    <summary class="small">Edit or delete</summary>
                    <form method="POST" action="{{ route('ops.verification-templates.update', $t->id) }}#template-{{ $t->id }}" class="stack mt-1">
                        @csrf @method('PUT')
                        @include('ops.verification-templates._form', ['t' => $t, 'prefix' => 't'.$t->id, 'bag' => 'template'.$t->id])
                        <div class="row-between">
                            <button type="submit" form="delete-template-{{ $t->id }}" class="btn btn-sm btn-danger"><x-icon name="trash" /> Delete</button>
                            <button class="btn btn-primary btn-sm"><x-icon name="check" /> Save template</button>
                        </div>
                    </form>
                    <form method="POST" action="{{ route('ops.verification-templates.destroy', $t->id) }}" id="delete-template-{{ $t->id }}" data-confirm="Delete the template “{{ $t->name }}”?">@csrf @method('DELETE')</form>
                </details>
            </div>
        </section>
    @endforeach
</x-layouts.ops>
