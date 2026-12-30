@forelse ($reportsReady as $order)
    <div class="row-between small widget-row">
        <span><a href="{{ empty($portalPreview) ? route('portal.orders.show', $order) : '#main' }}"><strong>{{ $order->applicant->fullName() }}</strong></a><span class="muted"> · {{ $order->reference }} · Completed {{ $order->completed_at?->appDate() }}</span></span>
        @if (empty($portalPreview) && auth('client')->user()?->can('reports.download'))<a href="{{ route('portal.orders.report', $order) }}" class="btn btn-sm"><x-icon name="download" /> Report</a>@endif
    </div>
@empty
    <div class="empty"><x-icon name="file" /><p>No completed reports yet.</p></div>
@endforelse
