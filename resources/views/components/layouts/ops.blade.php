@props(['title' => null, 'heading' => null])
@php
    $staff = auth('staff')->user();
    // Operations Console navigation: [label, icon, route, part, permission].
    // Items not yet built are greyed out with the part they arrive in.
    // Items the signed-in staff member may not use are hidden.
    $nav = [
        'Overview' => [
            ['Dashboard', 'dashboard', 'ops.dashboard', null],
            ['Team Chat', 'chat', 'ops.chat.index', null, 'chat.use'],
        ],
        'Screening' => [
            ['Work Queues', 'inbox', 'ops.cases.index', null, 'cases.view'],
        ],
        'Clients & catalog' => [
            ['Clients', 'building', 'ops.clients.index', null, 'clients.view'],
            ['Searches', 'box', 'ops.products.index', null, 'products.manage'],
            ['Templates', 'mail', 'ops.verification-templates.index', null, 'templates.manage', ['ops.reporting-templates.*']],
            ['Applicant Forms', 'form', 'ops.forms.index', null, 'forms.manage', ['ops.consents.*']],
        ],
        'Finance & oversight' => [
            ['Billing', 'receipt', 'ops.billing.overview', null, 'billing.view'],
            ['Sales', 'globe', 'ops.sales.index', null, 'sales.manage'],
            ['Insights', 'chart', 'ops.insights.overview', null, 'insights.view'],
            ['Team Management', 'trending', 'ops.insights.staff', null, 'staff-quality.view', ['ops.time-off.*', 'ops.activity.*']],
            ['Time Off', 'calendar', 'ops.time-off.index', null, null, [], 'staff-quality.view'], // for staff who do not see Team Management
            ['Activity Explorer', 'activity', 'ops.activity.index', null, 'audit.view', [], 'staff-quality.view'], // a Team Management tab; listed only for staff who do not see Team Management
        ],
        'Administration' => [
            ['Staff & Roles', 'users', 'ops.staff.index', null, 'staff.manage'],
            ['System Settings', 'settings', 'ops.settings.index', null, 'settings.manage'],
            ['System Emails', 'form', 'ops.templates.index', null, 'emails.manage'],
            ['Data Migration', 'archive', 'ops.migration.index', null, 'migration.manage'],
            ['Design System', 'palette', 'ops.design-system', null, 'design-system.view'],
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
                @continue(collect($items)->every(fn ($i) => (($i[4] ?? null) && ! $staff->can($i[4])) || (isset($i[6]) && $staff->can($i[6]))))
                @php $sectionKey = \Illuminate\Support\Str::slug($section); @endphp
                <button type="button" class="nav-section" data-nav-section="{{ $sectionKey }}" aria-expanded="true" aria-controls="nav-group-{{ $sectionKey }}" title="Show or hide {{ $section }}">
                    <span>{{ $section }}</span><x-icon name="chevron-down" class="nav-section-chevron" />
                </button>
                <div class="nav-group" id="nav-group-{{ $sectionKey }}">
                @foreach ($items as $item)
                    @php [$label, $icon, $route, $soon] = $item; $permission = $item[4] ?? null; @endphp
                    @continue($permission && ! $staff->can($permission))
                    @continue(isset($item[6]) && $staff->can($item[6]))
                    @php if ($route && ! \Illuminate\Support\Facades\Route::has($route)) { [$route, $soon] = [null, 'Part 2']; } @endphp
                    @if ($route)
                        @php
                            // Exact match, or a page under this section, unless another menu item matches it more closely.
                            $closer = $navRoutes->contains(fn ($r) => $r !== $route && (request()->routeIs($r) || request()->routeIs($r.'.*')));
                            $active = request()->routeIs(...($item[5] ?? [])) || request()->routeIs($route) || request()->routeIs($route.'.*') || (! $closer && (str_ends_with($route, '.index') || str_ends_with($route, '.overview')) && request()->routeIs(\Illuminate\Support\Str::beforeLast($route, '.').'.*'));
                        @endphp
                        <a href="{{ route($route) }}" class="nav-link" @if ($active) aria-current="page" @endif title="{{ $label }}" @isset($hotkeys[$route]) data-hotkey="g {{ $hotkeys[$route] }}" aria-keyshortcuts="G {{ strtoupper($hotkeys[$route]) }}" @endisset>
                            <x-icon :name="$icon" /><span class="nav-label">{{ $label }}</span>
                            @if (in_array($route, ['ops.insights.staff', 'ops.time-off.index'], true) && $staff->can('time-off.review') && ($toReview = \App\Models\TimeOffRequest::waitingForReview()))
                                <span class="nav-count nav-count-alert" aria-label="{{ $toReview }} time off {{ str('request')->plural($toReview) }} waiting for review">{{ $toReview > 99 ? '99+' : $toReview }}</span>
                            @endif
                            @if ($route === 'ops.chat.index')
                                @php $chatUnread = app(\App\Services\TeamChat::class)->unreadTotal($staff); @endphp
                                <span class="nav-count nav-count-alert" data-chat-badge data-url="{{ route('ops.chat.unread') }}" @if (! $chatUnread) hidden @endif aria-label="{{ $chatUnread }} unread {{ str('message')->plural($chatUnread) }}">{{ $chatUnread > 99 ? '99+' : ($chatUnread ?: '') }}</span>
                            @endif
                        </a>
                    @else
                        <span class="nav-link is-disabled" title="{{ $label }} (arrives in {{ $soon }})" aria-disabled="true">
                            <x-icon :name="$icon" /><span class="nav-label">{{ $label }}</span>
                            <span class="nav-meta badge no-dot">{{ $soon }}</span>
                        </span>
                    @endif
                @endforeach
                </div>
            @endforeach
        </nav>
        <div class="sidebar-footer">
            <button type="button" class="nav-link w-full btn-ghost only-desktop" data-sidebar-toggle title="Collapse sidebar">
                <x-icon name="sidebar" /><span class="nav-label">Collapse Sidebar</span>
            </button>
        </div>
    </aside>
    <div class="scrim" aria-hidden="true"></div>

    <div class="main">
        <header class="topbar glass">
            <button type="button" class="btn btn-ghost btn-icon only-mobile menu-toggle" data-mobile-nav-toggle aria-label="Open navigation"><x-icon name="menu" /><span class="menu-dot" data-chat-dot @if (! (isset($chatUnread) ? $chatUnread : 0)) hidden @endif aria-hidden="true"></span></button>
            <div class="topbar-title"><span>{{ $heading ?? $title }}</span></div>
            <div class="topbar-spacer"></div>
            @if ($staff->can('cases.view'))
                <form method="GET" action="{{ route('ops.search') }}" class="global-search only-desktop" role="search" data-no-loading>
                    <label class="search-box"><span class="sr-only">Search Cases and Clients</span><x-icon name="search" class="icon" /><input type="search" name="q" class="input" value="{{ request()->routeIs('ops.search') ? request('q') : '' }}" placeholder="Name, ID or client"></label>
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
                    <div class="menu-clock" aria-label="Atlanta time"><x-icon name="clock" /><time data-atlanta-clock datetime="{{ now()->toIso8601String() }}">{{ now()->format('D, m/d, g:i A') }}</time><span class="menu-clock-zone">Atlanta</span></div>
                    <a href="{{ route('ops.notifications.preferences') }}" class="menu-item" role="menuitem"><x-icon name="bell" /> My Notifications</a>
                    {{-- Round 27: moved here from the dashboard header. --}}
                    @if (request()->routeIs('ops.dashboard'))
                        <button type="button" class="menu-item" role="menuitem" data-modal-open="customize-dashboard"><x-icon name="dashboard" /> Customize View</button>
                    @else
                        <a href="{{ route('ops.dashboard', ['customize' => 1]) }}" class="menu-item" role="menuitem"><x-icon name="dashboard" /> Customize View</a>
                    @endif
                    <button type="button" class="menu-item only-desktop" role="menuitem" data-modal-open="shortcuts-help"><x-icon name="keyboard" /> Keyboard Shortcuts</button>
                    <div class="only-mobile menu-header row-between"><span class="small">Appearance</span>@include('partials.theme-switch')</div>
                    <form method="POST" action="{{ route('ops.logout') }}">
                        @csrf
                        <button type="submit" class="menu-item" role="menuitem"><x-icon name="logout" /> Sign Out</button>
                    </form>
                </div>
            </div>
        </header>

        <main id="main" class="content animate-in">
            @if (session('warning'))
                <div class="alert alert-warning" role="alert"><x-icon name="alert" /><span>{{ session('warning') }}</span></div>
            @endif
            @if ($staff->can('settings.manage') && \App\Support\AssetSync::failed())
                <div class="alert alert-warning" role="alert"><x-icon name="alert" /><span>The styles and scripts in public_html/data/assets are older than this version, and the system could not update them itself (the folder is not writable). In cPanel File Manager, upload the assets folder from public_html/data in the update zip and replace the existing files; until then, some pages may look wrong.</span></div>
            @endif
            @if (($mailProblem = \App\Services\AccountInvitations::deliveryProblem()) && $staff->can('settings.manage') && ! request()->routeIs('ops.email.*'))
                <div class="alert alert-info"><x-icon name="mail" /><span>{{ $mailProblem }} <a href="{{ route('ops.email.index') }}">Set up email</a></span></div>
            @endif
            {{ $slot }}
        </main>
        <dialog class="modal" id="shortcuts-help" aria-labelledby="shortcuts-title" data-shortcuts-help>
            <div class="modal-header"><h3 id="shortcuts-title">Keyboard Shortcuts</h3><button type="button" class="btn btn-ghost btn-icon" data-modal-close aria-label="Close"><x-icon name="x" /></button></div>
            <div class="modal-body">
                <dl class="kbd-list">
                    <dt><kbd class="kbd">/</kbd></dt><dd>Search on this page</dd>
                    <dt><kbd class="kbd">j</kbd> <kbd class="kbd">k</kbd></dt><dd>Next / previous row in a list</dd>
                    <dt><kbd class="kbd">Enter</kbd></dt><dd>Open the highlighted row</dd>
                    <dt><kbd class="kbd">x</kbd></dt><dd>Select the highlighted row (bulk actions)</dd>
                    <dt><kbd class="kbd">g</kbd> <kbd class="kbd">d</kbd></dt><dd>Dashboard</dd>
                    <dt><kbd class="kbd">g</kbd> <kbd class="kbd">q</kbd></dt><dd>Work Queues</dd>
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
