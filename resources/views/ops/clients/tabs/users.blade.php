@php $activeCount = $users->where('is_active', true)->count(); @endphp
<div class="stack">
    <div class="table-wrap">
        <div class="table-toolbar">
            <strong>Portal users</strong>
            <span class="small muted">{{ $activeCount }} of {{ $company->max_users }} active users</span>
        </div>
        <div class="table-scroll">
            <table class="table">
                <thead><tr><th>User</th><th>Role</th><th>Status</th><th>Two-step login</th><th>Last sign-in</th><th><span class="sr-only">Actions</span></th></tr></thead>
                <tbody>
                @forelse ($users as $user)
                    <tr>
                        <td class="cell-primary">{{ $user->name }}<span class="cell-sub">{{ $user->email }}</span></td>
                        <td>{{ $user->roles->pluck('name')->implode(', ') ?: '—' }}</td>
                        <td><span class="badge {{ $user->is_active ? 'badge-completed' : '' }}">{{ $user->is_active ? 'Active' : 'Inactive' }}</span></td>
                        <td>{{ $user->two_factor_confirmed_at ? 'Set up' : 'Not set up' }}</td>
                        <td class="nowrap">{{ $user->last_login_at?->format('M j, Y g:i A') ?? 'Never' }}</td>
                        <td class="text-right">
                            @can('clients.manage')
                                <button type="button" class="btn btn-sm btn-ghost" data-modal-open="user-{{ $user->id }}"><x-icon name="pencil" /> Manage</button>
                            @endcan
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="6"><div class="empty"><x-icon name="users" /><p>No users yet. Invite the first one below.</p></div></td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
    </div>

    @can('clients.manage')
        <form method="POST" action="{{ route('ops.clients.users.store', $company) }}" class="card">
            @csrf
            <div class="card-header"><h3>Invite a user</h3></div>
            <div class="card-body">
                @if ($activeCount >= $company->max_users)
                    <div class="alert alert-warning"><x-icon name="alert" /><span>This client is at its limit of {{ $company->max_users }} active users. Raise the limit in Settings or deactivate a user first.</span></div>
                @endif
                <div class="grid grid-2">
                    <x-field name="name" label="Full name" required autocomplete="off" />
                    <x-field name="email" label="Email" type="email" required autocomplete="off" />
                    <x-field name="phone" label="Phone" type="tel" />
                    <x-field name="role" label="Role" type="select" required>
                        @foreach ($roles as $role => $perms)
                            <option value="{{ $role }}" @selected(old('role') === $role)>{{ $role }}</option>
                        @endforeach
                    </x-field>
                </div>
                <p class="small muted mb-0">The user receives an email with a link to choose their own password. Data@Ease staff never see or set client passwords.</p>
            </div>
            <div class="card-footer text-right"><button type="submit" class="btn btn-primary"><x-icon name="mail" /> Send invitation</button></div>
        </form>

        @foreach ($users as $user)
            <dialog class="modal" id="user-{{ $user->id }}" aria-labelledby="user-{{ $user->id }}-title">
                <div class="modal-header"><h3 id="user-{{ $user->id }}-title">{{ $user->name }}</h3><button type="button" class="btn btn-ghost btn-icon" data-modal-close aria-label="Close"><x-icon name="x" /></button></div>
                <form method="POST" action="{{ route('ops.clients.users.update', [$company, $user]) }}">
                    @csrf @method('PUT')
                    <div class="modal-body">
                        <x-field name="role" label="Role" type="select" :id="'role-'.$user->id">
                            @foreach ($roles as $role => $perms)
                                <option value="{{ $role }}" @selected($user->hasRole($role))>{{ $role }}</option>
                            @endforeach
                        </x-field>
                        <x-field name="is_active" label="Status" type="select" :id="'active-'.$user->id">
                            <option value="1" @selected($user->is_active)>Active – can sign in</option>
                            <option value="0" @selected(! $user->is_active)>Inactive – cannot sign in</option>
                        </x-field>
                    </div>
                    <div class="modal-footer"><button type="button" class="btn" data-modal-close>Cancel</button><button type="submit" class="btn btn-primary">Save</button></div>
                </form>
                <div class="modal-body">
                    <div class="row-between">
                        <span class="small">Send a new password reset link</span>
                        <form method="POST" action="{{ route('ops.clients.users.password-reset', [$company, $user]) }}" class="inline-form">@csrf<button type="submit" class="btn btn-sm"><x-icon name="mail" /> Send link</button></form>
                    </div>
                    @if ($user->two_factor_confirmed_at)
                        <form method="POST" action="{{ route('ops.clients.users.two-factor-reset', [$company, $user]) }}" class="mt-2">
                            @csrf
                            <x-field name="reason" label="Reason for resetting two-step login" type="textarea" rows="2" :id="'reason-'.$user->id" required hint="Recorded in the audit history." />
                            <button type="submit" class="btn btn-sm btn-danger"><x-icon name="key" /> Reset two-step login</button>
                        </form>
                    @endif
                </div>
            </dialog>
        @endforeach
    @endcan
</div>
