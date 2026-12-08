<div class="grid grid-2">
    <x-field name="name" label="Product name" :value="$product->name" required hint="Shown to clients when ordering and on reports." />
    <x-field name="category" label="Category" type="select" required hint="Manage the list under Products > Search categories.">
        @foreach (\App\Models\ProductCategory::choices($product->category) as $key => $label)
            <option value="{{ $key }}" @selected(old('category', $product->category) === $key)>{{ $label }}</option>
        @endforeach
    </x-field>
</div>
<x-field name="description" label="Description" type="textarea" rows="3" :value="$product->description" hint="Shown to clients when they choose searches." />
<div class="grid grid-3">
    <x-field name="standard_price" label="Standard price ({{ config('screening.currency') }})" type="number" step="0.01" min="0" :value="$product->standard_price" hint="Clients can have their own price." />
    <x-field name="turnaround_days" label="Target turnaround (business days)" type="number" min="0" max="365" :value="$product->turnaround_days" hint="Internal only. Never shown to clients." />
    <x-field name="source_url" label="Official search source" type="url" :value="$product->source_url" placeholder="https://" hint="Opened by staff when processing." />
</div>
<label class="check mb-2"><input type="hidden" name="per_entry" value="0"><input type="checkbox" name="per_entry" value="1" @checked(old('per_entry', $product->per_entry))> One result per applicant entry (for example, one per employer or reference)</label>
