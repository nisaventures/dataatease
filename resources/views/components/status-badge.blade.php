@props(['status'])
@php
    // Order / search status shared by all three experiences.
    $map = [
        'invited' => ['badge-invited', 'Invited'],
        'requested' => ['badge-requested', 'Requested'],
        'ongoing' => ['badge-ongoing', 'Ongoing'],
        'completed' => ['badge-completed', 'Completed'],
        'cancelled' => ['', 'Canceled'],
    ];
    [$class, $label] = $map[strtolower($status)] ?? ['', ucfirst($status)];
@endphp
<span {{ $attributes->merge(['class' => "badge badge-status {$class}"]) }}>{{ $label }}</span>
