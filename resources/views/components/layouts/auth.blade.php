@props(['title' => null, 'area'])
<!doctype html>
<html lang="en">
<head>
    @include('partials.head', ['title' => $title])
</head>
<body>
<main class="auth-shell">
    <div class="auth-card glass animate-in">
        <div class="brand">
            <span class="brand-mark">D@E</span>
            <div class="brand-text"><strong>Data@Ease</strong><small>{{ $area->title }}</small></div>
        </div>
        {{ $slot }}
    </div>
    <p class="auth-foot">Secure sign-in · Data@Ease employment screening<br>Protected by two-step verification</p>
</main>
@include('partials.flash')
</body>
</html>
