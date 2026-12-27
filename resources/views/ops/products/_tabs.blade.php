<nav class="tabs" aria-label="Searches">
    <a href="{{ route('ops.products.index') }}" class="tab" @if (request()->routeIs('ops.products.index')) aria-current="page" @endif>Searches</a>
    <a href="{{ route('ops.products.categories.index') }}" class="tab" @if (request()->routeIs('ops.products.categories.*')) aria-current="page" @endif>Search Categories</a>
</nav>
