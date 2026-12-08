@props(['title' => null, 'company' => null, 'ctx' => null])
<!doctype html>
<html lang="en" data-theme="dark">
<head>
    @include('partials.head', ['title' => $title])
</head>
<body>
@if ($ctx && ! $ctx->isApplicant())
    <div class="preview-banner" role="status">
        <x-icon name="user" class="icon" />
        <span>{{ $ctx->role === 'staff' ? 'Data At Ease staff: completing' : 'You are completing' }} this form on behalf of <strong>{{ $ctx->order->applicant->fullName() }}</strong> · Order {{ $ctx->order->reference }}</span>
        <a href="{{ $ctx->orderUrl() }}">Back to the {{ $ctx->role === 'staff' ? 'case' : 'order' }}</a>
    </div>
@endif
<a class="skip-link" href="#main">Skip to content</a>
<div class="applicant-shell">
    <header class="applicant-header">
        <x-brand :sub="$company ? 'Employment Screening for '.$company : 'Secure Employment Screening form'" />
        <div class="row">
            <span class="badge badge-accent no-dot"><x-icon name="lock" class="icon" /> Secure</span>
            @include('partials.theme-switch')
        </div>
    </header>
    <main id="main" class="applicant-card glass animate-in">
        @if (session('warning'))
            <div class="alert alert-warning" role="alert"><x-icon name="alert" /><span>{{ session('warning') }}</span></div>
        @endif
        {{ $slot }}
    </main>
    <footer class="applicant-footer">
        Your information is encrypted and used only for this Employment Screening.<br>
        Need help? Contact us at assistance@dataatease.com.
    </footer>
</div>
@include('partials.flash')
</body>
</html>
