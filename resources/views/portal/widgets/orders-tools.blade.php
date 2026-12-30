<div class="segmented" role="group" aria-label="Orders period">
    @foreach (\App\Http\Controllers\Portal\DashboardController::PERIODS as $key => $label)
        <a href="{{ $filterLink('orders', $key) }}" aria-pressed="{{ $periods['orders'] === $key ? 'true' : 'false' }}">{{ $label }}</a>
    @endforeach
</div>
