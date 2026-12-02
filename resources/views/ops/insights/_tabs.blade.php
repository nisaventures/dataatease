<nav class="tabs" aria-label="Insights">
    <a href="{{ route('ops.insights.overview') }}" class="tab" @if (request()->routeIs('ops.insights.overview')) aria-current="page" @endif>Management dashboard</a>
    <a href="{{ route('ops.insights.staff') }}" class="tab" @if (request()->routeIs('ops.insights.staff', 'ops.insights.staff.show')) aria-current="page" @endif>Staff quality</a>
    @can('audit.view')<a href="{{ route('ops.activity.index') }}" class="tab">Activity Explorer</a>@endcan
</nav>
