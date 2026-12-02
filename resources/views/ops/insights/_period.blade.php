{{-- Period picker for insights pages. Expects $from, $until, $preset; $route; optional $extra (hidden query values) and slot-like $withClient. --}}
@php $keep = array_filter($extra ?? []); @endphp
<form class="table-toolbar period-bar" method="GET" action="{{ route($route, $routeParams ?? []) }}" data-no-loading>
    <div class="segmented" role="group" aria-label="Period">
        @foreach (\App\Services\Insights::PRESETS as $key => $label)
            <a href="{{ route($route, ($routeParams ?? []) + ['period' => $key] + $keep) }}" class="btn btn-sm" aria-pressed="{{ $preset === $key ? 'true' : 'false' }}">{{ $label }}</a>
        @endforeach
    </div>
    @foreach ($keep as $k => $v)<input type="hidden" name="{{ $k }}" value="{{ $v }}">@endforeach
    <details class="filters" @if ($preset === 'custom') open @endif>
        <summary class="small">Custom dates</summary>
        <div class="row">
            <x-field name="from" label="From" type="date" :value="$from->toDateString()" />
            <x-field name="until" label="Until" type="date" :value="$until->toDateString()" />
            <button class="btn btn-sm btn-primary">Show</button>
        </div>
    </details>
    <span class="small muted">{{ $from->appDate() }} – {{ $until->appDate() }}</span>
</form>
