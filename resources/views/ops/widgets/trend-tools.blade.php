<div class="widget-tools">
    <form method="GET" action="{{ route('ops.dashboard') }}#trend-widget">
        @foreach (request()->only(['clients', 'trend', 'off', 'pto']) as $k => $v)<input type="hidden" name="{{ $k }}" value="{{ $v }}">@endforeach
        <label class="sr-only" for="trend-client">Client</label>
        <select id="trend-client" name="client" class="select select-sm" data-auto-submit>
            <option value="">All Clients</option>
            @foreach ($clients as $c)<option value="{{ $c->id }}" @selected($trendClient?->id === $c->id)>{{ $c->name }}</option>@endforeach
        </select>
        <noscript><button class="btn btn-sm">Show</button></noscript>
    </form>
    <div class="segmented" role="group" aria-label="Period for reports over time">
        @foreach (\App\Http\Controllers\Ops\DashboardController::PERIODS as $key => $label)
            <a href="{{ $link(['trend' => $key], 'trend-widget') }}" aria-pressed="{{ $periods['trend'] === $key ? 'true' : 'false' }}">{{ $label }}</a>
        @endforeach
    </div>
</div>
