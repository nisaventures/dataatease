<x-layouts.ops title="Dashboard">
    <div class="page-header">
        <div>
            <h1>Good {{ now()->hour < 12 ? 'morning' : (now()->hour < 17 ? 'afternoon' : 'evening') }}, {{ strtok(auth('staff')->user()->name, ' ') }}</h1>
            <p>{{ now()->format('l') }}, {{ now()->appDate() }} · Atlanta time {{ now()->format('g:i A T') }}</p>
        </div>
        <div class="page-actions"><button type="button" class="btn" data-modal-open="customize-dashboard"><x-icon name="settings" /> Customize View</button></div>
    </div>
    @php $link = fn (array $q, string $anchor) => route('ops.dashboard', array_merge(request()->only(['clients', 'trend', 'client', 'off', 'pto']), $q)).'#'.$anchor; @endphp
    @include('partials.dashboard-grid', ['widgetDir' => 'ops.widgets', 'layoutUrl' => route('ops.dashboard.layout')])
</x-layouts.ops>
