{{-- Templates: Candidate Templates (emails) and Reporting Templates (findings text). --}}
<nav class="tabs mb-2" aria-label="Templates">
    <a href="{{ route('ops.verification-templates.index') }}" class="tab" @if (request()->routeIs('ops.verification-templates.*')) aria-current="page" @endif>Candidate Templates</a>
    <a href="{{ route('ops.reporting-templates.index') }}" class="tab" @if (request()->routeIs('ops.reporting-templates.*')) aria-current="page" @endif>Reporting Templates</a>
</nav>
