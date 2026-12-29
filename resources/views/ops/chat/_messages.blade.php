{{-- Messages in a conversation. Expects $messages (oldest first, with author, orders, replyTo and replies_count), $me,
     $people (member names, shown as @mentions) and $thread (the thread being viewed, or null). --}}
@foreach ($messages as $message)
    @php
        $mine = $message->staff_user_id === $me->id;
        $who = $mine ? 'You' : ($message->author?->name ?? 'Former Staff Member');
        $conversationUuid = $open->uuid ?? request()->route('conversation');
    @endphp
    <article class="chat-message {{ $mine ? 'is-mine' : '' }}" id="message-{{ $message->id }}" data-message-id="{{ $message->id }}" data-author="{{ $mine ? 'You' : strtok((string) $message->author?->name, ' ') }}" @if ($message->reply_to_id) data-reply-parent="{{ $message->reply_to_id }}" @endif>
        @unless ($mine)<span class="avatar avatar-sm" aria-hidden="true">{{ $message->author?->initials() ?? '?' }}</span>@endunless
        <div class="chat-bubble">
            <div class="chat-meta"><strong>{{ $who }}</strong><time datetime="{{ $message->created_at->toIso8601String() }}">{{ $message->created_at->isToday() ? $message->created_at->format('g:i A') : $message->created_at->appDateTime() }}</time></div>
            @if ($message->reply_to_id && ! ($thread && $thread->id === $message->reply_to_id))
                @php $parent = $message->replyTo; @endphp
                <a class="chat-quote" href="{{ route('ops.chat.show', [$conversationUuid, 'thread' => $message->reply_to_id]) }}">
                    <strong>{{ $parent?->staff_user_id === $me->id ? 'You' : ($parent?->author?->name ?? 'Message') }}</strong>
                    <span>{{ $parent && ! $parent->trashed() ? \Illuminate\Support\Str::limit(preg_replace('/\s+/', ' ', $parent->body), 90) : 'Message deleted.' }}</span>
                </a>
            @endif
            @if ($message->trashed())
                <p class="chat-text is-deleted">Message deleted.</p>
            @else
                @if (trim((string) $message->body) !== '')<p class="chat-text">{{ \App\Services\TeamChat::render($message, null, true, $people ?? []) }}</p>@endif
                @if ($message->attachments->isNotEmpty())
                    <div class="chat-files">
                        @foreach ($message->attachments as $file)
                            @php $url = route('ops.chat.attachment', [$conversationUuid, $file->uuid]); @endphp
                            @if (in_array($file->mime, ['image/jpeg', 'image/png', 'image/gif', 'image/webp'], true))
                                <a href="{{ $url }}" target="_blank" rel="noopener" class="chat-image" title="{{ $file->original_name }}"><img src="{{ $url }}" alt="{{ $file->original_name }}" loading="lazy"></a>
                            @else
                                <a href="{{ $url }}?download=1" class="chat-file"><x-icon name="file" /><span>{{ $file->original_name }}<span class="xsmall muted">{{ $file->readableSize() }}</span></span></a>
                            @endif
                        @endforeach
                    </div>
                @endif
                @include('ops.chat._reactions', ['message' => $message])
            @endif
            <div class="chat-actions">
                @unless ($message->trashed())
                    <button type="button" class="btn btn-ghost btn-sm" data-chat-reply="{{ $message->reply_to_id ?: $message->id }}" data-reply-author="{{ $who }}" data-reply-text="{{ \Illuminate\Support\Str::limit(preg_replace('/\s+/', ' ', $message->body), 80) }}"><x-icon name="chat" /> Reply</button>
                @endunless
                @if (! $message->reply_to_id && ($message->replies_count ?? 0) > 0 && ! ($thread && $thread->id === $message->id))
                    <a href="{{ route('ops.chat.show', [$conversationUuid, 'thread' => $message->id]) }}" class="chat-replies-link">{{ $message->replies_count }} {{ str('Reply')->plural($message->replies_count) }}</a>
                @endif
                @if ($mine && ! $message->trashed())
                    <form method="POST" action="{{ route('ops.chat.message.destroy', [$conversationUuid, $message->id]) }}" class="inline-form" data-confirm="Delete this message? Everyone in the conversation will see “Message deleted.”">
                        @csrf @method('DELETE')
                        <button type="submit" class="btn btn-ghost btn-sm" aria-label="Delete this message"><x-icon name="trash" /></button>
                    </form>
                @endif
            </div>
        </div>
    </article>
@endforeach
