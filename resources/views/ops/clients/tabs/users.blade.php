@php $activeCount = $users->where('is_active', true)->count(); @endphp
<div class="stack">
    @if ($set = session('new_password'))
        <div class="alert alert-success new-password" role="status">
            <x-icon name="key" />
            <span>New password for <strong>{{ $set['user'] }}</strong> ({{ $set['email'] }}):
                <code class="password-once" id="new-password">{{ $set['password'] }}</code>
                <button type="button" class="btn btn-sm" data-copy="new-password"><x-icon name="copy" /> Copy</button>
                <span class="xsmall">Shown only now. Share it with the user securely (by phone or in a separate message), not in the same email as their sign-in address.</span></span>
        </div>
    @endif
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
                        <td class="nowrap">{{ $user->last_login_at?->appDateTime() ?? 'Never' }}</td>
                        <td class="text-right">
                            @can('clients.manage')
                                <button type="button" class="btn btn-sm btn-ghost" data-modal-open="user-{{ $user->id }}"><x-icon name="pencil" /> Manage</button>
                            @endcan
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="6"><div class="empty"><x-icon name="users" /><p>No users yet. Add the first one below.</p></div></td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
    </div>

    @can('clients.manage')
        @php $setup = old('password_setup', 'invite'); @endphp
        <form method="POST" action="{{ route('ops.clients.users.store', $company) }}" class="card">
            @csrf
            <div class="card-header"><h3>Add a user</h3></div>
            <div class="card-body stack">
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
                <fieldset class="stack">
                    <legend class="label">Password</legend>
                    <label class="choice"><input type="radio" name="password_setup" value="invite" @checked($setup === 'invite')>
                        <span><strong>Email an invitation to set a password</strong><span class="small muted">Recommended. The user receives a link and chooses their own password.</span></span></label>
                    <label class="choice"><input type="radio" name="password_setup" value="manual" @checked($setup === 'manual')>
                        <span><strong>Set the password now</strong><span class="small muted">No email is sent. You see the password once after saving and share it with the user yourself.</span></span></label>
                    <div data-show-when="password_setup|=|manual">
                        <x-field name="initial_password" label="Password" type="password" autocomplete="new-password"
                                 hint="Leave empty to generate a strong password. At least 12 characters, including uppercase and lowercase letters, a number, and a symbol." />
                    </div>
                </fieldset>
            </div>
            <div class="card-footer text-right"><button type="submit" class="btn btn-primary"><x-icon name="plus" /> Add user</button></div>
        </form>

        @foreach ($users as $user)
            <dialog class="modal" id="user-{{ $user->id }}" @if ($errors->getBag('password'.$user->id)->any() || $errors->getBag('signInAs'.$user->id)->any()) data-open-on-load @endif aria-labelledby="user-{{ $user->id }}-title">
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
                    @can('clients.sign-in-as')
                        @if ($user->is_active)
                            @php $asErrors = $errors->getBag('signInAs'.$user->id); @endphp
                            <details class="mb-2" @if ($asErrors->any()) open @endif>
                                <summary class="small">Sign in as {{ $user->name }}</summary>
                                <form method="POST" action="{{ route('ops.clients.users.sign-in-as', [$company, $user]) }}" class="stack mt-1">
                                    @csrf
                                    <p class="xsmall muted mt-0">Opens the Client Portal as this user, for work the client asked Data At Ease to do, such as setting up clusters or placing orders. No password is needed. Password, two-step login, and team settings stay closed. The session ends after {{ \App\Support\Impersonation::MINUTES }} minutes, and every change is recorded under your name.</p>
                                    @if ($asErrors->any())<div class="alert alert-danger" role="alert"><x-icon name="alert" /><span>{{ implode(' ', $asErrors->all()) }}</span></div>@endif
                                    <x-field name="reason" label="Reason" :id="'as-reason-'.$user->id" required hint="For example, the client asked us to place three orders by phone. Recorded in the audit history." />
                                    <div><button type="submit" class="btn btn-sm btn-primary"><x-icon name="user" /> Sign in as {{ $user->name }}</button></div>
                                </form>
                            </details>
                        @endif
                    @endcan
                    <div class="row-between">
                        <span class="small">Send a new password reset link</span>
                        <form method="POST" action="{{ route('ops.clients.users.password-reset', [$company, $user]) }}" class="inline-form">@csrf<button type="submit" class="btn btn-sm"><x-icon name="mail" /> Send link</button></form>
                    </div>
                    @php $pwErrors = $errors->getBag('password'.$user->id); @endphp
                    <details class="mt-2" @if ($pwErrors->any()) open @endif>
                        <summary class="small">Set a new password</summary>
                        <form method="POST" action="{{ route('ops.clients.users.password', [$company, $user]) }}" class="stack mt-1">
                            @csrf @method('PUT')
                            <p class="xsmall muted mt-0">Passwords are stored with one-way encryption, so the current password cannot be displayed. Set a new password here and share it with {{ $user->name }}; they can change it later.</p>
                            @if ($pwErrors->any())<div class="alert alert-danger" role="alert"><x-icon name="alert" /><span>{{ implode(' ', $pwErrors->all()) }}</span></div>@endif
                            <x-field name="new_password" label="New password" type="password" :id="'pw-'.$user->id" autocomplete="new-password" hint="Leave empty to generate a strong password. At least 12 characters, including uppercase and lowercase letters, a number, and a symbol." />
                            <x-field name="reason" label="Reason" :id="'pw-reason-'.$user->id" required hint="The reason is recorded in the audit history; the password is not." />
                            <div><button type="submit" class="btn btn-sm btn-primary"><x-icon name="key" /> Set password</button></div>
                        </form>
                    </details>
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
