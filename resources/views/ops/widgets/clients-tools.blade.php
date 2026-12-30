<div class="segmented" role="group" aria-label="Period for orders by client">
    @foreach (\App\Http\Controllers\Ops\DashboardController::PERIODS as $key => $label)
        <a href="{{ $link(['clients' => $key], 'clients-widget') }}" aria-pressed="{{ $periods['clients'] === $key ? 'true' : 'false' }}">{{ $label }}</a>
    @endforeach
</div>
