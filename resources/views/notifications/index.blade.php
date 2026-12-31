<x-dynamic-component :component="'layouts.'.$area" title="Notifications">
    <div class="page-header">
        <div>
            <h1>Notifications</h1>
            <p>Updates about your {{ $area === 'ops' ? 'cases' : 'orders' }}. Choose what you receive under <a href="{{ route($area.'.notifications.preferences') }}">My Notifications</a>.</p>
        </div>
        @if ($unreadCount)
            <div class="page-actions">
                <form method="POST" action="{{ route($area.'.notifications.read-all') }}">@csrf<button type="submit" class="btn"><x-icon name="check" /> Mark All As Read</button></form>
            </div>
        @endif
    </div>
    <nav class="tabs" aria-label="Notifications">
        <a href="{{ route($area.'.notifications.index') }}" class="tab" @if ($show === 'new') aria-current="page" @endif>New @if ($unreadCount)<span class="badge badge-accent no-dot">{{ $unreadCount }}</span>@endif</a>
        <a href="{{ route($area.'.notifications.index', ['show' => 'all']) }}" class="tab" @if ($show === 'all') aria-current="page" @endif>All</a>
    </nav>
    <section class="card">
        <ul class="notice-list">
            @forelse ($notifications as $n)
                <li class="{{ $n->read_at ? '' : 'is-unread' }}">
                    <a href="{{ route($area.'.notifications.open', $n->id) }}">
                        <span class="notice-dot" aria-hidden="true"></span>
                        <span class="notice-text">
                            <strong>{{ $n->data['title'] ?? 'Notification' }}</strong>
                            <span class="small muted">{{ \Illuminate\Support\Str::limit($n->data['body'] ?? '', 160) }}</span>
                        </span>
                        <span class="xsmall muted nowrap">{{ $n->created_at->diffForHumans() }}</span>
                    </a>
                </li>
            @empty
                <li class="empty"><x-icon name="bell" /><p>{{ $show === 'new' ? 'You are all caught up. Earlier notifications are under All.' : 'No notifications yet.' }}</p></li>
            @endforelse
        </ul>
        {{ $notifications->links() }}
    </section>
</x-dynamic-component>
