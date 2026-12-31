@can('time-off.review')
    <span class="dropdown widget-switch">
        <button type="button" class="th-toggle" data-dropdown-toggle aria-haspopup="menu" aria-expanded="false" title="Choose what this widget shows">{{ $offView === 'pto' ? 'PTO Balance' : 'Who Is Off' }}<x-icon name="chevron-down" class="icon" /></button>
        <span class="menu glass glass-strong" role="menu">
            <a href="{{ $link(['off' => null, 'pto' => null], 'time_off-widget') }}" class="menu-item" role="menuitemradio" aria-checked="{{ $offView === 'who' ? 'true' : 'false' }}">Who Is Off<span class="xsmall muted">Approved time off in the next 7 days</span></a>
            <a href="{{ $link(['off' => 'pto'], 'time_off-widget') }}" class="menu-item" role="menuitemradio" aria-checked="{{ $offView === 'pto' ? 'true' : 'false' }}">PTO Balance<span class="xsmall muted">Days off taken by each employee</span></a>
        </span>
    </span>
@else
    Who Is Off
@endcan
