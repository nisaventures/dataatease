@props(['title' => null, 'area'])
<!doctype html>
<html lang="en" data-theme="dark">
<head>
    @include('partials.head', ['title' => $title])
</head>
<body>
<div class="auth-theme">@include('partials.theme-switch')</div>
<main class="auth-shell">
    <section class="auth-hero animate-in">
        <x-logo-animated />
        <div>
            <div class="eyebrow">{{ $area->title }}</div>
            @if ($area->key === 'ops')
                <h1><span class="gtxt">Screen with certainty.</span><br>Every case, every search, in one place.</h1>
            @else
                <h1><span class="gtxt">Hire with certainty.</span><br>Background screening built for accuracy.</h1>
            @endif
        </div>
        <p>{{ $area->key === 'ops'
            ? 'The Data@Ease Operations Console for processing, verifying and reporting every background check.'
            : 'Order checks, follow every search and download your reports, all in one secure portal.' }}</p>
    </section>

    <div class="auth-card glass animate-in">
        <x-brand :sub="$area->title" />
        {{ $slot }}
    </div>

    <p class="auth-foot">Secure sign-in · Protected by two-step verification · © {{ now()->year }} Data At Ease</p>
</main>
@include('partials.flash')
</body>
</html>
