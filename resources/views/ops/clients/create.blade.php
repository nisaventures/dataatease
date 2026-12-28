<x-layouts.ops title="Add Client">
    <div class="page-header">
        <div>
            <div class="breadcrumbs"><a href="{{ route('ops.clients.index') }}">Clients</a> <span>/</span> <span>Add client</span></div>
            <h1>Add Client</h1>
            <p>Users, packages, prices and settings are configured after the client is created.</p>
        </div>
    </div>
    <form method="POST" action="{{ route('ops.clients.store') }}" class="card">
        @csrf
        <div class="card-body">
            @include('ops.clients._profile-fields')
            <div class="grid grid-2">
                <x-field name="max_users" label="Maximum Active Users" type="number" min="1" max="500" :value="$company->max_users" required />
                <x-field name="order_notes" label="Notes for Data At Ease on New Orders" type="select" required hint="Choose Required to make the client write a note for Data At Ease with every new order.">
                    <option value="optional" @selected(old('order_notes', ($company->settings['order_notes_required'] ?? false) ? 'required' : 'optional') === 'optional')>Optional</option>
                    <option value="required" @selected(old('order_notes', ($company->settings['order_notes_required'] ?? false) ? 'required' : 'optional') === 'required')>Required</option>
                </x-field>
            </div>
        </div>
        <div class="card-footer row-between">
            <a href="{{ route('ops.clients.index') }}" class="btn btn-ghost">Cancel</a>
            <button type="submit" class="btn btn-primary"><x-icon name="check" /> Create Client</button>
        </div>
    </form>
</x-layouts.ops>
