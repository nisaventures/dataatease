@props(['title' => null])
@php
    $client = auth('client')->user();
    $nav = [
        ['Dashboard', 'dashboard', 'portal.dashboard', null],
        ['New order', 'plus', null, 'Part 4'],
        ['Orders', 'folder', null, 'Part 4'],
        ['Invoices', 'receipt', null, 'Part 8'],
        ['Team', 'users', null, 'Part 4'],
    ];
@endphp
<!doctype html>
<html lang="en">
<head>
    @include('partials.head', ['title' => $title])
</head>
<body class="portal-shell">
<a class="skip-link" href="#main">Skip to content</a>

<header class="topnav glass" data-open="false">
    <a href="{{ route('portal.dashboard') }}" class="sidebar-brand">
        <span class="brand-mark">D@E</span>
        <span class="brand-text">{{ $client->company->name }}<small>Client Portal</small></span>
    </a>
    <nav class="topnav-links" aria-label="Main navigation">
        @foreach ($nav as [$label, $icon, $route, $soon])
            @if ($route)
                <a href="{{ route($route) }}" class="nav-link" @if (request()->routeIs($route)) aria-current="page" @endif><x-icon :name="$icon" /> {{ $label }}</a>
            @else
                <span class="nav-link is-disabled" aria-disabled="true" title="Arrives in {{ $soon }}"><x-icon :name="$icon" /> {{ $label }}</span>
            @endif
        @endforeach
    </nav>
    <div class="topbar-spacer"></div>
    <button type="button" class="btn btn-ghost btn-icon only-mobile" data-topnav-toggle aria-label="Open navigation"><x-icon name="menu" /></button>
    <div class="dropdown">
        <button type="button" class="avatar-btn" data-dropdown-toggle aria-haspopup="menu" aria-expanded="false">
            <span class="avatar">{{ $client->initials() }}</span>
            <span class="only-desktop">{{ $client->name }}</span>
        </button>
        <div class="menu glass glass-strong" role="menu">
            <div class="menu-header">
                <strong>{{ $client->name }}</strong>
                <span>{{ $client->email }}</span>
            </div>
            <div class="menu-sep"></div>
            <div class="menu-header">@include('partials.theme-switch')</div>
            <div class="menu-sep"></div>
            <form method="POST" action="{{ route('portal.logout') }}">
                @csrf
                <button type="submit" class="menu-item" role="menuitem"><x-icon name="logout" /> Sign out</button>
            </form>
        </div>
    </div>
</header>

<main id="main" class="content animate-in">
    {{ $slot }}
</main>
@include('partials.flash')
</body>
</html>
