@if ($offView === 'pto')
    <div class="segmented" role="group" aria-label="Period for PTO balance">
        @foreach (['month' => 'Monthly', 'year' => 'Yearly'] as $key => $label)
            <a href="{{ $link(['off' => 'pto', 'pto' => $key], 'time_off-widget') }}" aria-pressed="{{ $ptoPeriod === $key ? 'true' : 'false' }}">{{ $label }}</a>
        @endforeach
    </div>
@endif
