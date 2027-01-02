<nav class="tabs" aria-label="Insights">
    @can('insights.view')<a href="{{ route('ops.insights.overview') }}" class="tab" @if (request()->routeIs('ops.insights.overview')) aria-current="page" @endif>Management Dashboard</a>@endcan
    @can('staff-quality.view')<a href="{{ route('ops.insights.staff') }}" class="tab" @if (request()->routeIs('ops.insights.staff', 'ops.insights.staff.show')) aria-current="page" @endif>Staff Quality</a>@endcan
    @php $toReview = auth('staff')->user()->can('time-off.review') ? \App\Models\TimeOffRequest::waitingForReview() : 0; @endphp
    <a href="{{ route('ops.time-off.index') }}" class="tab" @if (request()->routeIs('ops.time-off.*')) aria-current="page" @endif>Time Off @if ($toReview)<span class="nav-count nav-count-alert tab-count" aria-label="{{ $toReview }} waiting for review">{{ $toReview }}</span>@endif</a>
    @can('audit.view')<a href="{{ route('ops.activity.index') }}" class="tab" @if (request()->routeIs('ops.activity.*')) aria-current="page" @endif>Activity Explorer</a>@endcan
</nav>
