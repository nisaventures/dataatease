<x-layouts.portal title="Dashboard">
    <div class="page-header">
        <div>
            <h1>Welcome, {{ strtok($user->name, ' ') }}</h1>
            <p>{{ $company->name }} · Employment Screening Dashboard</p>
        </div>
        @if (empty($portalPreview))
            {{-- Round 27: find an order or an action; the top matches appear as you type, Enter shows them all. --}}
            <form method="GET" action="{{ route('portal.search') }}" class="quick-search" role="search" data-quick-search data-no-loading>
                <label class="search-box"><span class="sr-only">Search orders and actions</span><x-icon name="search" class="icon" /><input type="search" name="q" class="input" placeholder="Search orders or actions" autocomplete="off" aria-controls="quick-search-panel" aria-expanded="false" data-quick-search-input></label>
                <div class="quick-search-panel glass glass-strong" id="quick-search-panel" hidden data-quick-search-panel></div>
            </form>
        @endif
    </div>
    @php
        $filterLink = fn (string $widget, string $period) => empty($portalPreview) ? route('portal.dashboard', array_merge(request()->only(['orders', 'searches']), [$widget => $period])).'#'.$widget.'-widget' : '#main';
    @endphp
    @include('partials.dashboard-grid', ['widgetDir' => 'portal.widgets', 'layoutUrl' => empty($portalPreview) ? route('portal.dashboard.layout') : null])
</x-layouts.portal>
