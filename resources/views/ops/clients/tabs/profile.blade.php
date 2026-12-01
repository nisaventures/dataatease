<form method="POST" action="{{ route('ops.clients.update', $company) }}" class="card">
    @csrf @method('PUT')
    <fieldset class="card-body" @cannot('clients.manage') disabled @endcannot>
        @include('ops.clients._profile-fields')
    </fieldset>
    @can('clients.manage')
        <div class="card-footer text-right"><button type="submit" class="btn btn-primary"><x-icon name="check" /> Save profile</button></div>
    @endcan
</form>
