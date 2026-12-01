<x-layouts.ops :title="$member->name">
    <div class="page-header">
        <div>
            <div class="breadcrumbs"><a href="{{ route('ops.staff.index') }}">Staff &amp; roles</a> <span>/</span> <span>{{ $member->name }}</span></div>
            <h1>{{ $member->name }}</h1>
            <p>{{ $member->email }} · {{ $member->roles->pluck('name')->implode(', ') }}</p>
        </div>
    </div>

    <div class="grid grid-3">
        <form method="POST" action="{{ route('ops.staff.update', $member) }}" class="card span-2">
            @csrf @method('PUT')
            <div class="card-header"><h3>Account</h3></div>
            <div class="card-body">
                <div class="grid grid-2">
                    <x-field name="name" label="Full name" :value="$member->name" required />
                    <x-field name="email" label="Work email" type="email" :value="$member->email" required />
                    <x-field name="phone" label="Phone" type="tel" :value="$member->phone" />
                    <x-field name="role" label="Role" type="select" required>
                        @foreach ($roles as $role)
                            <option value="{{ $role }}" @selected(old('role', $member->roles->first()?->name) === $role)>{{ $role }}</option>
                        @endforeach
                    </x-field>
                    <x-field name="is_active" label="Status" type="select" required>
                        <option value="1" @selected(old('is_active', (int) $member->is_active) == 1)>Active – can sign in</option>
                        <option value="0" @selected(old('is_active', (int) $member->is_active) == 0)>Inactive – cannot sign in</option>
                    </x-field>
                </div>
                <x-field name="reason" label="Reason for the change" type="textarea" rows="2" required hint="Required. Recorded in the audit history." />
            </div>
            <div class="card-footer text-right"><button type="submit" class="btn btn-primary"><x-icon name="check" /> Save</button></div>
        </form>

        <section class="card">
            <div class="card-header"><h3>Sign-in</h3></div>
            <div class="card-body stack">
                <div class="small">
                    <div>Two-step login: <strong>{{ $member->two_factor_confirmed_at ? 'Set up '.$member->two_factor_confirmed_at->format('M j, Y') : 'Not set up yet' }}</strong></div>
                    <div>Last sign-in: <strong>{{ $member->last_login_at?->format('M j, Y g:i A') ?? 'Never' }}</strong></div>
                </div>
                <form method="POST" action="{{ route('ops.staff.password-reset', $member) }}">
                    @csrf
                    <button type="submit" class="btn btn-sm w-full"><x-icon name="mail" /> Send password reset link</button>
                </form>
                @if ($member->two_factor_confirmed_at && ! $member->is(auth('staff')->user()))
                    <form method="POST" action="{{ route('ops.staff.two-factor-reset', $member) }}">
                        @csrf
                        <x-field name="reason" label="Reason for resetting two-step login" type="textarea" rows="2" id="tf-reason" required />
                        <button type="submit" class="btn btn-sm btn-danger w-full"><x-icon name="key" /> Reset two-step login</button>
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
                        <td class="nowrap">{{ $log->created_at->format('M j, Y g:i A') }}</td>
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
