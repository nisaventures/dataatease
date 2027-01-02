@props(['invoice'])
@php
    $label = $invoice->isOverdue() ? 'Overdue' : ($invoice->status === 'draft' && $invoice->number ? 'Editing' : (\App\Models\Invoice::STATUSES[$invoice->status] ?? $invoice->status));
    $tone = match (true) { $invoice->isOverdue() => 'badge-requested', $invoice->status === 'paid' => 'badge-completed', $invoice->status === 'draft' => 'badge-info', $invoice->status === 'partially_paid' => 'badge-ongoing', default => 'badge-accent' };
@endphp
<span class="badge {{ $tone }}">{{ $label }}</span>
