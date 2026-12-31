{{-- Package picker (round 21): same look as the à la carte picker. Find a package by its name or by a search it includes;
     the chosen package's searches are listed below the packages. Expects $bundles (with products) and $selectedId. --}}
@php $chosen = $bundles->firstWhere('id', $selectedId); @endphp
<div class="picker package-picker" data-package-picker>
    <div class="picker-toolbar">
        <label class="search-box picker-search">
            <span class="sr-only">Find a Package</span>
            <x-icon name="search" class="icon" />
            <input type="search" class="input" placeholder="Find a package or a search…" aria-describedby="package-filter-hint" data-package-filter autocomplete="off">
        </label>
        <span class="picker-count" data-package-count data-total="{{ $bundles->count() }}" aria-live="polite">{{ $bundles->count() }} {{ str('package')->plural($bundles->count()) }}</span>
        <span id="package-filter-hint" class="sr-only">Type a package name, or the name of a search to find the packages that include it.</span>
    </div>

    <p class="empty-note" data-package-empty hidden>No packages match. Try another word.</p>
    <div class="option-grid package-grid @if ($bundles->count() > 6) is-scrolling @endif" data-package-list>
        @foreach ($bundles as $bundle)
            @php
                $description = trim((string) $bundle->description);
                $description = preg_match('/^[\p{P}\s]*$/u', $description) ? '' : $description; // "-" and similar are not shown
                $count = $bundle->products->count();
            @endphp
            <label class="option" data-option="{{ mb_strtolower($bundle->name.' '.$bundle->products->pluck('name')->implode(' ')) }}">
                <input type="radio" name="bundle_id" value="{{ $bundle->id }}" @checked($bundle->id === $selectedId)
                       data-package-name="{{ $bundle->name }}" data-package-count="{{ $count }} {{ str('search')->plural($count) }}">
                <span class="option-text">
                    <span class="option-title">{{ $bundle->name }}</span>
                    <span class="option-sub">{{ $count }} {{ str('search')->plural($count) }}@if ($description) · {{ $description }}@endif</span>
                    <span class="package-includes" title="{{ $bundle->products->pluck('name')->implode(' · ') }}">{{ $bundle->products->pluck('name')->implode(' · ') }}</span>
                    <span class="type-list" data-package-chips hidden>@foreach ($bundle->products as $p)<span class="type-chip">{{ $p->name }}</span>@endforeach</span>
                </span>
            </label>
        @endforeach
    </div>
    <div class="package-selected" data-package-selected @if (! $chosen) hidden @endif aria-live="polite">
        <div class="package-selected-head"><span class="label">Selected Package</span><strong data-package-selected-name>{{ $chosen?->name }}</strong><span class="small muted" data-package-selected-count>{{ $chosen ? $chosen->products->count().' '.str('search')->plural($chosen->products->count()) : '' }}</span></div>
        <div class="type-list" data-package-selected-chips>@if ($chosen)@foreach ($chosen->products as $p)<span class="type-chip">{{ $p->name }}</span>@endforeach @endif</div>
    </div>
</div>
