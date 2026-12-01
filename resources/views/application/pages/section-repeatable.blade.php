@php $schema = $page->schema(); $need = max($page->minEntries, 1); $noun = config("screening.sections.{$page->section}.entry", 'entry'); @endphp
<p class="small">
    @if ($page->yearsHistory) Cover at least the last <strong>{{ $page->yearsHistory }} years</strong>. @endif
    Add at least <strong>{{ $need }} {{ str($noun)->plural($need) }}</strong>{{ $page->maxEntries ? ', up to '.$page->maxEntries : '' }}.
</p>

@if (! empty($entryMode))
    <section class="card mt-2">
        <div class="card-header"><h3>{{ $editing ? 'Edit' : 'Add' }} {{ $noun }}</h3></div>
        <form method="POST" action="{{ $editing ? $ctx->route('entries.update', ['page' => $page->key, 'entry' => $editing->id]) : $ctx->route('entries.store', ['page' => $page->key]) }}" novalidate>
            @csrf @if ($editing) @method('PUT') @endif
            <div class="card-body">@include('application._fields', ['schema' => $schema])</div>
            <div class="card-footer row-between">
                <a href="{{ $ctx->route('page', ['page' => $page->key]) }}" class="btn btn-ghost">Cancel</a>
                <button type="submit" class="btn btn-primary"><x-icon name="check" /> Save</button>
            </div>
        </form>
    </section>
@else
    <ul class="entry-list mt-2">
        @forelse ($entries as $entry)
            <li class="entry">
                <div>
                    <strong>{{ $schema->summary($entry->data) }}</strong>
                    @if ($period = $schema->period($entry->data))<div class="small muted">{{ $period }}</div>@endif
                </div>
                <div class="row">
                    <a href="{{ $ctx->route('page', ['page' => $page->key, 'entry' => $entry->id]) }}" class="btn btn-sm"><x-icon name="pencil" /> Edit</a>
                    <form method="POST" action="{{ $ctx->route('entries.destroy', ['page' => $page->key, 'entry' => $entry->id]) }}" class="inline-form" data-confirm="Remove this entry?">
                        @csrf @method('DELETE')
                        <button type="submit" class="btn btn-sm btn-ghost" aria-label="Remove {{ $schema->summary($entry->data) }}"><x-icon name="trash" /></button>
                    </form>
                </div>
            </li>
        @empty
            <li class="entry entry-empty"><span class="muted">Nothing added yet.</span></li>
        @endforelse
    </ul>
    @if (! $page->maxEntries || $entries->count() < $page->maxEntries)
        <a href="{{ $ctx->route('page', ['page' => $page->key, 'entry' => 'new']) }}" class="btn mt-2"><x-icon name="plus" /> Add {{ $entries->isEmpty() ? '' : 'another ' }}{{ $noun }}</a>
    @endif
    @error('entries')<p class="field-error mt-2">{{ $message }}</p>@enderror

    <form method="POST" action="{{ $ctx->route('page.save', ['page' => $page->key]) }}">
        @csrf
        @include('application._nav')
    </form>
@endif
