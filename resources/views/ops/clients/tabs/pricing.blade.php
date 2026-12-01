<form method="POST" action="{{ route('ops.clients.pricing.update', $company) }}" class="stack">
    @csrf @method('PUT')
    <p class="muted mt-0">Set a price for this client only where it differs from the standard price. Leave a field empty to use the standard price. Prices are copied onto each order when it is placed, so changes never alter past orders.</p>
    <div class="table-wrap">
        <div class="table-scroll">
            <table class="table">
                <thead><tr><th>Search</th><th>Category</th><th class="text-right">Standard price</th><th class="text-right">Client price ({{ config('screening.currency') }})</th></tr></thead>
                <tbody>
                @foreach ($products as $product)
                    <tr>
                        <td class="cell-primary">{{ $product->name }}@if ($product->status === 'retired')<span class="cell-sub">Retired</span>@endif</td>
                        <td>{{ $product->categoryLabel() }}</td>
                        <td class="text-right num nowrap">{{ $product->standard_price !== null ? '$'.number_format($product->standard_price, 2) : 'Not set' }}</td>
                        <td class="text-right">
                            <label class="sr-only" for="price-{{ $product->id }}">Client price for {{ $product->name }}</label>
                            <input id="price-{{ $product->id }}" name="prices[{{ $product->id }}]" type="number" step="0.01" min="0" class="input input-money"
                                   value="{{ old('prices.'.$product->id, $prices[$product->id] ?? '') }}" placeholder="Standard" @cannot('pricing.manage') disabled @endcannot>
                        </td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        </div>
    </div>
    @can('pricing.manage')
        <section class="card">
            <div class="card-body">
                <x-field name="reason" label="Reason for the price change" type="textarea" rows="2" required hint="Required. Recorded with every price that changes." />
            </div>
            <div class="card-footer text-right"><button type="submit" class="btn btn-primary"><x-icon name="check" /> Save prices</button></div>
        </section>
    @endcan
</form>
