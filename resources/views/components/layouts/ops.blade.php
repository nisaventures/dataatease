@props(['title' => null, 'heading' => null])
@php
    $staff = auth('staff')->user();
    // Operations Console navigation: [label, icon, route, part, permission].
    // Items not yet built are greyed out with the part they arrive in.
    // Items the signed-in staff member may not use are hidden.
    $nav = [
        'Overview' => [
            ['Dashboard', 'dashboard', 'ops.dashboard', null],
        ],
        'Screening' => [
            ['Work queues', 'inbox', 'ops.cases.index', null, 'cases.view'],
        ],
        'Clients & catalog' => [
            ['Clients', 'building', 'ops.clients.index', null, 'clients.view'],
            ['Products', 'box', 'ops.products.index', null, 'products.manage'],
            ['Search categories', 'tag', 'ops.product-categories.index', null, 'products.manage'],
            ['Result wording', 'quote', 'ops.result-templates.index', null, 'products.manage'],
            ['Verification emails', 'mail', 'ops.verification-templates.index', null, 'products.manage'],
            ['Form builder', 'form', 'ops.forms.index', null, 'forms.manage'],
            ['Consent texts', 'shield', 'ops.consents.index', null, 'forms.manage'],
        ],
        'Finance & oversight' => [
            ['Billing', 'receipt', 'ops.billing.overview', null, 'billing.view'],
            ['Insights', 'chart', 'ops.insights.overview', null, 'insights.view'],
            ['Staff quality', 'trending', 'ops.insights.staff', null, 'insights.view'],
            ['Activity Explorer', 'activity', 'ops.activity.index', null, 'audit.view'],
        ],
        'Administration' => [
            ['Staff & roles', 'users', 'ops.staff.index', null, 'staff.manage'],
            ['System settings', 'settings', 'ops.settings.index', null, 'settings.manage'],
            ['Holidays', 'calendar', 'ops.holidays.index', null, 'settings.manage'],
            ['Email', 'mail', 'ops.email.index', null, 'settings.manage'],
            ['Email templates', 'form', 'ops.templates.index', null, 'settings.manage'],
            ['Data migration', 'archive', 'ops.migration.index', null, 'settings.manage'],
            ['Design system', 'palette', 'ops.design-system', null],
        ],
    ];
    $navRoutes = collect($nav)->flatten(1)->pluck(2)->filter();
    // "g" then a letter jumps to a page (see the Keyboard shortcuts dialog).
    $hotkeys = ['ops.dashboard' => 'd', 'ops.cases.index' => 'q', 'ops.clients.index' => 'c', 'ops.billing.overview' => 'b', 'ops.insights.overview' => 'i', 'ops.activity.index' => 'a', 'ops.notifications.index' => 'n'];
@endphp
<!doctype html>
<html lang="en" data-theme="{{ $staff->theme === 'light' ? 'light' : 'dark' }}">
<head>
    @include('partials.head', ['title' => $title])
</head>
<body>
<a class="skip-link" href="#main">Skip to content</a>
<div class="app" data-sidebar="expanded" data-mobile-nav="closed">
    <aside class="sidebar glass" aria-label="Main navigation">
        <x-brand :href="route('ops.dashboard')" sub="Operations Console" class="sidebar-brand" />
        <nav class="nav">
            @foreach ($nav as $section => $items)
                <div class="nav-section">{{ $section }}</div>
                @foreach ($items as $item)
                    @php [$label, $icon, $route, $soon] = $item; $permission = $item[4] ?? null; @endphp
                    @continue($permission && ! $staff->can($permission))
                    @php if ($route && ! \Illuminate\Support\Facades\Route::has($route)) { [$route, $soon] = [null, 'Part 2']; } @endphp
                    @if ($route)
                        @php
                            // Exact match, or a page under this section, unless another menu item matches it more closely.
                            $closer = $navRoutes->contains(fn ($r) => $r !== $route && (request()->routeIs($r) || request()->routeIs($r.'.*')));
                            $active = request()->routeIs($route) || request()->routeIs($route.'.*') || (! $closer && (str_ends_with($route, '.index') || str_ends_with($route, '.overview')) && request()->routeIs(\Illuminate\Support\Str::beforeLast($route, '.').'.*'));
                        @endphp
                        <a href="{{ route($route) }}" class="nav-link" @if ($active) aria-current="page" @endif title="{{ $label }}" @isset($hotkeys[$route]) data-hotkey="g {{ $hotkeys[$route] }}" aria-keyshortcuts="G {{ strtoupper($hotkeys[$route]) }}" @endisset>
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
            @if ($staff->can('cases.view'))
                <form method="GET" action="{{ route('ops.search') }}" class="global-search only-desktop" role="search" data-no-loading>
                    <label class="search-box"><span class="sr-only">Search cases and clients</span><x-icon name="search" class="icon" /><input type="search" name="q" class="input" value="{{ request()->routeIs('ops.search') ? request('q') : '' }}" placeholder="Search applicants, Order IDs, clients"></label>
                </form>
            @endif
            @php $unread = $staff->unreadNotifications()->count(); @endphp
            <a href="{{ route('ops.notifications.index') }}" class="bell" aria-label="Notifications{{ $unread ? ', '.$unread.' unread' : '' }}"><x-icon name="bell" />@if ($unread)<span class="bell-count">{{ $unread > 99 ? '99+' : $unread }}</span>@endif</a>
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
                    <a href="{{ route('ops.notifications.preferences') }}" class="menu-item" role="menuitem"><x-icon name="bell" /> My notifications</a>
                    <button type="button" class="menu-item only-desktop" role="menuitem" data-modal-open="shortcuts-help"><x-icon name="keyboard" /> Keyboard shortcuts</button>
                    <div class="only-mobile menu-header row-between"><span class="small">Appearance</span>@include('partials.theme-switch')</div>
                    <form method="POST" action="{{ route('ops.logout') }}">
                        @csrf
                        <button type="submit" class="menu-item" role="menuitem"><x-icon name="logout" /> Sign out</button>
                    </form>
                </div>
            </div>
        </header>

        <main id="main" class="content animate-in">
            @if (session('warning'))
                <div class="alert alert-warning" role="alert"><x-icon name="alert" /><span>{{ session('warning') }}</span></div>
            @endif
            @if (($mailProblem = \App\Services\AccountInvitations::deliveryProblem()) && $staff->can('settings.manage') && ! request()->routeIs('ops.email.*'))
                <div class="alert alert-info"><x-icon name="mail" /><span>{{ $mailProblem }} <a href="{{ route('ops.email.index') }}">Set up email</a></span></div>
            @endif
            {{ $slot }}
        </main>
        <dialog class="modal" id="shortcuts-help" aria-labelledby="shortcuts-title" data-shortcuts-help>
            <div class="modal-header"><h3 id="shortcuts-title">Keyboard shortcuts</h3><button type="button" class="btn btn-ghost btn-icon" data-modal-close aria-label="Close"><x-icon name="x" /></button></div>
            <div class="modal-body">
                <dl class="kbd-list">
                    <dt><kbd class="kbd">/</kbd></dt><dd>Search on this page</dd>
                    <dt><kbd class="kbd">j</kbd> <kbd class="kbd">k</kbd></dt><dd>Next / previous row in a list</dd>
                    <dt><kbd class="kbd">Enter</kbd></dt><dd>Open the highlighted row</dd>
                    <dt><kbd class="kbd">x</kbd></dt><dd>Select the highlighted row (bulk actions)</dd>
                    <dt><kbd class="kbd">g</kbd> <kbd class="kbd">d</kbd></dt><dd>Dashboard</dd>
                    <dt><kbd class="kbd">g</kbd> <kbd class="kbd">q</kbd></dt><dd>Work queues</dd>
                    <dt><kbd class="kbd">g</kbd> <kbd class="kbd">c</kbd></dt><dd>Clients</dd>
                    <dt><kbd class="kbd">g</kbd> <kbd class="kbd">b</kbd></dt><dd>Billing</dd>
                    <dt><kbd class="kbd">g</kbd> <kbd class="kbd">i</kbd></dt><dd>Insights</dd>
                    <dt><kbd class="kbd">g</kbd> <kbd class="kbd">a</kbd></dt><dd>Activity Explorer</dd>
                    <dt><kbd class="kbd">?</kbd></dt><dd>Show this list</dd>
                </dl>
            </div>
        </dialog>
    </div>
</div>
@include('partials.flash')
</body>
</html>
