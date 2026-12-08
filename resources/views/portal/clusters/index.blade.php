<x-layouts.portal title="Clusters">
    <div class="page-header">
        <div>
            <h1>Clusters</h1>
            <p>A cluster is a ready-made group of searches, for example, "Healthcare: Education, Employment, OIG". When you place an order, choose the cluster instead of selecting each search individually.</p>
        </div>
    </div>

    @php $newErrors = $errors->getBag('newCluster'); @endphp
    <details class="card details-card mb-2" id="new-cluster" @if ($newErrors->any() || $clusters->isEmpty()) open @endif>
        <summary><span><x-icon name="plus" class="icon" /> New cluster</span><span class="small muted">Name it and select its searches</span></summary>
        <form method="POST" action="{{ route('portal.clusters.store') }}#new-cluster" class="card-body stack">
            @csrf
            @if ($newErrors->any())<div class="alert alert-danger" role="alert"><x-icon name="alert" /><span>{{ implode(' ', $newErrors->all()) }}</span></div>@endif
            <div class="grid grid-2">
                <x-field name="name" label="Cluster name" required maxlength="120" :value="$newErrors->any() ? old('name') : null" placeholder="e.g., Cluster A – Healthcare" />
                <x-field name="description" label="Description (optional)" maxlength="255" :value="$newErrors->any() ? old('description') : null" placeholder="e.g., For nursing staff" />
            </div>
            @include('portal._search-picker', ['products' => $products, 'selected' => $newErrors->any() ? old('products', []) : []])
            <div class="text-right"><button class="btn btn-primary"><x-icon name="plus" /> Create cluster</button></div>
        </form>
    </details>

    @forelse ($clusters as $cluster)
        @php $bag = $errors->getBag('cluster'.$cluster->id); $locked = $cluster->bundle_price !== null; @endphp
        <section class="card mb-2" id="cluster-{{ $cluster->id }}">
            <div class="card-header row-between">
                <div>
                    <h3>{{ $cluster->name }} @unless ($cluster->is_active)<span class="badge">Not in use</span>@endunless</h3>
                    <span class="small muted">{{ $cluster->products->count() }} {{ str('search')->plural($cluster->products->count()) }}@if ($cluster->description) · {{ $cluster->description }}@endif
                        · {{ $cluster->isClientMade() ? 'Created by '.($cluster->createdBy?->name ?? 'your team') : 'Set up by Data At Ease' }}</span>
                </div>
            </div>
            <div class="card-body stack">
                <div class="type-list cluster-searches">@foreach ($cluster->products as $p)<span class="type-chip">{{ $p->name }}</span>@endforeach</div>
                @if ($locked)
                    <p class="small muted mb-0">This cluster has a fixed price agreed upon with Data At Ease. Please contact Data At Ease to change it.</p>
                @else
                    <details @if ($bag->any()) open @endif>
                        <summary class="small">Edit or delete</summary>
                        <form method="POST" action="{{ route('portal.clusters.update', $cluster->id) }}#cluster-{{ $cluster->id }}" class="stack mt-1">
                            @csrf @method('PUT')
                            @if ($bag->any())<div class="alert alert-danger" role="alert"><x-icon name="alert" /><span>{{ implode(' ', $bag->all()) }}</span></div>@endif
                            <div class="grid grid-2">
                                <x-field name="name" :id="'c'.$cluster->id.'-name'" label="Cluster name" required maxlength="120" :value="$bag->any() ? old('name') : $cluster->name" />
                                <x-field name="description" :id="'c'.$cluster->id.'-description'" label="Description (optional)" maxlength="255" :value="$bag->any() ? old('description') : $cluster->description" />
                            </div>
                            @include('portal._search-picker', ['products' => $products, 'selected' => $bag->any() ? old('products', []) : $cluster->products->pluck('id')->all(), 'openFirst' => false])
                            <label class="check"><input type="hidden" name="is_active" value="0"><input type="checkbox" name="is_active" value="1" @checked($cluster->is_active)> Offer this cluster when placing orders</label>
                            <div class="row-between">
                                <button type="submit" form="delete-cluster-{{ $cluster->id }}" class="btn btn-sm btn-danger"><x-icon name="trash" /> Delete</button>
                                <button class="btn btn-primary btn-sm"><x-icon name="check" /> Save cluster</button>
                            </div>
                        </form>
                        <form method="POST" action="{{ route('portal.clusters.destroy', $cluster->id) }}" id="delete-cluster-{{ $cluster->id }}" data-confirm="Delete the cluster “{{ $cluster->name }}”? Orders already placed are not affected.">@csrf @method('DELETE')</form>
                    </details>
                @endif
            </div>
        </section>
    @empty
        <div class="card"><div class="card-body empty"><x-icon name="layers" /><h3>No clusters yet</h3><p>Create your first cluster above.</p></div></div>
    @endforelse
</x-layouts.portal>
