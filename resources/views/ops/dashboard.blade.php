<x-layouts.ops title="Dashboard">
    <div class="page-header">
        <div>
            <h1>Good {{ now()->hour < 12 ? 'morning' : (now()->hour < 17 ? 'afternoon' : 'evening') }}, {{ strtok(auth('staff')->user()->name, ' ') }}</h1>
            <p>{{ now()->format('l') }}, {{ now()->appDate() }} · Atlanta time {{ now()->format('g:i A T') }}</p>
        </div>
        <div class="page-actions">
            @can('clients.impersonate-view')
                @php $viewClients = \App\Models\Company::orderBy('name')->get(['id', 'name', 'status']); @endphp
                <div class="dropdown client-switch">
                    <button type="button" class="btn" data-dropdown-toggle aria-haspopup="menu" aria-expanded="false"><x-icon name="eye" /> View As Client<x-icon name="chevron-down" class="icon" /></button>
                    <div class="menu glass glass-strong" role="menu" aria-label="Choose a client">
                        @if ($viewClients->count() > 6)
                            <label class="sr-only" for="client-switch-find">Find a client</label>
                            <input type="search" id="client-switch-find" class="input client-switch-find" placeholder="Find a client" autocomplete="off" data-menu-filter>
                        @endif
                        <div class="client-switch-list">
                            @forelse ($viewClients as $vc)
                                <div class="client-switch-row" data-menu-filter-item="{{ mb_strtolower($vc->name) }}">
                                    <a href="{{ route('ops.clients.preview', $vc) }}" class="menu-item" role="menuitem" target="_blank" rel="noopener">{{ $vc->name }}@if ($vc->status && $vc->status !== 'active')<span class="xsmall muted">{{ ucfirst($vc->status) }}</span>@endif</a>
                                    @can('clients.sign-in-as')<a href="{{ route('ops.clients.show', [$vc, 'sign-in' => 1]) }}" class="client-switch-signin" title="Sign in as a user of {{ $vc->name }}">Sign In</a>@endcan
                                </div>
                            @empty
                                <p class="small muted m-0 client-switch-empty">No clients yet.</p>
                            @endforelse
                            <p class="small muted client-switch-empty" data-menu-filter-empty hidden>No client matches.</p>
                        </div>
                        <p class="xsmall muted client-switch-note">Opens a read-only preview of the client's portal in a new tab.@can('clients.sign-in-as') Sign In lets you act as one of their users.@endcan</p>
                    </div>
                </div>
            @endcan
            <button type="button" class="btn" data-modal-open="customize-dashboard"><x-icon name="settings" /> Customize View</button>
        </div>
    </div>
    @php $link = fn (array $q, string $anchor) => route('ops.dashboard', array_merge(request()->only(['clients', 'trend', 'client', 'off', 'pto']), $q)).'#'.$anchor; @endphp
    @include('partials.dashboard-grid', ['widgetDir' => 'ops.widgets', 'layoutUrl' => route('ops.dashboard.layout')])
</x-layouts.ops>
