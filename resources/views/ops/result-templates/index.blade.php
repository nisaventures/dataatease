<x-layouts.ops title="Result wording">
    <div class="page-header">
        <div>
            <h1>Result wording</h1>
            <p>Standard wording for common findings, such as "No record found". Staff insert it with one click while entering findings, so reports read the same every time. Wording for "All search types" is offered on every search.</p>
        </div>
    </div>

    <div class="grid grid-2 mb-2 align-start">
        <form method="POST" action="{{ route('ops.result-templates.store') }}" class="card">
            @csrf
            <div class="card-header"><h2>Add wording</h2></div>
            <div class="card-body stack">
                <x-field name="title" label="Name" required maxlength="80" placeholder="e.g., No record found" />
                <x-field name="product_id" label="Search type" type="select">
                    <option value="">All search types</option>
                    @foreach ($products as $p)<option value="{{ $p->id }}" @selected((int) old('product_id', $product) === $p->id)>{{ $p->name }}</option>@endforeach
                </x-field>
                <x-field name="body" label="Wording" type="textarea" required rows="4" maxlength="5000" placeholder="No records were found for the applicant in the jurisdictions searched." />
                <x-field name="sort" label="Order in the list" type="number" min="0" max="999" value="0" hint="Lower numbers come first." />
                <input type="hidden" name="is_active" value="1">
            </div>
            <div class="card-footer"><button class="btn btn-primary"><x-icon name="plus" /> Add wording</button></div>
        </form>
        <div class="card">
            <div class="card-header"><h2>How it works</h2></div>
            <div class="card-body stack small">
                <p>On each search, text boxes in the findings form get an <strong>Insert wording</strong> menu with the wording for that search type and for all search types.</p>
                <p>Inserting adds the text at the cursor; staff can still edit it before saving. Changing wording here never changes reports that were already completed.</p>
                <p>Every change is recorded in the Activity Explorer.</p>
            </div>
        </div>
    </div>

    <div class="table-wrap">
        <form class="table-toolbar" method="GET" action="{{ route('ops.result-templates.index') }}" data-no-loading>
            <label class="sr-only" for="product">Search type</label>
            <select id="product" name="product" class="select" data-autosubmit-select>
                <option value="">Every search type</option>
                @foreach ($products as $p)<option value="{{ $p->id }}" @selected($product === $p->id)>{{ $p->name }}</option>@endforeach
            </select>
            <span class="small muted">{{ $templates->count() }} {{ str('wording')->plural($templates->count()) }}</span>
        </form>
        <div class="table-scroll">
            <table class="table">
                <thead><tr><th>Name</th><th>Search type</th><th>Wording</th><th>Status</th><th><span class="sr-only">Actions</span></th></tr></thead>
                <tbody>
                @forelse ($templates as $t)
                    <tr>
                        <td class="cell-primary">{{ $t->title }}</td>
                        <td>{{ $t->product?->name ?? 'All search types' }}</td>
                        <td class="small pre-wrap">{{ \Illuminate\Support\Str::limit($t->body, 160) }}</td>
                        <td><span class="badge {{ $t->is_active ? 'badge-completed' : '' }}">{{ $t->is_active ? 'In use' : 'Hidden' }}</span></td>
                        <td class="nowrap">
                            <details class="filters">
                                <summary class="small">Edit</summary>
                                <form method="POST" action="{{ route('ops.result-templates.update', $t->id) }}" class="stack mt-1">
                                    @csrf @method('PUT')
                                    <x-field name="title" :id="'t-title-'.$t->id" label="Name" :value="$t->title" required maxlength="80" />
                                    <x-field name="product_id" :id="'t-product-'.$t->id" label="Search type" type="select">
                                        <option value="">All search types</option>
                                        @foreach ($products as $p)<option value="{{ $p->id }}" @selected($t->product_id === $p->id)>{{ $p->name }}</option>@endforeach
                                    </x-field>
                                    <x-field name="body" :id="'t-body-'.$t->id" label="Wording" type="textarea" rows="4" :value="$t->body" required maxlength="5000" />
                                    <x-field name="sort" :id="'t-sort-'.$t->id" label="Order" type="number" min="0" max="999" :value="$t->sort" />
                                    <label class="check"><input type="hidden" name="is_active" value="0"><input type="checkbox" name="is_active" value="1" @checked($t->is_active)> In use</label>
                                    <div class="row"><button class="btn btn-sm btn-primary">Save</button></div>
                                </form>
                                <form method="POST" action="{{ route('ops.result-templates.destroy', $t->id) }}" class="mt-1" data-confirm="Delete this wording?">@csrf @method('DELETE')<button class="btn btn-sm btn-danger"><x-icon name="trash" /> Delete</button></form>
                            </details>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="5"><div class="empty"><x-icon name="quote" /><h3>No wording yet</h3><p>Add the phrases your team types most often.</p></div></td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
    </div>
</x-layouts.ops>
