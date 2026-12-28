<nav class="tabs" aria-label="Insights">
    @can('insights.view')<a href="{{ route('ops.insights.overview') }}" class="tab" @if (request()->routeIs('ops.insights.overview')) aria-current="page" @endif>Management Dashboard</a>@endcan
    @can('staff-quality.view')<a href="{{ route('ops.insights.staff') }}" class="tab" @if (request()->routeIs('ops.insights.staff', 'ops.insights.staff.show')) aria-current="page" @endif>Staff Quality</a>@endcan
    <a href="{{ route('ops.time-off.index') }}" class="tab" @if (request()->routeIs('ops.time-off.*')) aria-current="page" @endif>Time Off</a>
    @can('audit.view')<a href="{{ route('ops.activity.index') }}" class="tab">Activity Explorer</a>@endcan
</nav>
