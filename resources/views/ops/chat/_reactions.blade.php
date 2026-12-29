{{-- Reactions under a message (round 25): one button per kind; filled when you reacted; the count and who reacted. --}}
@php
    $byKind = $message->reactions->groupBy('reaction');
    $conversationUuid = $open->uuid ?? request()->route('conversation');
@endphp
<div class="chat-reactions" data-chat-reactions="{{ $message->id }}">
    @foreach (\App\Models\ChatReaction::KINDS as $kind => [$emoji, $name])
        @php
            $list = $byKind->get($kind, collect());
            $mine = $list->contains('staff_user_id', $me->id);
            $who = $list->map(fn ($r) => $r->staff_user_id === $me->id ? 'You' : ($r->staff?->name ?? 'Former Staff Member'))->implode(', ');
        @endphp
        <form method="POST" action="{{ route('ops.chat.react', [$conversationUuid, $message->id]) }}" class="inline-form {{ $list->isEmpty() ? 'reaction-empty' : '' }}" data-chat-react data-no-loading>
            @csrf
            <input type="hidden" name="reaction" value="{{ $kind }}">
            <button type="submit" class="chat-reaction {{ $mine ? 'is-mine' : '' }}" aria-pressed="{{ $mine ? 'true' : 'false' }}"
                    title="{{ $list->isEmpty() ? $name : $name.': '.$who }}" aria-label="{{ $name }}{{ $list->isNotEmpty() ? ', '.$list->count().' ('.$who.')' : '' }}">
                <span aria-hidden="true">{{ $emoji }}</span>@if ($list->isNotEmpty())<span class="chat-reaction-count">{{ $list->count() }}</span>@endif
            </button>
        </form>
    @endforeach
</div>
