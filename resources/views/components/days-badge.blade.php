@props(['order'])
@php $days = $order->businessDays(); $target = $order->targetDays(); $tone = $order->ageTone(); @endphp
{{-- Business days pending (Super Admin only, never shown to clients: OP-07, CP-16). --}}
@if ($days !== null)
    <span class="days-badge tone-{{ $tone }}" title="{{ $days }} business {{ str('day')->plural($days) }} since the form was submitted{{ $target ? ' · Target: '.$target.' days' : '' }}{{ $order->status === 'completed' ? ' (completed)' : '' }}">
        <x-icon name="clock" class="icon" /> {{ $days }}{{ $target ? '/'.$target : '' }} d
    </span>
@else
    <span class="muted small">—</span>
@endif
