@forelse ($mySearches as $search)
    <div class="row-between small widget-row">
        <span><a href="{{ route('ops.cases.show', [$search->order, 'tab' => 'searches']) }}"><strong>{{ $search->order->applicant?->fullName() }}</strong></a><span class="muted"> · {{ $search->product?->name }} · {{ $search->order->reference }}</span></span>
        <x-status-badge :status="$search->status" />
    </div>
@empty
    <div class="empty"><x-icon name="check-circle" /><p>No open searches are assigned to you.</p></div>
@endforelse
