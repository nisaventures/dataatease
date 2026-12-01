@props(['title' => null, 'company' => null])
<!doctype html>
<html lang="en" data-theme="dark">
<head>
    @include('partials.head', ['title' => $title])
</head>
<body>
<div class="applicant-shell">
    <header class="applicant-header">
        <x-brand :sub="$company ? 'Background check for '.$company : 'Secure background check form'" />
        <div class="row">
            <span class="badge badge-accent no-dot"><x-icon name="lock" class="icon" /> Secure</span>
            @include('partials.theme-switch')
        </div>
    </header>
    <main id="main" class="applicant-card glass animate-in">
        {{ $slot }}
    </main>
    <footer class="applicant-footer">
        Your information is encrypted and used only for this background check.<br>
        Need help? Contact assistance@dataatease.com
    </footer>
</div>
</body>
</html>
