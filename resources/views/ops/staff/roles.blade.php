<x-layouts.ops title="Roles & Permissions">
    <div class="page-header">
        <div>
            <h1>Staff &amp; Roles</h1>
            <p>What each staff role may do. The Owner role always has every permission and cannot be narrowed. To give one person more or less than their role, open them under Staff.</p>
        </div>
    </div>
    @include('ops.staff._tabs')

    <form method="POST" action="{{ route('ops.roles.update') }}" class="stack">
        @csrf @method('PUT')
        <div class="table-wrap">
            <div class="table-scroll">
                <table class="table matrix">
                    <thead>
                        <tr>
                            <th>Permission</th>
                            @foreach ($roles as $role)
                                <th>{{ $role->name }}<span class="cell-sub">{{ $role->users_count }} {{ str('member')->plural($role->users_count) }}</span></th>
                            @endforeach
                        </tr>
                    </thead>
                    <tbody>
                    @foreach (config('roles.staff.groups') as $group => $groupPermissions)
                        <tr class="matrix-group"><th colspan="{{ $roles->count() + 1 }}" scope="colgroup">{{ $group }}</th></tr>
                    @foreach (array_values(array_intersect($groupPermissions, $permissions->all())) as $permission)
                        <tr>
                            <td class="cell-primary">{{ (config('roles.labels')[$permission] ?? $permission) }}<span class="cell-sub">{{ $permission }}</span></td>
                            @foreach ($roles as $role)
                                <td>
                                    @if ($role->name === 'Owner')
                                        <x-icon name="check" class="icon" /><span class="sr-only">Always allowed</span>
                                    @else
                                        <label class="check"><input type="checkbox" name="matrix[{{ $role->id }}][]" value="{{ $permission }}" @checked($role->permissions->contains('name', $permission))><span class="sr-only">{{ $role->name }}: {{ (config('roles.labels')[$permission] ?? $permission) }}</span></label>
                                    @endif
                                </td>
                            @endforeach
                        </tr>
                    @endforeach
                    @endforeach
                    </tbody>
                </table>
            </div>
        </div>
        <section class="card">
            <div class="card-body"><x-field name="reason" label="Reason for the Change" type="textarea" rows="2" required hint="Required. Recorded in the audit history." /></div>
            <div class="card-footer text-right"><button type="submit" class="btn btn-primary"><x-icon name="check" /> Save Permissions</button></div>
        </section>
    </form>

    <form method="POST" action="{{ route('ops.roles.store') }}" class="card mt-2">
        @csrf
        <div class="card-header"><h3>Add a Role</h3></div>
        <div class="card-body"><div class="grid grid-2"><x-field name="name" label="Role Name" id="role-name" required hint="For example: Verifications team" /></div></div>
        <div class="card-footer text-right"><button type="submit" class="btn"><x-icon name="plus" /> Add Role</button></div>
    </form>
</x-layouts.ops>
