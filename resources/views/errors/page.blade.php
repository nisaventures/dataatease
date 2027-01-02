{{-- Round 27: branded error pages. Kept free of session and sign-in lookups so they render even when those fail. --}}
@php
    $area = request()->is('ops', 'ops/*') ? 'ops' : (request()->is('apply', 'apply/*', 'upload', 'upload/*') ? null : 'portal');
    $home = $area ? url($area) : null;
@endphp
<!doctype html>
<html lang="en" data-theme="dark">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<meta name="robots" content="noindex, nofollow">
<meta name="color-scheme" content="light dark">
<title>{{ $title }} · Data At Ease</title>
<link rel="icon" href="{{ asset('assets/dae/favicon.svg') }}" type="image/svg+xml">
<script src="{{ asset('assets/dae/theme.js') }}"></script>
<link rel="stylesheet" href="{{ asset('assets/dae/glass.css') }}?v={{ @filemtime(public_path('assets/dae/glass.css')) }}">
<script src="{{ asset('assets/dae/glass.js') }}?v={{ @filemtime(public_path('assets/dae/glass.js')) }}" defer></script>
</head>
<body>
<main class="error-shell">
    <div class="error-card glass animate-in" role="alert">
        <x-brand />
        <span class="notice-icon" aria-hidden="true"><x-icon :name="$icon" /></span>
        <span class="error-code">Error {{ $code }}</span>
        <h1>{{ $title }}</h1>
        <p>{{ $message }}</p>
        <div class="row">
            <button type="button" class="btn" data-history-back>Go Back</button>
            @if ($home)<a href="{{ $home }}" class="btn btn-primary">{{ $area === 'ops' ? 'Operations Console' : 'Client Portal' }}</a>@endif
        </div>
    </div>
</main>
</body>
</html>
