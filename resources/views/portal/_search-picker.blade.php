{{-- Search picker (checkbox list grouped by category, with filter). Expects $products (grouped by category) and $selected (ids). --}}
@php $selected = array_map('intval', $selected ?? []); $inputName = $inputName ?? 'products[]'; @endphp
<div class="picker" data-picker>
    <div class="picker-toolbar">
        <label class="search-box picker-search">
            <span class="sr-only">Find a search</span>
            <x-icon name="search" class="icon" />
            <input type="search" class="input" placeholder="Find a search, e.g., county, OIG, drug…" data-picker-filter autocomplete="off">
        </label>
        <span class="picker-count" data-picker-count aria-live="polite">{{ count($selected) }} selected</span>
        <button type="button" class="btn btn-sm btn-ghost" data-picker-clear>Clear</button>
    </div>
    <p class="empty-note" data-picker-empty hidden>No searches match. Try another word.</p>
    @foreach ($products as $category => $items)
        <details class="picker-group" data-picker-group @if (($openFirst ?? true) && $loop->first || $items->pluck('id')->intersect($selected)->isNotEmpty()) open @endif>
            <summary>
                <span>{{ config("screening.product_categories.$category") }}</span>
                <span class="picker-group-meta"><span data-group-selected></span>{{ $items->count() }}</span>
            </summary>
            <div class="option-grid">
                @foreach ($items as $product)
                    <label class="option" data-option="{{ mb_strtolower($product->name.' '.$product->code.' '.config("screening.product_categories.$category")) }}">
                        <input type="checkbox" name="{{ $inputName }}" value="{{ $product->id }}" @checked(in_array($product->id, $selected, true))>
                        <span class="option-text">
                            <span class="option-title">{{ $product->name }}</span>
                            @if ($product->description)<span class="option-sub">{{ \Illuminate\Support\Str::limit($product->description, 90) }}</span>@endif
                        </span>
                    </label>
                @endforeach
            </div>
        </details>
    @endforeach
</div>
