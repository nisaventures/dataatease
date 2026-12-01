@props(['title' => null, 'heading' => null])
@php
    $staff = auth('staff')->user();
    // Operations Console navigation. Items not yet built are shown greyed out
    // with the part in which they arrive, so the full scope is visible.
    $nav = [
        'Overview' => [
            ['Dashboard', 'dashboard', 'ops.dashboard', null],
        ],
        'Screening' => [
            ['Work queues', 'inbox', null, 'Part 5'],
            ['Cases', 'folder', null, 'Part 5'],
        ],
        'Clients & catalogue' => [
            ['Clients', 'building', null, 'Part 2'],
            ['Products', 'box', null, 'Part 2'],
            ['Form builder', 'form', null, 'Part 2'],
        ],
        'Finance & oversight' => [
            ['Billing', 'receipt', null, 'Part 8'],
            ['Activity Explorer', 'activity', null, 'Part 9'],
        ],
        'Administration' => [
            ['Staff & roles', 'users', null, 'Part 2'],
            ['Design system', 'palette', 'ops.design-system', null],
        ],
    ];
@endphp
<!doctype html>
<html lang="en">
<head>
    @include('partials.head', ['title' => $title])
</head>
<body>
<a class="skip-link" href="#main">Skip to content</a>
<div class="app" data-sidebar="expanded" data-mobile-nav="closed">
    <aside class="sidebar glass" aria-label="Main navigation">
        <a href="{{ route('ops.dashboard') }}" class="sidebar-brand">
            <span class="brand-mark">D@E</span>
            <span class="brand-text">Data@Ease<small>Operations Console</small></span>
        </a>
        <nav class="nav">
            @foreach ($nav as $section => $items)
                <div class="nav-section">{{ $section }}</div>
                @foreach ($items as [$label, $icon, $route, $soon])
                    @if ($route)
                        <a href="{{ route($route) }}" class="nav-link" @if (request()->routeIs($route)) aria-current="page" @endif title="{{ $label }}">
                            <x-icon :name="$icon" /><span class="nav-label">{{ $label }}</span>
                        </a>
                    @else
                        <span class="nav-link is-disabled" title="{{ $label }} (arrives in {{ $soon }})" aria-disabled="true">
                            <x-icon :name="$icon" /><span class="nav-label">{{ $label }}</span>
                            <span class="nav-meta badge no-dot">{{ $soon }}</span>
                        </span>
                    @endif
                @endforeach
            @endforeach
        </nav>
        <div class="sidebar-footer">
            <button type="button" class="nav-link w-full btn-ghost only-desktop" data-sidebar-toggle title="Collapse sidebar">
                <x-icon name="sidebar" /><span class="nav-label">Collapse sidebar</span>
            </button>
        </div>
    </aside>
    <div class="scrim" aria-hidden="true"></div>

    <div class="main">
        <header class="topbar glass">
            <button type="button" class="btn btn-ghost btn-icon only-mobile" data-mobile-nav-toggle aria-label="Open navigation"><x-icon name="menu" /></button>
            <div class="topbar-title">{{ $heading ?? $title }}</div>
            <div class="topbar-spacer"></div>
            <span class="only-desktop">@include('partials.theme-switch')</span>
            <div class="dropdown">
                <button type="button" class="avatar-btn" data-dropdown-toggle aria-haspopup="menu" aria-expanded="false">
                    <span class="avatar">{{ $staff->initials() }}</span>
                    <span class="only-desktop">{{ $staff->name }}</span>
                    <x-icon name="chevron-down" class="icon only-desktop" />
                </button>
                <div class="menu glass glass-strong" role="menu">
                    <div class="menu-header">
                        <strong>{{ $staff->name }}</strong>
                        <span>{{ $staff->email }} · {{ $staff->getRoleNames()->implode(', ') ?: 'No role' }}</span>
                    </div>
                    <div class="menu-sep"></div>
                    <div class="only-mobile menu-header">@include('partials.theme-switch')</div>
                    <form method="POST" action="{{ route('ops.logout') }}">
                        @csrf
                        <button type="submit" class="menu-item" role="menuitem"><x-icon name="logout" /> Sign out</button>
                    </form>
                </div>
            </div>
        </header>

        <main id="main" class="content animate-in">
            {{ $slot }}
        </main>
    </div>
</div>
@include('partials.flash')
</body>
</html>
