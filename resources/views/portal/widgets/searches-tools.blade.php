<div class="segmented" role="group" aria-label="Searches period">
    @foreach (\App\Http\Controllers\Portal\DashboardController::PERIODS as $key => $label)
        <a href="{{ $filterLink('searches', $key) }}" aria-pressed="{{ $periods['searches'] === $key ? 'true' : 'false' }}">{{ $label }}</a>
    @endforeach
</div>
