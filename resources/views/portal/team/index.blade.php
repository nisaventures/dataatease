@php $active = $members->where('is_active', true)->count(); @endphp
<x-layouts.portal title="Team">
    <div class="page-header">
        <div>
            <h1>Team</h1>
            <p>People at {{ $company->name }} who can use the Client Portal · {{ $active }} of {{ $company->max_users }} active users</p>
        </div>
    </div>

    <div class="stack">
        <div class="table-wrap">
            <div class="table-scroll">
                <table class="table">
                    <thead><tr><th>Name</th><th>Role</th><th>Status</th><th>Last sign-in</th><th><span class="sr-only">Actions</span></th></tr></thead>
                    <tbody>
                    @foreach ($members as $member)
                        <tr>
                            <td class="cell-primary">{{ $member->name }}@if ($member->is(auth('client')->user())) <span class="badge badge-accent no-dot">You</span>@endif<span class="cell-sub">{{ $member->email }}</span></td>
                            <td>{{ $member->roles->pluck('name')->implode(', ') }}</td>
                            <td><span class="badge {{ $member->is_active ? 'badge-completed' : '' }}">{{ $member->is_active ? 'Active' : 'Inactive' }}</span></td>
                            <td class="nowrap">{{ $member->last_login_at?->appDateTime() ?? ($member->password_changed_at ? 'Never' : 'Invitation pending') }}</td>
                            <td class="text-right">
                                @unless ($member->is(auth('client')->user()))
                                    <button type="button" class="btn btn-sm btn-ghost" data-modal-open="member-{{ $member->id }}"><x-icon name="pencil" /> Manage</button>
                                @endunless
                            </td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
        </div>

        <form method="POST" action="{{ route('portal.team.store') }}" class="card">
            @csrf
            <div class="card-header"><h3>Add a team member</h3></div>
            <div class="card-body">
                @if ($active >= $company->max_users)
                    <div class="alert alert-warning"><x-icon name="alert" /><span>You are at your limit of {{ $company->max_users }} active users. Deactivate a user or ask Data At Ease to raise the limit.</span></div>
                @endif
                <div class="grid grid-2">
                    <x-field name="name" label="Full name" required autocomplete="off" />
                    <x-field name="email" label="Work email" type="email" required autocomplete="off" />
                    <x-field name="phone" label="Phone (optional)" type="tel" />
                    <x-field name="role" label="Role" type="select" required>
                        @foreach ($roles as $role)
                            <option value="{{ $role }}" @selected(old('role', 'Client Manager') === $role)>{{ $role }}</option>
                        @endforeach
                    </x-field>
                </div>
                <p class="small muted mb-0"><strong>Client Administrator</strong>: full access, including team management and the company profile. <strong>Client Manager</strong>: places and tracks orders and downloads reports.</p>
            </div>
            <div class="card-footer text-right"><button type="submit" class="btn btn-primary" @disabled($active >= $company->max_users)><x-icon name="mail" /> Send invitation</button></div>
        </form>
    </div>

    @foreach ($members as $member)
        @continue($member->is(auth('client')->user()))
        <dialog class="modal" id="member-{{ $member->id }}" aria-labelledby="member-{{ $member->id }}-title">
            <form method="POST" action="{{ route('portal.team.update', $member->id) }}">
                @csrf @method('PUT')
                <div class="modal-header"><h3 id="member-{{ $member->id }}-title">{{ $member->name }}</h3><button type="button" class="btn btn-ghost btn-icon" data-modal-close aria-label="Close"><x-icon name="x" /></button></div>
                <div class="modal-body">
                    <x-field name="role" label="Role" type="select" :id="'role-'.$member->id">
                        @foreach ($roles as $role)
                            <option value="{{ $role }}" @selected($member->hasRole($role))>{{ $role }}</option>
                        @endforeach
                    </x-field>
                    <x-field name="is_active" label="Access" type="select" :id="'active-'.$member->id">
                        <option value="1" @selected($member->is_active)>Active – can sign in</option>
                        <option value="0" @selected(! $member->is_active)>Deactivated – cannot sign in</option>
                    </x-field>
                </div>
                <div class="modal-footer"><button type="button" class="btn" data-modal-close>Cancel</button><button type="submit" class="btn btn-primary">Save</button></div>
            </form>
            <div class="modal-body">
                <form method="POST" action="{{ route('portal.team.resend', $member->id) }}" class="row-between">
                    @csrf
                    <span class="small">{{ $member->password_changed_at || $member->last_login_at ? 'Send a password reset link' : 'Send the invitation again' }}</span>
                    <button type="submit" class="btn btn-sm"><x-icon name="mail" /> Send</button>
                </form>
            </div>
        </dialog>
    @endforeach
</x-layouts.portal>
