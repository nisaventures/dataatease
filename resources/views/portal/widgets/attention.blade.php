@forelse ($attention as $item)
    <a class="attention-item tone-border-{{ $item['tone'] }}" href="{{ empty($portalPreview) ? route('portal.orders.show', $item['order']) : '#main' }}">
        <strong>{{ $item['order']->applicant->fullName() }}</strong>
        <span class="small">{{ $item['reason'] }}</span>
    </a>
@empty
    <div class="empty"><x-icon name="check-circle" /><p>Nothing needs your attention.</p></div>
@endforelse
