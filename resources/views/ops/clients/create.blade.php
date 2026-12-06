<x-layouts.ops title="Add client">
    <div class="page-header">
        <div>
            <div class="breadcrumbs"><a href="{{ route('ops.clients.index') }}">Clients</a> <span>/</span> <span>Add client</span></div>
            <h1>Add client</h1>
            <p>Users, clusters, prices and settings are configured after the client is created.</p>
        </div>
    </div>
    <form method="POST" action="{{ route('ops.clients.store') }}" class="card">
        @csrf
        <div class="card-body">
            @include('ops.clients._profile-fields')
            <div class="grid grid-2">
                <x-field name="max_users" label="Maximum active users" type="number" min="1" max="500" :value="$company->max_users" required />
            </div>
        </div>
        <div class="card-footer row-between">
            <a href="{{ route('ops.clients.index') }}" class="btn btn-ghost">Cancel</a>
            <button type="submit" class="btn btn-primary"><x-icon name="check" /> Create client</button>
        </div>
    </form>
</x-layouts.ops>
