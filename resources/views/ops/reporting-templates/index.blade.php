<x-layouts.ops title="Reporting Templates">
    <div class="page-header">
        <div>
            <h1>Templates</h1>
            <p>Reporting Templates are ready-made text for the findings, such as “No records were found.” When entering the results of a search, choose one from the Insert a Template menu beside the Details or Comment box to add its text. The text can still be changed before saving. Templates for “All Searches” are offered on every search.</p>
        </div>
    </div>
    @include('ops.verification-templates._tabs')

    <details class="card details-card mb-2" id="new-template" @if ($errors->getBag('newTemplate')->any() || $templates->isEmpty()) open @endif>
        <summary><span><x-icon name="plus" class="icon" /> New Template</span><span class="small muted">Name it, choose the search and write the text</span></summary>
        <form method="POST" action="{{ route('ops.reporting-templates.store') }}" class="card-body stack">
            @csrf
            @include('ops.reporting-templates._form', ['t' => new \App\Models\ResultTemplate, 'prefix' => 'new', 'bag' => 'newTemplate'])
            <div class="text-right"><button class="btn btn-primary"><x-icon name="plus" /> Add Template</button></div>
        </form>
    </details>

    <form class="filter-row mb-2" method="GET" action="{{ route('ops.reporting-templates.index') }}" data-no-loading>
        <label class="sr-only" for="product">Search</label>
        <select id="product" name="product" class="select filter-select" data-autosubmit-select>
            <option value="">Every Search</option>
            @foreach ($products as $p)<option value="{{ $p->id }}" @selected($product === $p->id)>{{ $p->name }}</option>@endforeach
        </select>
        <span class="small muted">{{ $templates->count() }} {{ str('template')->plural($templates->count()) }}</span>
    </form>

    @forelse ($templates as $t)
        <section class="card mb-2" id="template-{{ $t->id }}">
            <div class="card-header row-between">
                <div><h3>{{ $t->title }} @unless ($t->is_active)<span class="badge">Not in use</span>@endunless</h3>
                    <span class="small muted">{{ $t->product?->name ?? 'All Searches' }}</span></div>
            </div>
            <div class="card-body">
                <p class="pre-wrap mt-0">{{ $t->body }}</p>
                <details @if ($errors->getBag('template'.$t->id)->any()) open @endif>
                    <summary class="small">Edit or Delete</summary>
                    <form method="POST" action="{{ route('ops.reporting-templates.update', $t->id) }}" class="stack mt-1">
                        @csrf @method('PUT')
                        @include('ops.reporting-templates._form', ['t' => $t, 'prefix' => 't'.$t->id, 'bag' => 'template'.$t->id])
                        <div class="row-between">
                            <button type="submit" form="delete-template-{{ $t->id }}" class="btn btn-sm btn-danger"><x-icon name="trash" /> Delete</button>
                            <button class="btn btn-primary btn-sm"><x-icon name="check" /> Save Template</button>
                        </div>
                    </form>
                    <form method="POST" action="{{ route('ops.reporting-templates.destroy', $t->id) }}" id="delete-template-{{ $t->id }}" data-confirm="Delete the template “{{ $t->title }}”?">@csrf @method('DELETE')</form>
                </details>
            </div>
        </section>
    @empty
        <div class="card"><div class="card-body"><div class="empty"><x-icon name="file" /><h3>No Templates Yet</h3><p>Add the findings text your team types most often.</p></div></div></div>
    @endforelse
</x-layouts.ops>
