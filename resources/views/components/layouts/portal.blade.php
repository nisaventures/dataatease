@props(['title' => null])
@php
    // In "View as client" (Operations Console) a preview user is shared instead of a signed-in client.
    $preview = $portalPreview ?? null;
    $client = $preview['user'] ?? auth('client')->user();
    $signedInAs = $preview ? null : \App\Support\Impersonation::current();
    // [label, icon, route, part, permission]
    $nav = array_filter([
        ['Dashboard', 'dashboard', 'portal.dashboard', null],
        $preview || $client->can('orders.create') ? ['New Order', 'plus', 'portal.orders.create', null] : null,
        ['Orders', 'folder', 'portal.orders.index', null],
        $preview || $client->can('packages.manage') ? ['Packages', 'layers', 'portal.packages.index', null] : null,
        $preview || $client->can('invoices.view') ? ['Invoices', 'receipt', 'portal.invoices.index', null] : null,
        // Round 25: Team is read only, so it lives at the bottom of the Company Profile (and on its own page for people without that profile).
        ! $preview && $client->can('users.manage') && ! $client->can('company.edit') && ! $signedInAs ? ['Team', 'users', 'portal.team.index', null] : null,
    ]);
@endphp
<!doctype html>
@php $themeOwner = $preview || $signedInAs ? auth('staff')->user() : $client; @endphp
<html lang="en" data-theme="{{ $themeOwner?->theme === 'light' ? 'light' : 'dark' }}">
<head>
    @include('partials.head', ['title' => $title])
</head>
<body class="portal-shell" @if ($preview) data-preview-mode @endif>
<a class="skip-link" href="#main">Skip to content</a>
@if ($preview)
    <div class="preview-banner" role="status">
        <x-icon name="eye" class="icon" />
        <span>Read-only preview of the Client Portal for <strong>{{ \App\Support\Text::sentenceEnd($preview['company']->name) }}</strong> Nothing can be changed here.</span>
        @if (auth('staff')->user()?->can('clients.sign-in-as') && auth('staff')->user()->can('clients.view'))
            <a href="{{ route('ops.clients.show', [$preview['company'], 'sign-in' => 1, 'return' => route('ops.clients.preview', $preview['company'])]) }}">Sign in as this client to make changes</a>
        @endif
        <a href="{{ route('ops.clients.show', $preview['company']) }}">Back to Operations Console</a>
    </div>
@endif
@if ($signedInAs)
    <div class="preview-banner impersonation-banner" role="status">
        <x-icon name="user" class="icon" />
        <span>{{ $signedInAs['staff_name'] }}, you are signed in as <strong>{{ $signedInAs['user_name'] }}</strong> of {{ \App\Support\Text::sentenceEnd($signedInAs['company_name']) }} Changes are recorded under your name. Ends at {{ \App\Support\Impersonation::expiresAt()->format('g:i A') }}.</span>
        <form method="POST" action="{{ route('portal.impersonation.end') }}" class="inline-form">@csrf<button type="submit" class="btn btn-sm">Return to Operations Console</button></form>
    </div>
@endif

<header class="topnav glass" data-open="false">
    <x-brand :href="$preview ? '#main' : route('portal.dashboard')" :sub="$client->company->name" />
    <nav class="topnav-links" aria-label="Main navigation">
        @foreach ($nav as [$label, $icon, $route, $soon])
            @if ($route)
                <a href="{{ $preview ? '#main' : route($route) }}" class="nav-link" @if (request()->routeIs($route) || ($route === 'portal.invoices.index' && request()->routeIs('portal.invoices.*')) || ($route === 'portal.orders.index' && request()->routeIs('portal.orders.show', 'portal.orders.bulk*'))) aria-current="page" @endif><x-icon :name="$icon" /> {{ $label }}</a>
            @else
                <span class="nav-link is-disabled" aria-disabled="true" title="Arrives in {{ $soon }}"><x-icon :name="$icon" /> {{ $label }}</span>
            @endif
        @endforeach
    </nav>
    <div class="topbar-spacer"></div>
    @if (! $preview)
        @php $unread = $client->unreadNotifications()->count(); @endphp
        <a href="{{ route('portal.notifications.index') }}" class="bell" aria-label="Notifications{{ $unread ? ', '.$unread.' unread' : '' }}"><x-icon name="bell" />@if ($unread)<span class="bell-count">{{ $unread > 99 ? '99+' : $unread }}</span>@endif</a>
    @endif
    @include('partials.theme-switch')
    <button type="button" class="btn btn-ghost btn-icon only-mobile" data-topnav-toggle aria-label="Open navigation"><x-icon name="menu" /></button>
    <div class="dropdown">
        <button type="button" class="avatar-btn" data-dropdown-toggle aria-haspopup="menu" aria-expanded="false">
            <span class="avatar">{{ $client->initials() }}</span>
            <span class="only-desktop avatar-name" title="{{ $client->name }}">{{ $client->name }}</span>
        </button>
        <div class="menu glass glass-strong" role="menu">
            <div class="menu-header">
                <strong>{{ $client->name }}</strong>
                <span>{{ $client->email }}</span>
            </div>
            <div class="menu-sep"></div>
            @if (! $preview && ! $signedInAs)
                <a href="{{ route('portal.notifications.preferences') }}" class="menu-item" role="menuitem"><x-icon name="bell" /> My Notifications</a>
            @endif
            @if (! $preview)
                {{-- Round 27: moved here from the dashboard header. --}}
                @if (request()->routeIs('portal.dashboard'))
                    <button type="button" class="menu-item" role="menuitem" data-modal-open="customize-dashboard"><x-icon name="dashboard" /> Customize View</button>
                @else
                    <a href="{{ route('portal.dashboard', ['customize' => 1]) }}" class="menu-item" role="menuitem"><x-icon name="dashboard" /> Customize View</a>
                @endif
            @endif
            @if (! $preview && $client->can('company.edit'))
                <a href="{{ route('portal.company.edit') }}" class="menu-item" role="menuitem"><x-icon name="building" /> Company Profile</a>
            @endif
            <form method="POST" action="{{ route('portal.logout') }}">
                @csrf
                <button type="submit" class="menu-item" role="menuitem"><x-icon name="logout" /> {{ $signedInAs ? 'Return to Operations Console' : 'Sign Out' }}</button>
            </form>
        </div>
    </div>
</header>

<main id="main" class="content animate-in">
    @if (session('warning'))
        <div class="alert alert-warning" role="alert"><x-icon name="alert" /><span>{{ session('warning') }}</span></div>
    @endif
    {{ $slot }}
</main>
@include('partials.flash')
</body>
</html>
