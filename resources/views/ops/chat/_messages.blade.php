{{-- Messages in a conversation. Expects $messages (oldest first, with author and orders) and $me. --}}
@foreach ($messages as $message)
    @php $mine = $message->staff_user_id === $me->id; @endphp
    <article class="chat-message {{ $mine ? 'is-mine' : '' }}" id="message-{{ $message->id }}" data-message-id="{{ $message->id }}" data-author="{{ $mine ? 'You' : strtok((string) $message->author?->name, ' ') }}">
        @unless ($mine)<span class="avatar avatar-sm" aria-hidden="true">{{ $message->author?->initials() ?? '?' }}</span>@endunless
        <div class="chat-bubble">
            <div class="chat-meta"><strong>{{ $mine ? 'You' : ($message->author?->name ?? 'Former Staff Member') }}</strong><time datetime="{{ $message->created_at->toIso8601String() }}">{{ $message->created_at->isToday() ? $message->created_at->format('g:i A') : $message->created_at->appDateTime() }}</time></div>
            @if ($message->trashed())
                <p class="chat-text is-deleted">Message deleted.</p>
            @else
                <p class="chat-text">{{ \App\Services\TeamChat::render($message) }}</p>
                @if ($mine)
                    <form method="POST" action="{{ route('ops.chat.message.destroy', [$message->conversation->uuid ?? request()->route('conversation'), $message->id]) }}" class="chat-delete" data-confirm="Delete this message? Everyone in the conversation will see “Message deleted.”">
                        @csrf @method('DELETE')
                        <button type="submit" class="btn btn-ghost btn-sm" aria-label="Delete this message"><x-icon name="trash" /></button>
                    </form>
                @endif
            @endif
        </div>
    </article>
@endforeach
