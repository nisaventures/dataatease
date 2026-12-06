@php $selected = old('products', $bundle->exists ? $bundle->products->pluck('id')->all() : []); @endphp
<div class="grid grid-2">
    <x-field name="name" label="Cluster name" :value="$bundle->name" :id="$prefix.'-name'" required />
    <x-field name="bundle_price" label="Fixed cluster price (optional)" type="number" step="0.01" min="0" :value="$bundle->bundle_price" :id="$prefix.'-price'" hint="Leave empty to bill each search at its price." />
</div>
<x-field name="description" label="Description" type="textarea" rows="2" :value="$bundle->description" :id="$prefix.'-desc'" />
<fieldset class="fieldset">
    <legend>Searches</legend>
    @error('products')<p class="field-error">{{ $message }}</p>@enderror
    @foreach ($byCategory as $category => $items)
        <p class="small muted mb-0 mt-0"><strong>{{ config("screening.product_categories.$category") }}</strong></p>
        <div class="check-grid mb-2">
            @foreach ($items as $product)
                <label class="check"><input type="checkbox" name="products[]" value="{{ $product->id }}" @checked(in_array($product->id, $selected))> {{ $product->name }}</label>
            @endforeach
        </div>
    @endforeach
</fieldset>
