<div class="grid grid-4">
    @foreach (['invited' => 'Waiting for the Applicant', 'requested' => 'Submitted to Data At Ease', 'ongoing' => 'Searches in Progress', 'completed' => 'Reports Ready'] as $status => $caption)
        <a class="card stat is-interactive" href="{{ empty($portalPreview) ? route('portal.orders.index', ['status' => $status]) : '#main' }}">
            <x-status-badge :status="$status" />
            <div class="stat-value mt-1">{{ $counts[$status] ?? 0 }}</div>
            <div class="stat-foot">{{ $caption }}</div>
        </a>
    @endforeach
</div>
