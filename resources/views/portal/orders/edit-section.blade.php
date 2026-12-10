<x-layouts.portal :title="$schema->label()">
    <div class="page-header">
        <div>
            <div class="breadcrumbs"><a href="{{ route('portal.orders.index') }}">Orders</a> <span>/</span> <a href="{{ route('portal.orders.show', $order) }}">{{ $order->reference }}</a> <span>/</span> <span>{{ $schema->label() }}</span></div>
            <h1>{{ $schema->label() }}</h1>
            <p>{{ $order->applicant->fullName() }} · Changes are allowed while the order is Requested. The applicant's original answers are kept.</p>
        </div>
    </div>

    @if ($errors->any())
        <div class="alert alert-danger" role="alert"><x-icon name="alert" /><span>{{ $errors->first() }}</span></div>
    @endif

    @if ($showForm)
        <form method="POST" action="{{ route('portal.orders.save-section', [$order, $section]) }}" class="card" novalidate>
            @csrf @method('PUT')
            @if ($editing && $schema->isRepeatable())<input type="hidden" name="entry_id" value="{{ $editing->id }}">@endif
            <div class="card-body">@include('application._fields')</div>
            <div class="card-footer row-between">
                <a href="{{ $schema->isRepeatable() && $section !== 'identity' ? route('portal.orders.edit-section', [$order, $section]) : route('portal.orders.show', $order) }}" class="btn btn-ghost">Cancel</a>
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
                        <a href="{{ route('portal.orders.edit-section', [$order, $section, 'entry' => $entry->id]) }}" class="btn btn-sm"><x-icon name="pencil" /> Edit</a>
                        <form method="POST" action="{{ route('portal.orders.destroy-entry', [$order, $section, $entry->id]) }}" class="inline-form" data-confirm="Remove this {{ $noun }}?">
                            @csrf @method('DELETE')
                            <button type="submit" class="btn btn-sm btn-ghost" aria-label="Remove"><x-icon name="trash" /></button>
                        </form>
                    </div>
                </li>
            @empty
                <li class="entry entry-empty"><span class="muted">Nothing entered yet.</span></li>
            @endforelse
        </ul>
        <div class="row-between mt-2">
            <a href="{{ route('portal.orders.show', $order) }}" class="btn btn-ghost">Back to the order</a>
            <a href="{{ route('portal.orders.edit-section', [$order, $section, 'entry' => 'new']) }}" class="btn btn-primary"><x-icon name="plus" /> Add {{ $noun }}</a>
        </div>
    @endif
</x-layouts.portal>
