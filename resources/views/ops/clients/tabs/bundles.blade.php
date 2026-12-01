@php
    $byCategory = $products->groupBy('category');
    $bundleForm = function ($bundle, $prefix) use ($byCategory) {
        return compact('bundle', 'prefix', 'byCategory');
    };
@endphp
<div class="stack">
    <p class="muted mt-0">Bundles are named sets of searches this client orders with one click. Only active searches can be added. Removing a bundle does not affect past orders.</p>

    @forelse ($bundles as $bundle)
        <details class="card details-card">
            <summary>
                <span>{{ $bundle->name }} <span class="badge {{ $bundle->is_active ? 'badge-completed' : '' }}">{{ $bundle->is_active ? 'Active' : 'Inactive' }}</span></span>
                <span class="small muted">{{ $bundle->products->count() }} {{ str('search')->plural($bundle->products->count()) }}@if ($bundle->bundle_price) · ${{ number_format($bundle->bundle_price, 2) }}@endif</span>
            </summary>
            <div class="card-body">
                <p class="small">{{ $bundle->products->pluck('name')->implode(' · ') }}</p>
                @can('clients.manage')
                    <form method="POST" action="{{ route('ops.clients.bundles.update', [$company, $bundle]) }}">
                        @csrf @method('PUT')
                        @include('ops.clients.tabs._bundle-form', $bundleForm($bundle, 'b'.$bundle->id))
                        <div class="row-between">
                            <label class="check"><input type="checkbox" name="is_active" value="1" @checked($bundle->is_active)> Available for ordering</label>
                            <button type="submit" class="btn btn-primary btn-sm"><x-icon name="check" /> Save bundle</button>
                        </div>
                    </form>
                    <form method="POST" action="{{ route('ops.clients.bundles.destroy', [$company, $bundle]) }}" class="mt-2" data-confirm="Remove the bundle “{{ $bundle->name }}”? Past orders are not affected.">
                        @csrf @method('DELETE')
                        <button type="submit" class="btn btn-sm btn-ghost"><x-icon name="trash" /> Remove bundle</button>
                    </form>
                @endcan
            </div>
        </details>
    @empty
        <div class="card"><div class="card-body empty"><x-icon name="layers" /><h3>No bundles yet</h3><p>Create one below so this client can order a standard package in one step.</p></div></div>
    @endforelse

    @can('clients.manage')
        <form method="POST" action="{{ route('ops.clients.bundles.store', $company) }}" class="card">
            @csrf
            <div class="card-header"><h3>New bundle</h3></div>
            <div class="card-body">
                @include('ops.clients.tabs._bundle-form', $bundleForm(new \App\Models\Bundle, 'new'))
            </div>
            <div class="card-footer text-right"><button type="submit" class="btn btn-primary"><x-icon name="plus" /> Create bundle</button></div>
        </form>
    @endcan
</div>
