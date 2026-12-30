<x-layouts.portal title="Dashboard">
    <div class="page-header">
        <div>
            <h1>Welcome, {{ strtok($user->name, ' ') }}</h1>
            <p>{{ $company->name }} · Employment Screening Dashboard</p>
        </div>
        <div class="page-actions">
            @if (empty($portalPreview))
                <button type="button" class="btn" data-modal-open="customize-dashboard"><x-icon name="settings" /> Customize View</button>
                <a href="{{ route('portal.orders.create') }}" class="btn btn-primary"><x-icon name="plus" /> New Order</a>
            @endif
        </div>
    </div>
    @php
        $filterLink = fn (string $widget, string $period) => empty($portalPreview) ? route('portal.dashboard', array_merge(request()->only(['orders', 'searches']), [$widget => $period])).'#'.$widget.'-widget' : '#main';
    @endphp
    @include('partials.dashboard-grid', ['widgetDir' => 'portal.widgets', 'layoutUrl' => empty($portalPreview) ? route('portal.dashboard.layout') : null])
</x-layouts.portal>
