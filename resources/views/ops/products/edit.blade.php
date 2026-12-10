<x-layouts.ops :title="$product->name">
    <div class="page-header">
        <div>
            <div class="breadcrumbs"><a href="{{ route('ops.products.index') }}">Products</a> <span>/</span> <span>{{ $product->name }}</span></div>
            <h1>{{ $product->name }}</h1>
            <p><x-product-status :status="$product->status" /> · {{ $product->categoryLabel() }} · Code <code class="small">{{ $product->code }}</code></p>
        </div>
        <div class="page-actions">
            @if ($product->status === 'active')
                <button type="button" class="btn" data-modal-open="status-modal"><x-icon name="archive" /> Retire</button>
            @else
                <button type="button" class="btn btn-primary" data-modal-open="status-modal"><x-icon name="check-circle" /> {{ $product->status === 'draft' ? 'Activate' : 'Reactivate' }}</button>
            @endif
        </div>
    </div>
    @error('status')<div class="alert alert-danger"><x-icon name="alert" /><span>{{ $message }}</span></div>@enderror

    <nav class="tabs" aria-label="Product settings">
        @foreach ($tabs as $key => $label)
            <a href="{{ route('ops.products.edit', [$product, 'tab' => $key]) }}" class="tab" @if ($tab === $key) aria-current="page" @endif>{{ $label }}</a>
        @endforeach
    </nav>

    @include('ops.products.tabs.'.$tab)

    <dialog class="modal" id="status-modal" aria-labelledby="status-modal-title">
        @php $target = $product->status === 'active' ? 'retired' : 'active'; @endphp
        <form method="POST" action="{{ route('ops.products.status.update', $product) }}">
            @csrf @method('PUT')
            <input type="hidden" name="status" value="{{ $target }}">
            <div class="modal-header"><h3 id="status-modal-title">{{ $target === 'retired' ? 'Retire' : 'Activate' }} “{{ $product->name }}”?</h3><button type="button" class="btn btn-ghost btn-icon" data-modal-close aria-label="Close"><x-icon name="x" /></button></div>
            <div class="modal-body">
                <p class="small mt-0">{{ $target === 'retired'
                    ? 'Clients can no longer order it and it is removed from their clusters at ordering time. Past orders, reports and invoices still show it. You can reactivate it later.'
                    : 'Clients can order it immediately, and it can be added to clusters.' }}</p>
                <x-field name="reason" label="Reason" type="textarea" rows="2" id="status-reason" required />
            </div>
            <div class="modal-footer"><button type="button" class="btn" data-modal-close>Cancel</button><button type="submit" class="btn btn-primary">{{ $target === 'retired' ? 'Retire product' : 'Activate product' }}</button></div>
        </form>
    </dialog>
</x-layouts.ops>
