@props(['order'])
@php $days = $order->businessDays(); @endphp
{{-- Business days pending (Super Admin only, never shown to clients: OP-07, CP-16). --}}
@if ($days !== null)
    <span class="days-badge" title="{{ $days }} business {{ str('day')->plural($days) }} since the form was submitted{{ $order->status === 'completed' ? ' (completed)' : '' }}">
        <x-icon name="clock" class="icon" /><span class="days-badge-text">{{ $days }}&nbsp;d</span>
    </span>
@else
    <span class="muted small">—</span>
@endif
