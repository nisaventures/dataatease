@props(['sub' => null, 'href' => null])
@php $gid = 'dae-g-'.\Illuminate\Support\Str::random(6); @endphp
{{-- Data At Ease logo: padlock with fingerprint, as on dataatease.com --}}
<{{ $href ? 'a' : 'span' }} @if ($href) href="{{ $href }}" @endif {{ $attributes->merge(['class' => 'brand']) }}>
    <svg class="brand-logo" viewBox="0 0 64 64" fill="none" aria-hidden="true" focusable="false">
        <defs>
            <linearGradient id="{{ $gid }}" x1="0%" y1="0%" x2="100%" y2="100%">
                <stop offset="0%" stop-color="#FF5757"/><stop offset="50%" stop-color="#D4418E"/><stop offset="100%" stop-color="#9B27B0"/>
            </linearGradient>
        </defs>
        <path d="M22 27V20C22 13.4 27.4 8 34 8s12 5.4 12 12v7" stroke="url(#{{ $gid }})" stroke-width="3.5" stroke-linecap="round"/>
        <rect x="14" y="27" width="40" height="30" rx="4" stroke="url(#{{ $gid }})" stroke-width="2.2"/>
        <path d="M34 35c-2.2 0-4 1.8-4 4M34 32c-3.9 0-7 3.1-7 7M34 29c-5.5 0-10 4.5-10 10M34 35c2.2 0 4 1.8 4 4M34 32c3.9 0 7 3.1 7 7M34 29c5.5 0 10 4.5 10 10M27 44c0 3.9 3.1 7 7 7s7-3.1 7-7" stroke="url(#{{ $gid }})" stroke-width="1.6" stroke-linecap="round"/>
        <circle cx="34" cy="42" r="2.5" fill="url(#{{ $gid }})"/>
        <path d="M33 44.5h2l.5 3.5h-3z" fill="url(#{{ $gid }})"/>
    </svg>
    <span class="brand-text">
        <span class="brand-word">DATA <span class="at">@</span> EASE</span>
        @if ($sub)<span class="brand-sub">{{ $sub }}</span>@endif
    </span>
</{{ $href ? 'a' : 'span' }}>
