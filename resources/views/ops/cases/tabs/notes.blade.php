<div class="grid grid-2">
    <section class="card">
        <div class="card-header"><h3>Internal notes</h3><span class="small muted">Never visible to the client</span></div>
        <div class="card-body">
            <ul class="messages">
                @forelse ($order->notes as $note)
                    <li class="message from-us"><div class="message-meta"><strong>{{ $note->staff?->name ?? 'Staff' }}</strong> · {{ $note->created_at->appDateTime() }}</div><div class="message-body">{{ $note->body }}</div></li>
                @empty
                    <li class="small muted">No notes yet.</li>
                @endforelse
            </ul>
            @can('cases.manage')
                <form method="POST" action="{{ route('ops.cases.notes', $order) }}" class="mt-2">@csrf
                    <x-field name="body" label="New note" type="textarea" rows="3" id="note-body" required />
                    <div class="text-right"><button type="submit" class="btn btn-sm">Add note</button></div>
                </form>
            @endcan
        </div>
    </section>
    @php $messagesOn = \App\Support\Features::clientMessages(); @endphp
    @if ($messagesOn || $order->messages->isNotEmpty())
    <section class="card">
        <div class="card-header"><h3>Messages with the client</h3><span class="small muted">The client sees you as “Data At Ease”</span></div>
        <div class="card-body">
            <ul class="messages">
                @forelse ($order->messages as $message)
                    <li class="message {{ $message->isFromStaff() ? 'from-us' : 'from-them' }}"><div class="message-meta"><strong>{{ $message->author?->name ?? 'Unknown' }}</strong>{{ $message->isFromStaff() ? ' (Data At Ease)' : ' ('.$order->company->name.')' }} · {{ $message->created_at->appDateTime() }}</div><div class="message-body">{{ $message->body }}</div></li>
                @empty
                    <li class="small muted">No messages.</li>
                @endforelse
            </ul>
            @if (! $messagesOn)
                <p class="small muted mb-0 mt-1">Client messages are switched off in System settings. Earlier messages are kept here.</p>
            @endif
            @can('cases.manage')
                @if ($messagesOn)
                <form method="POST" action="{{ route('ops.cases.messages', $order) }}" class="mt-2">@csrf
                    <x-field name="body" label="Reply to the client" type="textarea" rows="3" id="message-body" required />
                    <div class="text-right"><button type="submit" class="btn btn-sm btn-primary"><x-icon name="mail" /> Send</button></div>
                </form>
                @endif
            @endcan
        </div>
    </section>
    @endif
</div>
