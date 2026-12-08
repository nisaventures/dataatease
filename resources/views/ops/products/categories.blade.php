<x-layouts.ops title="Search categories">
    <div class="page-header">
        <div>
            <h1>Product catalog</h1>
            <p>Search categories are the groups searches are listed under: in the product catalog, on the client's order pages, and when building clusters. Renaming a category updates it everywhere at once.</p>
        </div>
    </div>
    @include('ops.products._tabs')

    @php $newErrors = $errors->getBag('newCategory'); @endphp
    <div class="grid grid-2 mb-2 align-start">
        <form method="POST" action="{{ route('ops.products.categories.store') }}" class="card">
            @csrf
            <div class="card-header"><h2>Add a category</h2></div>
            <div class="card-body stack">
                <x-field name="name" id="new-category-name" label="Category name" required maxlength="60" :value="$newErrors->any() ? old('name') : null" placeholder="e.g., Healthcare checks" />
                @if ($newErrors->has('name'))<p class="field-error">{{ $newErrors->first('name') }}</p>@endif
                <x-field name="sort" id="new-category-sort" label="Position (optional)" type="number" min="0" max="9999" hint="Lower numbers are listed first. Leave empty to add it at the end." />
            </div>
            <div class="card-footer"><button class="btn btn-primary"><x-icon name="plus" /> Add category</button></div>
        </form>
        <div class="card">
            <div class="card-header"><h2>How it works</h2></div>
            <div class="card-body stack small">
                <p>Choose a product's category on its <strong>Details</strong> tab under Products.</p>
                <p><strong>Hidden</strong> categories can no longer be chosen for products, but products already in them keep showing under them.</p>
                <p>A category can be deleted only when no product uses it. <strong>System</strong> categories can be renamed or hidden but not deleted: Verifications opens the verification screen when staff process a search, Drug testing is used when importing data from the previous system, and Other is the general fallback.</p>
                <p>Every change is recorded in the Activity Explorer.</p>
            </div>
        </div>
    </div>

    <div class="table-wrap">
        <div class="table-scroll">
            <table class="table">
                <thead><tr><th>Position</th><th>Category</th><th class="text-right">Products</th><th>Status</th><th><span class="sr-only">Actions</span></th></tr></thead>
                <tbody>
                @foreach ($categories as $c)
                    @php $bag = $errors->getBag('category'.$c->id); $used = (int) ($counts[$c->key] ?? 0); @endphp
                    <tr id="category-{{ $c->id }}">
                        <td class="num">{{ $c->sort }}</td>
                        <td class="cell-primary">{{ $c->name }}@if ($c->is_system)<span class="cell-sub">System category</span>@endif</td>
                        <td class="text-right num">@if ($used)<a href="{{ route('ops.products.index', ['category' => $c->key, 'status' => 'all']) }}">{{ $used }}</a>@else 0 @endif</td>
                        <td><span class="badge {{ $c->is_active ? 'badge-completed' : '' }}">{{ $c->is_active ? 'In use' : 'Hidden' }}</span></td>
                        <td class="nowrap">
                            <details class="filters" @if ($bag->any()) open @endif>
                                <summary class="small">Edit</summary>
                                <form method="POST" action="{{ route('ops.products.categories.update', $c) }}#category-{{ $c->id }}" class="stack mt-1">
                                    @csrf @method('PUT')
                                    <x-field name="name" :id="'c-name-'.$c->id" label="Category name" :value="$bag->any() ? old('name') : $c->name" required maxlength="60" />
                                    @if ($bag->has('name'))<p class="field-error">{{ $bag->first('name') }}</p>@endif
                                    <x-field name="sort" :id="'c-sort-'.$c->id" label="Position" type="number" min="0" max="9999" :value="$bag->any() ? old('sort') : $c->sort" />
                                    <label class="check"><input type="hidden" name="is_active" value="0"><input type="checkbox" name="is_active" value="1" @checked($c->is_active)> Can be chosen for products</label>
                                    <div class="row"><button class="btn btn-sm btn-primary">Save</button></div>
                                </form>
                                @unless ($c->is_system)
                                    <form method="POST" action="{{ route('ops.products.categories.destroy', $c) }}" class="mt-1" data-confirm="Delete the category “{{ $c->name }}”?">@csrf @method('DELETE')<button class="btn btn-sm btn-danger" @disabled($used > 0) @if ($used) title="Move its products to another category first" @endif><x-icon name="trash" /> Delete</button></form>
                                @endunless
                            </details>
                        </td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        </div>
    </div>
</x-layouts.ops>
