<x-layouts.ops :title="$schema->label()">
    <div class="page-header">
        <div>
            <div class="breadcrumbs"><a href="{{ route('ops.cases.index') }}">Work queues</a> <span>/</span> <a href="{{ route('ops.cases.show', [$order, 'tab' => 'applicant']) }}">{{ $order->applicant->fullName() }} · {{ $order->reference }}</a> <span>/</span> <span>{{ $schema->label() }}</span></div>
            <h1>{{ $schema->label() }}</h1>
            <p>Changes are recorded with your name and reason. The applicant's original answers are kept.</p>
        </div>
    </div>
    @if ($errors->any())<div class="alert alert-danger" role="alert"><x-icon name="alert" /><span>{{ $errors->first() }}</span></div>@endif

    @if ($showForm)
        <form method="POST" action="{{ route('ops.cases.applicant.save', [$order, $section]) }}" class="card" novalidate>
            @csrf @method('PUT')
            @if ($editing && $schema->isRepeatable())<input type="hidden" name="entry_id" value="{{ $editing->id }}">@endif
            <div class="card-body">
                @include('application._fields')
                <x-field name="reason" label="Reason for the change" required id="section-reason" />
            </div>
            <div class="card-footer row-between">
                <a href="{{ $schema->isRepeatable() && $section !== 'identity' ? route('ops.cases.applicant', [$order, $section]) : route('ops.cases.show', [$order, 'tab' => 'applicant']) }}" class="btn btn-ghost">Cancel</a>
                <button type="submit" class="btn btn-primary"><x-icon name="check" /> Save</button>
            </div>
        </form>
    @else
        @php $noun = config("screening.sections.{$section}.entry", 'entry'); @endphp
        <ul class="entry-list">
            @forelse ($entries as $entry)
                <li class="entry">
                    <div><strong>{{ $schema->summary($entry->data) }}</strong>@if ($period = $schema->period($entry->data))<div class="small muted">{{ $period }}</div>@endif</div>
                    <div class="row">
                        <a href="{{ route('ops.cases.applicant', [$order, $section, 'entry' => $entry->id]) }}" class="btn btn-sm"><x-icon name="pencil" /> Edit</a>
                        <details><summary class="btn btn-sm btn-ghost"><x-icon name="trash" /></summary>
                            <form method="POST" action="{{ route('ops.cases.applicant.destroy', [$order, $section, $entry->id]) }}" class="row mt-1">
                                @csrf @method('DELETE')
                                <input type="text" name="reason" class="input" placeholder="Reason (required)" required minlength="5" aria-label="Reason for deleting">
                                <button type="submit" class="btn btn-sm btn-danger">Delete</button>
                            </form>
                        </details>
                    </div>
                </li>
            @empty
                <li class="entry entry-empty"><span class="muted">Nothing entered yet.</span></li>
            @endforelse
        </ul>
        <div class="row-between mt-2">
            <a href="{{ route('ops.cases.show', [$order, 'tab' => 'applicant']) }}" class="btn btn-ghost">Back to the case</a>
            <a href="{{ route('ops.cases.applicant', [$order, $section, 'entry' => 'new']) }}" class="btn btn-primary"><x-icon name="plus" /> Add {{ $noun }}</a>
        </div>
    @endif
</x-layouts.ops>
