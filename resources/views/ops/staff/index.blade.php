<x-layouts.ops title="Staff & Roles">
    <div class="page-header">
        <div>
            <h1>Staff &amp; Roles</h1>
            <p>Data At Ease team members who use the Operations Console. Two-step login is mandatory for everyone.</p>
        </div>
    </div>
    @include('ops.staff._tabs')

    <div class="stack">
        <div class="table-wrap">
            <div class="table-scroll">
                <table class="table">
                    <thead><tr><th>Name</th><th>Role</th><th>Status</th><th>Two-Step Login</th><th>Last Sign-In</th><th><span class="sr-only">Actions</span></th></tr></thead>
                    <tbody>
                    @foreach ($staff as $member)
                        <tr>
                            <td class="cell-primary">{{ $member->name }}@if ($member->is(auth('staff')->user())) <span class="badge badge-accent no-dot">You</span>@endif<span class="cell-sub">{{ $member->email }}</span></td>
                            <td>{{ $member->accessLabel() }}</td>
                            <td><span class="badge {{ $member->is_active ? 'badge-completed' : '' }}">{{ $member->is_active ? 'Active' : 'Inactive' }}</span></td>
                            <td>{{ $member->two_factor_confirmed_at ? 'Set up' : 'Pending first sign-in' }}</td>
                            <td class="nowrap">{{ $member->last_login_at?->appDateTime() ?? 'Never' }}</td>
                            <td class="text-right"><a href="{{ route('ops.staff.edit', $member) }}" class="btn btn-sm btn-ghost"><x-icon name="pencil" /> Manage</a></td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
        </div>

        <form method="POST" action="{{ route('ops.staff.store') }}" class="card">
            @csrf
            <div class="card-header"><h3>Add a Team Member</h3></div>
            <div class="card-body">
                <div class="grid grid-2">
                    <x-field name="name" label="Full Name" required autocomplete="off" />
                    <x-field name="email" label="Work Email" type="email" required autocomplete="off" />
                    <x-field name="phone" label="Phone" type="tel" />
                    <x-field name="role" label="Role" type="select" required hint="See Roles & Permissions for what each role can do.">
                        @foreach ($roles as $role)
                            <option value="{{ $role }}" @selected(old('role', 'Operations') === $role)>{{ $role }}</option>
                        @endforeach
                    </x-field>
                    <x-field name="password" label="Password" type="password" autocomplete="new-password" hint="At least 12 characters with upper- and lowercase letters, a number and a symbol. Leave it empty to have a strong password made for you." />
                </div>
                <p class="small muted mb-0">No email is sent. The password is shown once after you add them: pass it on by phone or in person. If their role requires two-step login, they set up an authenticator app at their first sign-in.</p>
            </div>
            <div class="card-footer text-right"><button type="submit" class="btn btn-primary"><x-icon name="plus" /> Add Team Member</button></div>
        </form>
    </div>
</x-layouts.ops>
