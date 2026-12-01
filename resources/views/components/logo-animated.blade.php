{{-- Animated padlock logo from the dataatease.com hero (motion stops when the user prefers reduced motion) --}}
<div class="logo-anim" aria-hidden="true">
    <svg viewBox="0 0 200 220" fill="none" focusable="false">
        <defs>
            <linearGradient id="dae-hero-g" x1="0%" y1="0%" x2="100%" y2="100%">
                <stop offset="0%" stop-color="#FF5757"/><stop offset="50%" stop-color="#D4418E"/><stop offset="100%" stop-color="#9B27B0"/>
            </linearGradient>
            <radialGradient id="dae-hero-glow" cx="50%" cy="50%" r="50%">
                <stop offset="0%" stop-color="#D4418E" stop-opacity="0.15"/><stop offset="100%" stop-color="#D4418E" stop-opacity="0"/>
            </radialGradient>
            <filter id="dae-hero-blur"><feGaussianBlur stdDeviation="3"/></filter>
        </defs>
        <ellipse cx="100" cy="130" rx="80" ry="70" fill="url(#dae-hero-glow)" filter="url(#dae-hero-blur)"/>
        <rect x="38" y="95" width="124" height="96" rx="14" stroke="url(#dae-hero-g)" stroke-width="4" opacity="0.9"/>
        <path class="fp-ridge-1" d="M100 138 c-4 0-7 3-7 7 M100 138 c4 0 7 3 7 7" stroke="url(#dae-hero-g)" stroke-width="1.6" stroke-linecap="round"/>
        <path class="fp-ridge-2" d="M100 132 c-7.5 0-13.5 6-13.5 13 M100 132 c7.5 0 13.5 6 13.5 13" stroke="url(#dae-hero-g)" stroke-width="1.6" stroke-linecap="round"/>
        <path class="fp-ridge-3" d="M100 126 c-12 0-21 9.5-21 20 M100 126 c12 0 21 9.5 21 20" stroke="url(#dae-hero-g)" stroke-width="1.6" stroke-linecap="round"/>
        <path class="fp-ridge-4" d="M100 120 c-16.5 0-29 13-29 27 M100 120 c16.5 0 29 13 29 27" stroke="url(#dae-hero-g)" stroke-width="1.6" stroke-linecap="round"/>
        <path class="fp-ridge-5" d="M72 155 c0 15.5 12.5 28 28 28 M128 155 c0 15.5-12.5 28-28 28" stroke="url(#dae-hero-g)" stroke-width="1.6" stroke-linecap="round"/>
        <path class="fp-ridge-6" d="M62 148 c0 21 17 38 38 38 M138 148 c0 21-17 38-38 38" stroke="url(#dae-hero-g)" stroke-width="1.6" stroke-linecap="round" opacity=".7"/>
        <path class="fp-ridge-7" d="M54 142 c0 26 21 47 46 47 M146 142 c0 26-21 47-46 47" stroke="url(#dae-hero-g)" stroke-width="1.4" stroke-linecap="round" opacity=".4"/>
        <g class="keyhole"><circle cx="100" cy="140" r="9" fill="url(#dae-hero-g)" opacity="0.95"/><path d="M96 149 h8 l-1.5 14 h-5z" fill="url(#dae-hero-g)" opacity="0.95"/></g>
        <g class="shackle"><path d="M68 97 V70 C68 50.5 83 36 100 36 C117 36 132 50.5 132 70 V97" stroke="url(#dae-hero-g)" stroke-width="7" stroke-linecap="round"/></g>
        <circle class="glow-ring" cx="100" cy="143" r="50" stroke="url(#dae-hero-g)" stroke-width="1" opacity="0.3"/>
    </svg>
    <div class="logo-anim-label gtxt">DATA @ EASE</div>
</div>
