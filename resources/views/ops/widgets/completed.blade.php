@forelse ($recentlyCompleted as $order)
    <div class="row-between small widget-row">
        <span><a href="{{ route('ops.cases.show', $order) }}"><strong>{{ $order->applicant?->fullName() }}</strong></a><span class="muted"> · {{ $order->reference }} · {{ $order->company?->name }}</span></span>
        <span class="muted nowrap">{{ $order->completed_at?->appDate() }}</span>
    </div>
@empty
    <div class="empty"><x-icon name="file" /><p>No completed orders yet.</p></div>
@endforelse
