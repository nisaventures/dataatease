<x-layouts.ops :title="$member->name">
    <div class="page-header">
        <div>
            <div class="breadcrumbs"><a href="{{ route('ops.staff.index') }}">Staff &amp; Roles</a> <span>/</span> <span>{{ $member->name }}</span></div>
            <h1>{{ $member->name }}</h1>
            <p>{{ $member->email }} · {{ $member->accessLabel() }}</p>
        </div>
    </div>

    @include('ops.partials.new-password')

    <div class="grid grid-3">
        <form method="POST" action="{{ route('ops.staff.update', $member) }}" class="card span-2">
            @csrf @method('PUT')
            <div class="card-header"><h3>Account</h3></div>
            <div class="card-body">
                <div class="grid grid-2">
                    <x-field name="name" label="Full Name" :value="$member->name" required />
                    <x-field name="email" label="Work Email" type="email" :value="$member->email" required />
                    <x-field name="phone" label="Phone" type="tel" :value="$member->phone" />
                    @php $currentRole = old('role', $member->roles->first()?->name ?? \App\Http\Controllers\Ops\Admin\StaffController::CUSTOM); @endphp
                    <x-field name="role" label="Role" type="select" required data-access-role>
                        @foreach ($roles as $role)
                            <option value="{{ $role }}" data-permissions="{{ implode(',', $rolePermissions[$role] ?? []) }}" @selected($currentRole === $role)>{{ $role }}</option>
                        @endforeach
                        <option value="{{ \App\Http\Controllers\Ops\Admin\StaffController::CUSTOM }}" data-permissions="" @selected($currentRole === \App\Http\Controllers\Ops\Admin\StaffController::CUSTOM)>Custom Access (choose below)</option>
                    </x-field>
                    <x-field name="is_active" label="Status" type="select" required>
                        <option value="1" @selected(old('is_active', (int) $member->is_active) == 1)>Active – can sign in</option>
                        <option value="0" @selected(old('is_active', (int) $member->is_active) == 0)>Inactive – cannot sign in</option>
                    </x-field>
                </div>

                {{-- What this person can do: the role's permissions (ticked, fixed) plus any extras for this person; with Custom Access, exactly the ticked ones. --}}
                <input type="hidden" name="access_form" value="1">
                @php
                    $mine = old('permissions', $member->getAllPermissions()->pluck('name')->all());
                    $direct = old('permissions', $member->getDirectPermissions()->pluck('name')->all()); // this person's own, on top of the role
                @endphp
                <fieldset class="access-list" data-access-list>
                    <legend>What This Person Can Do</legend>
                    <p class="small muted mt-0" data-access-note="role">Ticked and greyed out: included in the role. Tick more to give {{ strtok($member->name, ' ') }} extra access on top of the role. To give less than a role, choose Custom Access.</p>
                    <p class="small muted mt-0" data-access-note="custom" hidden>Custom Access: {{ strtok($member->name, ' ') }} can do exactly what is ticked, and nothing else.</p>
                    <p class="small muted mt-0" data-access-note="owner" hidden>Owners can do everything; nothing to choose.</p>
                    <div class="access-groups" data-access-groups>
                        @foreach (config('roles.staff.groups') as $group => $permissions)
                            <div class="access-group">
                                <h4>{{ $group }}</h4>
                                @foreach ($permissions as $permission)
                                    <label class="check access-item"><input type="checkbox" name="permissions[]" value="{{ $permission }}" @checked(in_array($permission, $mine, true)) @if (in_array($permission, $direct, true)) data-direct @endif> <span>{{ config('roles.labels')[$permission] ?? $permission }}</span><span class="access-from" hidden>Role</span></label>
                                @endforeach
                            </div>
                        @endforeach
                    </div>
                </fieldset>
                <x-field name="reason" label="Reason for the Change" type="textarea" rows="2" required hint="Required. Recorded in the audit history." />
            </div>
            <div class="card-footer text-right"><button type="submit" class="btn btn-primary"><x-icon name="check" /> Save</button></div>
        </form>

        <section class="card">
            <div class="card-header"><h3>Sign-In</h3></div>
            <div class="card-body stack">
                <div class="small">
                    <div>Two-step login: <strong>{{ $member->requiresTwoFactor() ? 'Required by the role' : 'Not required by the role' }}</strong> (<a href="{{ route('ops.roles.index') }}#two-factor">change</a>)</div>
                    <div>Authenticator app: <strong>{{ $member->two_factor_confirmed_at ? 'Set up '.$member->two_factor_confirmed_at->appDate() : 'Not set up yet' }}</strong></div>
                    <div>Last sign-in: <strong>{{ $member->last_login_at?->appDateTime() ?? 'Never' }}</strong></div>
                </div>
<form method="POST" action="{{ route('ops.staff.password', $member) }}" class="stack" id="set-password">
                    @csrf @method('PUT')
                    <strong class="small">Set a New Password</strong>
                    <x-field name="new_password" id="staff-new-password" label="New Password" type="password" autocomplete="new-password" hint="Leave it empty to have a strong password made for you. It is shown once." />
                    <x-field name="password_reason" id="staff-password-reason" label="Reason" type="textarea" rows="2" required />
                    <button type="submit" class="btn btn-sm w-full"><x-icon name="key" /> Set Password</button>
                </form>
                @if ($member->two_factor_confirmed_at && ! $member->is(auth('staff')->user()))
                    <form method="POST" action="{{ route('ops.staff.two-factor-reset', $member) }}">
                        @csrf
                        <x-field name="reason" label="Reason for Resetting Two-Step Login" type="textarea" rows="2" id="tf-reason" required />
                        <button type="submit" class="btn btn-sm btn-danger w-full"><x-icon name="key" /> Reset Two-Step Login</button>
                    </form>
                @endif
            </div>
        </section>
    </div>

    <div class="table-wrap mt-2">
        <div class="table-toolbar"><strong>Recent activity</strong><span class="small muted">Changes made by or to {{ strtok($member->name, ' ') }}</span></div>
        <div class="table-scroll">
            <table class="table">
                <thead><tr><th>When</th><th>Who</th><th>What</th><th>Changes</th><th>Reason</th></tr></thead>
                <tbody>
                @forelse ($logs as $log)
                    <tr>
                        <td class="nowrap">{{ $log->created_at->appDateTime() }}</td>
                        <td>{{ $log->actor_name ?? 'System' }}</td>
                        <td>{{ str_replace('_', ' ', ucfirst($log->event)) }}<span class="cell-sub">{{ str_replace('_', ' ', $log->auditable_type ?? '') }}</span></td>
                        <td><x-audit-diff :log="$log" /></td>
                        <td class="small">{{ $log->reason ?? '—' }}</td>
                    </tr>
                @empty
                    <tr><td colspan="5"><div class="empty"><x-icon name="activity" /><p>No activity yet.</p></div></td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
    </div>
</x-layouts.ops>
