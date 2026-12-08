<nav class="tabs" aria-label="Products">
    <a href="{{ route('ops.products.index') }}" class="tab" @if (request()->routeIs('ops.products.index')) aria-current="page" @endif>Products</a>
    <a href="{{ route('ops.products.categories.index') }}" class="tab" @if (request()->routeIs('ops.products.categories.*')) aria-current="page" @endif>Search categories</a>
</nav>
