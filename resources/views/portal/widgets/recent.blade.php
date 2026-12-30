@if ($recent->isEmpty())
    <div class="empty"><x-icon name="folder" /><h4>No Orders Yet</h4><p>Place an order to invite your first applicant.</p></div>
@else
    <ul class="page-list">
        @foreach ($recent as $order)
            <li>
                <span class="w-full"><a href="{{ empty($portalPreview) ? route('portal.orders.show', $order) : '#main' }}"><strong>{{ $order->applicant->fullName() }}</strong></a><span class="cell-sub small muted"> · {{ $order->reference }} · {{ $order->created_at->appDate() }}</span></span>
                <x-status-badge :status="$order->status" />
            </li>
        @endforeach
    </ul>
@endif
