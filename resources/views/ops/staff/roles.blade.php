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

    {{-- Two-step login per role (round 25) --}}
    <form method="POST" action="{{ route('ops.roles.two-factor') }}" class="card mt-2" id="two-factor">
        @csrf @method('PUT')
        <div class="card-header"><h3>Two-Step Login</h3><span class="small muted">One-time code at sign-in</span></div>
        <div class="card-body">
            <p class="small muted mt-0">When this is on, people with the role enter a 6-digit code from their authenticator app each time they sign in. When it is off, they sign in with their email and password only. Keep it on for any role with access to applicant data unless you have a reason to turn it off.</p>
            @foreach ($roles as $role)
                <div class="setting-row">
                    <div class="setting-text"><strong>{{ $role->name }}</strong>{{ $role->users_count }} {{ str('member')->plural($role->users_count) }}@if ($role->name === 'Owner') · Owners can manage every account, so turning this off weakens security the most.@endif</div>
                    <input type="hidden" name="require[{{ $role->name }}]" value="0">
                    <label class="check"><input type="checkbox" name="require[{{ $role->name }}]" value="1" @checked($twoFactor[$role->name] ?? true)><span class="sr-only">Require two-step login for {{ $role->name }}</span></label>
                </div>
            @endforeach
            <div class="setting-row">
                <div class="setting-text"><strong>Custom Access</strong>{{ $customCount }} {{ str('person')->plural($customCount) }} with their own set of permissions and no role</div>
                <input type="hidden" name="require[{{ \App\Models\StaffUser::CUSTOM_ACCESS }}]" value="0">
                <label class="check"><input type="checkbox" name="require[{{ \App\Models\StaffUser::CUSTOM_ACCESS }}]" value="1" @checked($twoFactor[\App\Models\StaffUser::CUSTOM_ACCESS] ?? true)><span class="sr-only">Require two-step login for Custom Access</span></label>
            </div>
            <x-field name="reason" id="two-factor-reason" label="Reason for the Change" type="textarea" rows="2" required hint="Required. Recorded in the audit history." />
        </div>
        <div class="card-footer text-right"><button type="submit" class="btn btn-primary"><x-icon name="shield" /> Save Two-Step Login</button></div>
    </form>

    <form method="POST" action="{{ route('ops.roles.store') }}" class="card mt-2">
        @csrf
        <div class="card-header"><h3>Add a Role</h3></div>
        <div class="card-body"><div class="grid grid-2"><x-field name="name" label="Role Name" id="role-name" required hint="For example: Verifications team" /></div></div>
        <div class="card-footer text-right"><button type="submit" class="btn"><x-icon name="plus" /> Add Role</button></div>
    </form>
</x-layouts.ops>
