<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<meta name="csrf-token" content="{{ csrf_token() }}">
<meta name="robots" content="noindex, nofollow">
<meta name="color-scheme" content="light dark">
<title>{{ $title ? $title.' · ' : '' }}Data At Ease</title>
<link rel="icon" href="{{ asset('assets/dae/favicon.svg') }}" type="image/svg+xml">
@php
    // The signed-in user of the area being viewed decides the theme (stored per user in the database).
    $themeArea = request()->is('ops', 'ops/*') ? 'ops' : (request()->is('portal', 'portal/*') ? 'portal' : null);
    $themeUser = $themeArea ? auth($themeArea === 'ops' ? 'staff' : 'client')->user() : null;
@endphp
@if ($themeUser)
<meta name="dae-theme" content="{{ $themeUser->theme }}">
<meta name="dae-theme-endpoint" content="{{ route($themeArea.'.preferences.theme') }}">
@endif
<script src="{{ asset('assets/dae/theme.js') }}?v={{ filemtime(public_path('assets/dae/theme.js')) }}"></script>
<link rel="stylesheet" href="{{ asset('assets/dae/glass.css') }}?v={{ filemtime(public_path('assets/dae/glass.css')) }}">
<script src="{{ asset('assets/dae/glass.js') }}?v={{ filemtime(public_path('assets/dae/glass.js')) }}" defer></script>
