<div class="small">
    <p class="mb-0"><strong>{{ $company->name }}</strong></p>
    <p class="muted">{{ collect([$company->city, $company->state, $company->country_code])->filter()->implode(', ') }}</p>
    <p class="mb-0">Team members: <strong>{{ $teamSize }}</strong> of {{ $company->max_users }}</p>
    <p class="mb-0">Two-step login: <strong>{{ $company->require_two_factor ? 'Required' : 'Optional' }}</strong></p>
    @if (empty($portalPreview) && auth('client')->user()?->can('company.edit'))<p class="mb-0 mt-1"><a href="{{ route('portal.company.edit') }}">Company Profile and Team</a></p>@endif
</div>
