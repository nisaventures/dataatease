<x-layouts.portal title="Packages">
    <div class="page-header">
        <div>
            <h1>Packages</h1>
            <p>A package is a custom-built collection formed by grouping individual searches together, for example, “Healthcare: Education, Employment, OIG.” When you place an order, choose the package instead of selecting each search individually.</p>
        </div>
    </div>

    @php $newErrors = $errors->getBag('newPackage'); @endphp
    <details class="card details-card mb-2" id="new-package" @if ($newErrors->any() || $packages->isEmpty()) open @endif>
        <summary><span><x-icon name="plus" class="icon" /> New Package</span><span class="small muted">Name it and select its searches</span></summary>
        <form method="POST" action="{{ route('portal.packages.store') }}#new-package" class="card-body stack">
            @csrf
            @if ($newErrors->any())<div class="alert alert-danger" role="alert"><x-icon name="alert" /><span>{{ implode(' ', $newErrors->all()) }}</span></div>@endif
            <div class="grid grid-2">
                <x-field name="name" label="Package Name" required maxlength="120" :value="$newErrors->any() ? old('name') : null" placeholder="e.g., Package A – Healthcare" />
                <x-field name="description" label="Description (Optional)" maxlength="255" :value="$newErrors->any() ? old('description') : null" placeholder="e.g., For nursing staff" />
            </div>
            @include('portal._search-picker', ['products' => $products, 'selected' => $newErrors->any() ? old('products', []) : []])
            <div class="text-right"><button class="btn btn-primary"><x-icon name="plus" /> Create Package</button></div>
        </form>
    </details>

    @forelse ($packages as $package)
        @php $bag = $errors->getBag('package'.$package->id); $locked = $package->bundle_price !== null; @endphp
        <section class="card mb-2" id="package-{{ $package->id }}">
            <div class="card-header row-between">
                <div>
                    <h3>{{ $package->name }} @unless ($package->is_active)<span class="badge">Not in use</span>@endunless</h3>
                    <span class="small muted">{{ $package->products->count() }} {{ str('search')->plural($package->products->count()) }}@if ($package->description) · {{ $package->description }}@endif
                        · {{ $package->isClientMade() ? 'Created by '.($package->createdBy?->name ?? 'your team') : 'Set up by Data At Ease' }}</span>
                </div>
            </div>
            <div class="card-body stack">
                <div class="type-list package-searches">@foreach ($package->products as $p)<span class="type-chip">{{ $p->name }}</span>@endforeach</div>
                @if ($locked)
                    <p class="small muted mb-0">This package has a fixed price agreed upon with Data At Ease. Please contact Data At Ease to change it.</p>
                @else
                    <details @if ($bag->any()) open @endif>
                        <summary class="small">Edit or Delete</summary>
                        <form method="POST" action="{{ route('portal.packages.update', $package->id) }}#package-{{ $package->id }}" class="stack mt-1">
                            @csrf @method('PUT')
                            @if ($bag->any())<div class="alert alert-danger" role="alert"><x-icon name="alert" /><span>{{ implode(' ', $bag->all()) }}</span></div>@endif
                            <div class="grid grid-2">
                                <x-field name="name" :id="'c'.$package->id.'-name'" label="Package Name" required maxlength="120" :value="$bag->any() ? old('name') : $package->name" />
                                <x-field name="description" :id="'c'.$package->id.'-description'" label="Description (Optional)" maxlength="255" :value="$bag->any() ? old('description') : $package->description" />
                            </div>
                            @include('portal._search-picker', ['products' => $products, 'selected' => $bag->any() ? old('products', []) : $package->products->pluck('id')->all(), 'openFirst' => false])
                            <label class="check"><input type="hidden" name="is_active" value="0"><input type="checkbox" name="is_active" value="1" @checked($package->is_active)> Offer this package when placing orders</label>
                            <div class="row-between">
                                <button type="submit" form="delete-package-{{ $package->id }}" class="btn btn-sm btn-danger"><x-icon name="trash" /> Delete</button>
                                <button class="btn btn-primary btn-sm"><x-icon name="check" /> Save Package</button>
                            </div>
                        </form>
                        <form method="POST" action="{{ route('portal.packages.destroy', $package->id) }}" id="delete-package-{{ $package->id }}" data-confirm="Delete the package “{{ $package->name }}”? Orders already placed are not affected.">@csrf @method('DELETE')</form>
                    </details>
                @endif
            </div>
        </section>
    @empty
        <div class="card"><div class="card-body empty"><x-icon name="layers" /><h3>No Packages Yet</h3><p>Create your first package above.</p></div></div>
    @endforelse
</x-layouts.portal>
