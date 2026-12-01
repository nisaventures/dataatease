@props(['title' => null, 'company' => null])
<!doctype html>
<html lang="en">
<head>
    @include('partials.head', ['title' => $title])
</head>
<body>
<div class="applicant-shell">
    <header class="applicant-header">
        <div class="row">
            <span class="brand-mark">D@E</span>
            <div class="brand-text"><strong>Data@Ease</strong><small>{{ $company ? 'Background check for '.$company : 'Secure background check form' }}</small></div>
        </div>
        <span class="badge badge-accent no-dot"><x-icon name="lock" class="icon" /> Secure</span>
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
