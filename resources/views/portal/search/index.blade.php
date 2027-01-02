<x-layouts.portal title="Search">
    <div class="page-header">
        <div>
            <h1>Search</h1>
            <p>Find an order by applicant name, email, Order ID or your reference, or jump to an action.</p>
        </div>
    </div>
    <div class="card">
        <form method="GET" action="{{ route('portal.search') }}" class="card-body" data-no-loading>
            <label class="search-box"><span class="sr-only">Search</span><x-icon name="search" class="icon" /><input type="search" name="q" value="{{ $q }}" class="input" placeholder="Name, email, Order ID or action" autocomplete="off" autofocus></label>
        </form>
        <div id="portal-search-results" class="quick-search-page" aria-live="polite">
            @include('portal.search._results')
        </div>
    </div>
</x-layouts.portal>
