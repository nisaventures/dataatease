<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<meta name="csrf-token" content="{{ csrf_token() }}">
<meta name="robots" content="noindex, nofollow">
<meta name="color-scheme" content="light dark">
<title>{{ $title ? $title.' · ' : '' }}Data@Ease</title>
<link rel="icon" href="{{ asset('assets/dae/favicon.svg') }}" type="image/svg+xml">
<script src="{{ asset('assets/dae/theme.js') }}"></script>
<link rel="stylesheet" href="{{ asset('assets/dae/glass.css') }}?v={{ filemtime(public_path('assets/dae/glass.css')) }}">
<script src="{{ asset('assets/dae/glass.js') }}?v={{ filemtime(public_path('assets/dae/glass.js')) }}" defer></script>
