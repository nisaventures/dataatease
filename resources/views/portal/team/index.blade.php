@php $active = $members->where('is_active', true)->count(); @endphp
<x-layouts.portal title="Team">
    <div class="page-header">
        <div>
            <h1>Team</h1>
            <p>People at {{ $company->name }} who can use the Client Portal · {{ $active }} of {{ $company->max_users }} active {{ str('user')->plural($company->max_users) }}</p>
        </div>
    </div>

    <div class="stack">
        <div class="table-wrap">
            <div class="table-scroll">
                <table class="table">
                    <thead><tr><th>Name</th><th>Role</th><th>Status</th><th>Last Sign-In</th></tr></thead>
                    <tbody>
                    @foreach ($members as $member)
                        <tr>
                            <td class="cell-primary">{{ $member->name }}@if ($member->is(auth('client')->user())) <span class="badge badge-accent no-dot">You</span>@endif<span class="cell-sub">{{ $member->email }}</span></td>
                            <td>{{ $member->roles->pluck('name')->implode(', ') }}</td>
                            <td><span class="badge {{ $member->is_active ? 'badge-completed' : '' }}">{{ $member->is_active ? 'Active' : 'Inactive' }}</span></td>
                            <td class="nowrap">{{ $member->last_login_at?->appDateTime() ?? ($member->password_changed_at ? 'Never' : 'Invitation pending') }}</td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
        </div>
        <div class="alert alert-info"><x-icon name="users" /><span>Data At Ease sets up your team's accounts. To add someone, change a role or remove access, please contact Data At Ease at <a href="mailto:assistance@dataatease.com">assistance@dataatease.com</a>.</span></div>
        <p class="small muted mt-0"><strong>Client Administrator</strong>: Complete access, including this team list, the company profile and packages.<br><strong>Client Manager</strong>: Place and track orders, and download reports.</p>
    </div>
</x-layouts.portal>
