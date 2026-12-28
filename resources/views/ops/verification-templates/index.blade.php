<x-layouts.ops title="Candidate Templates">
    <div class="page-header">
        <div>
            <h1>Templates</h1>
            <p>Candidate Templates are ready-made emails, filled with the case's information when used. Every template in use is offered on a case's Email Candidate tab, where the text can be changed before sending. Verification templates are also offered on matching entries in the Applicant tab.</p>
        </div>
    </div>
    @include('ops.verification-templates._tabs')

    <details class="card details-card mb-2" id="new-template" @if ($errors->getBag('newTemplate')->any() || $templates->isEmpty()) open @endif>
        <summary><span><x-icon name="plus" class="icon" /> New Template</span><span class="small muted">Use placeholders such as {applicant_name}</span></summary>
        <form method="POST" action="{{ route('ops.verification-templates.store') }}#new-template" class="card-body stack">
            @csrf
            @include('ops.verification-templates._form', ['t' => new \App\Models\VerificationTemplate, 'prefix' => 'new', 'bag' => 'newTemplate'])
            <div class="text-right"><button class="btn btn-primary"><x-icon name="plus" /> Add Template</button></div>
        </form>
    </details>

    @foreach ($templates as $t)
        <section class="card mb-2" id="template-{{ $t->id }}">
            <div class="card-header row-between">
                <div><h3>{{ $t->name }} @unless ($t->is_active)<span class="badge">Not in use</span>@endunless</h3>
                    <span class="small muted">{{ \App\Models\VerificationTemplate::uses()[$t->section] ?? 'Any Email' }} · {{ $t->subject }}@if ($t->usesFullSsn()) · <span class="text-danger">Includes the full SSN</span>@endif</span></div>
            </div>
            <div class="card-body">
                <details @if ($errors->getBag('template'.$t->id)->any()) open @endif>
                    <summary class="small">Edit or Delete</summary>
                    <form method="POST" action="{{ route('ops.verification-templates.update', $t->id) }}#template-{{ $t->id }}" class="stack mt-1">
                        @csrf @method('PUT')
                        @include('ops.verification-templates._form', ['t' => $t, 'prefix' => 't'.$t->id, 'bag' => 'template'.$t->id])
                        <div class="row-between">
                            <button type="submit" form="delete-template-{{ $t->id }}" class="btn btn-sm btn-danger"><x-icon name="trash" /> Delete</button>
                            <button class="btn btn-primary btn-sm"><x-icon name="check" /> Save Template</button>
                        </div>
                    </form>
                    <form method="POST" action="{{ route('ops.verification-templates.destroy', $t->id) }}" id="delete-template-{{ $t->id }}" data-confirm="Delete the template “{{ $t->name }}”?">@csrf @method('DELETE')</form>
                </details>
            </div>
        </section>
    @endforeach
</x-layouts.ops>
