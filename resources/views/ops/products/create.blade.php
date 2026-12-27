<x-layouts.ops title="New Search">
    <div class="page-header">
        <div>
            <div class="breadcrumbs"><a href="{{ route('ops.products.index') }}">Searches</a> <span>/</span> <span>New Search</span></div>
            <h1>New Search</h1>
            <p>The search starts as a draft with a standard “record found” result form. Configure it, then activate it.</p>
        </div>
    </div>
    <form method="POST" action="{{ route('ops.products.store') }}" class="card">
        @csrf
        <div class="card-body">@include('ops.products._details-fields')</div>
        <div class="card-footer row-between">
            <a href="{{ route('ops.products.index') }}" class="btn btn-ghost">Cancel</a>
            <button type="submit" class="btn btn-primary"><x-icon name="check" /> Create Draft</button>
        </div>
    </form>
</x-layouts.ops>
