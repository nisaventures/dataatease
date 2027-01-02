{{-- Round 27: portal search results. $dropdown: the short list under the dashboard box (links only). --}}
@if (mb_strlen($q) < 2)
    <p class="quick-search-note">Type at least 2 characters.</p>
@elseif ($actions->isEmpty() && $orders->isEmpty())
    <p class="quick-search-note">No orders or actions match “{{ $q }}”. Try a name, email or Order ID.</p>
@else
    @if ($actions->isNotEmpty())
        <div class="quick-search-group">
            <span class="quick-search-heading">Quick Actions</span>
            @foreach ($actions as $a)
                <a href="{{ $a['url'] }}" class="quick-search-item" data-quick-search-item>
                    <span class="quick-search-icon" aria-hidden="true"><x-icon :name="$a['icon']" /></span>
                    <span class="quick-search-text"><strong>{{ $a['title'] }}</strong><span>{{ $a['hint'] }}</span></span>
                </a>
            @endforeach
        </div>
    @endif
    @if ($orders->isNotEmpty())
        <div class="quick-search-group">
            <span class="quick-search-heading">Orders</span>
            @foreach ($orders as $order)
                <a href="{{ route('portal.orders.show', $order) }}" class="quick-search-item" data-quick-search-item>
                    <span class="quick-search-icon" aria-hidden="true"><x-icon name="user" /></span>
                    <span class="quick-search-text"><strong>{{ $order->applicant->fullName() }}</strong><span>{{ $order->reference }} · {{ $order->created_at->appDate() }}@if ($order->client_reference) · {{ $order->client_reference }}@endif</span></span>
                    <x-status-badge :status="$order->status" />
                </a>
            @endforeach
        </div>
    @endif
    @if ($dropdown)
        <a href="{{ route('portal.search', ['q' => $q]) }}" class="quick-search-all" data-quick-search-item>See all results for “{{ $q }}”</a>
    @endif
@endif
