@forelse ($attention as $item)
    <div class="attention-row">
        <a class="attention-item tone-border-{{ $item['tone'] }}" href="{{ empty($portalPreview) ? route('portal.orders.show', $item['order']).($item['anchor'] ? '#'.$item['anchor'] : '') : '#main' }}">
            <strong>{{ $item['order']->applicant->fullName() }}</strong>
            <span class="small">{{ $item['reason'] }}</span>
        </a>
        @if (empty($portalPreview))
            <form method="POST" action="{{ route('portal.dashboard.attention.dismiss') }}" class="attention-dismiss" data-attention-dismiss data-no-loading>
                @csrf
                <input type="hidden" name="key" value="{{ $item['key'] }}">
                <button type="submit" class="btn btn-ghost btn-icon btn-sm" aria-label="Dismiss: {{ $item['order']->applicant->fullName() }}, {{ $item['reason'] }}" title="Dismiss"><x-icon name="x" /></button>
            </form>
        @endif
    </div>
@empty
    <div class="empty"><x-icon name="check-circle" /><p>Nothing needs your attention.</p></div>
@endforelse
