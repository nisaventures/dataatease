<nav class="tabs" aria-label="Billing">
    <a href="{{ route('ops.billing.overview') }}" class="tab" @if (request()->routeIs('ops.billing.overview')) aria-current="page" @endif>Overview</a>
    <a href="{{ route('ops.billing.unbilled') }}" class="tab" @if (request()->routeIs('ops.billing.unbilled')) aria-current="page" @endif>Ready to Bill</a>
    <a href="{{ route('ops.billing.review') }}" class="tab" @if (request()->routeIs('ops.billing.review')) aria-current="page" @endif>Reopened After Invoice</a>
    <a href="{{ route('ops.billing.invoices') }}" class="tab" @if (request()->routeIs('ops.billing.invoices', 'ops.billing.invoice')) aria-current="page" @endif>Invoices</a>
    @can('billing.manage')<a href="{{ route('ops.billing.settings') }}" class="tab" @if (request()->routeIs('ops.billing.settings')) aria-current="page" @endif>Billing Details</a>@endcan
</nav>
