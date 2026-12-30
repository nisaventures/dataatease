<div class="quick-actions">
    <a href="{{ empty($portalPreview) ? route('portal.orders.create') : '#main' }}" class="quick-action"><x-icon name="plus" /><span><strong>New Order</strong><span class="small muted">One applicant, online</span></span></a>
    <a href="{{ empty($portalPreview) ? route('portal.orders.bulk') : '#main' }}" class="quick-action"><x-icon name="upload" /><span><strong>Batch Order</strong><span class="small muted">From the Excel template</span></span></a>
    <a href="{{ empty($portalPreview) ? route('portal.orders.index', ['status' => 'invited']) : '#main' }}" class="quick-action"><x-icon name="mail" /><span><strong>Waiting for Applicants</strong><span class="small muted">{{ $counts['invited'] ?? 0 }} {{ str('order')->plural($counts['invited'] ?? 0) }}</span></span></a>
    <a href="{{ empty($portalPreview) ? route('portal.orders.index', ['status' => 'completed']) : '#main' }}" class="quick-action"><x-icon name="download" /><span><strong>Completed Reports</strong><span class="small muted">{{ $counts['completed'] ?? 0 }} {{ str('report')->plural($counts['completed'] ?? 0) }}</span></span></a>
</div>
