<x-layouts.ops title="Products">
    <div class="page-header">
        <div>
            <h1>Product catalog</h1>
            <p>Every search Data At Ease offers. Changes apply to new orders; past orders keep what they were placed with.</p>
        </div>
        <div class="page-actions">
            <a href="{{ route('ops.products.create') }}" class="btn btn-primary"><x-icon name="plus" /> New product</a>
        </div>
    </div>
    @include('ops.products._tabs')

    <div class="table-wrap">
        <form class="table-toolbar" method="GET" action="{{ route('ops.products.index') }}" data-no-loading>
            <div class="segmented" role="group" aria-label="Filter by status">
                @foreach (['active' => 'Active', 'draft' => 'Draft', 'retired' => 'Retired', 'all' => 'All'] as $key => $label)
                    <a href="{{ route('ops.products.index', array_filter(['status' => $key, 'category' => $category, 'q' => $search])) }}" class="btn btn-sm" aria-pressed="{{ $status === $key ? 'true' : 'false' }}">{{ $label }}</a>
                @endforeach
            </div>
            <div class="row">
                <input type="hidden" name="status" value="{{ $status }}">
                <label class="sr-only" for="category">Category</label>
                <select id="category" name="category" class="select" data-autosubmit-select>
                    <option value="">All categories</option>
                    @foreach (\App\Models\ProductCategory::labels() as $key => $label)
                        <option value="{{ $key }}" @selected($category === $key)>{{ $label }}</option>
                    @endforeach
                </select>
                <label class="search-box">
                    <span class="sr-only">Search products</span>
                    <x-icon name="search" class="icon" />
                    <input type="search" name="q" value="{{ $search }}" class="input" placeholder="Search products">
                </label>
            </div>
        </form>
        <div class="table-scroll">
            <table class="table">
                <thead><tr><th>Product</th><th>Category</th><th>Status</th><th>Applicant information</th><th class="text-right">Result fields</th><th class="text-right">Standard price</th></tr></thead>
                <tbody>
                @forelse ($products as $product)
                    <tr>
                        <td class="cell-primary"><a href="{{ route('ops.products.edit', $product) }}">{{ $product->name }}</a><span class="cell-sub">{{ $product->code }}@if ($product->legacy_id) · legacy #{{ $product->legacy_id }}@endif</span></td>
                        <td>{{ $product->categoryLabel() }}</td>
                        <td><x-product-status :status="$product->status" /></td>
                        <td>{{ $product->requirements_count ? $product->requirements_count.' '.str('section')->plural($product->requirements_count) : 'Identity only' }}</td>
                        <td class="text-right num">{{ $product->result_fields_count }}</td>
                        <td class="text-right num">{{ $product->standard_price !== null ? '$'.number_format($product->standard_price, 2) : 'Not set' }}</td>
                    </tr>
                @empty
                    <tr><td colspan="6"><div class="empty"><x-icon name="box" /><p>No products match.</p></div></td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
    </div>
</x-layouts.ops>
