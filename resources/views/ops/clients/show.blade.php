<x-layouts.ops :title="$company->name">
    <div class="page-header">
        <div>
            <div class="breadcrumbs"><a href="{{ route('ops.clients.index') }}">Clients</a> <span>/</span> <span>{{ $company->name }}</span></div>
            <h1>{{ $company->name }}</h1>
            <p>
                <span class="badge {{ $company->status === 'active' ? 'badge-completed' : ($company->status === 'suspended' ? 'badge-ongoing' : '') }}">{{ ucfirst($company->status) }}</span>
                · Order IDs <strong>DAE-{{ $company->order_code }}-…</strong> · Client since {{ $company->created_at->format('F Y') }}
            </p>
        </div>
        @can('clients.impersonate-view')
            <div class="page-actions">
                @can('billing.view')<a href="{{ route('ops.billing.invoices', ['client' => $company->id]) }}" class="btn"><x-icon name="receipt" /> Invoices</a>@endcan
                <a href="{{ route('ops.clients.preview', $company) }}" class="btn" target="_blank" rel="noopener"><x-icon name="eye" /> View as client</a>
            </div>
        @endcan
    </div>

    <nav class="tabs" aria-label="Client settings">
        @foreach ($tabs as $key => $label)
            <a href="{{ route('ops.clients.show', [$company, 'tab' => $key]) }}" class="tab" @if ($tab === $key) aria-current="page" @endif>{{ $label }}</a>
        @endforeach
    </nav>

    @include('ops.clients.tabs.'.$tab)
</x-layouts.ops>
