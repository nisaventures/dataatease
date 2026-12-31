<x-layouts.ops title="Team Chat">
    <h1 class="sr-only">Team Chat</h1>
    <div class="chat {{ $open ? 'has-open' : '' }}">
        <aside class="card chat-list" aria-label="Conversations">
            <div class="chat-search">
                <form method="GET" action="{{ route('ops.chat.index') }}" role="search" data-no-loading>
                    <label class="search-box"><span class="sr-only">Find in Team Chat</span><x-icon name="search" class="icon" />
                        <input type="search" name="q" value="{{ $q }}" class="input" placeholder="Find text, an Order ID or a name" autocomplete="off"></label>
                </form>
                <button type="button" class="btn btn-primary btn-icon" data-modal-open="new-chat" title="New Chat"><x-icon name="plus" /><span class="sr-only">New Chat</span></button>
            </div>

            @if ($results !== null)
                <div class="chat-results">
                    <div class="chat-results-head"><span class="small muted">{{ $results->count() }} {{ str('message')->plural($results->count()) }} found{{ $results->count() === 50 ? ' (newest 50)' : '' }}</span><a href="{{ route('ops.chat.index') }}" class="small">Clear</a></div>
                    @forelse ($results as $hit)
                        <a href="{{ route('ops.chat.show', $hit->conversation).'#message-'.$hit->id }}" class="chat-item">
                            <span class="chat-item-main">
                                <span class="chat-item-top"><strong>{{ $hit->conversation->titleFor($me) }}</strong><time>{{ $hit->created_at->appDate() }}</time></span>
                                <span class="chat-item-snippet">{{ $hit->staff_user_id === $me->id ? 'You' : ($hit->author?->name ?? 'Former Staff Member') }}: {{ \App\Services\TeamChat::render($hit, $q, links: false) }}</span>
                            </span>
                        </a>
                    @empty
                        <p class="empty-note">No messages match “{{ $q }}”.</p>
                    @endforelse
                </div>
            @else
                <nav class="chat-items">
                    @forelse ($conversations as $conversation)
                        @php $last = $lastMessages[$conversation->id] ?? null; $unread = $conversation->unreadFor($me); @endphp
                        <a href="{{ route('ops.chat.show', $conversation) }}" data-chat-item="{{ $conversation->uuid }}" class="chat-item {{ $unread ? 'is-unread' : '' }}" @if ($open?->is($conversation)) aria-current="page" @endif>
                            @if ($conversation->isGroup())
                                <span class="avatar avatar-group" aria-hidden="true"><x-icon name="users" /></span>
                            @else
                                <span class="avatar" aria-hidden="true">{{ collect(explode(' ', $conversation->titleFor($me)))->map(fn ($w) => mb_substr($w, 0, 1))->take(2)->implode('') }}</span>
                            @endif
                            <span class="chat-item-main">
                                <span class="chat-item-top"><strong>{{ $conversation->titleFor($me) }}</strong>@if ($last)<time>{{ $last->created_at->isToday() ? $last->created_at->format('g:i A') : $last->created_at->appDate() }}</time>@endif</span>
                                <span class="chat-item-snippet" data-chat-snippet="{{ $conversation->uuid }}" data-group="{{ $conversation->isGroup() ? 1 : 0 }}">
                                    @if ($last){{ $last->staff_user_id === $me->id ? 'You: ' : ($conversation->isGroup() ? strtok((string) $last->author?->name, ' ').': ' : '') }}{{ $last->trashed() ? 'Message deleted.' : (trim((string) $last->body) !== '' ? \Illuminate\Support\Str::limit($last->body, 70) : 'Sent an attachment') }}@else<span class="muted">No messages yet</span>@endif
                                </span>
                            </span>
                            <span class="nav-count nav-count-alert" data-chat-item-count @if (! $unread) hidden @endif aria-label="{{ $unread }} unread">{{ $unread ?: '' }}</span>
                        </a>
                    @empty
                        <div class="empty"><x-icon name="chat" /><h3>No Conversations Yet</h3><p>Choose New Chat to message a colleague or start a group.</p></div>
                    @endforelse
                </nav>
            @endif
        </aside>

        <section class="card chat-main" aria-label="{{ $open ? $open->titleFor($me) : 'Conversation' }}">
            @if ($open)
                <header class="chat-head">
                    <a href="{{ route('ops.chat.index') }}" class="btn btn-ghost btn-icon only-mobile" aria-label="Back to conversations"><x-icon name="chevron-right" class="flip" /></a>
                    <div class="chat-head-text">
                        <h2>{{ $open->titleFor($me) }}</h2>
                        <span class="small muted">{{ $open->isGroup() ? $open->members->sortBy('name')->map(fn ($m) => $m->is($me) ? 'You' : $m->name)->implode(', ') : 'Direct message' }}</span>
                    </div>
                    @if ($open->isGroup())
                        <button type="button" class="btn btn-sm" data-modal-open="manage-group"><x-icon name="users" /> Manage Group</button>
                    @endif
                </header>
                @if ($thread)
                    <div class="chat-thread-bar" role="status"><x-icon name="chat" /><span>Thread: replies to {{ $thread->staff_user_id === $me->id ? 'your message' : strtok((string) $thread->author?->name, ' ')."'s message" }}</span><a href="{{ route('ops.chat.show', $open).'#message-'.$thread->id }}" class="small">Back to All Messages</a></div>
                @endif
                <div class="chat-messages" data-chat-messages data-uuid="{{ $open->uuid }}" data-thread-url="{{ route('ops.chat.show', [$open, 'thread' => '__ID__']) }}" @if ($thread) data-in-thread="1" @endif data-poll="{{ route('ops.chat.poll', array_filter([$open, 'thread' => $thread?->id])) }}" data-last-id="{{ $messages->last()?->id ?? 0 }}" aria-live="polite">
                    @if ($messages->isEmpty())<p class="empty-note" data-chat-empty>No messages yet. Say hello.</p>@endif
                    @include('ops.chat._messages', ['messages' => $messages, 'people' => $people, 'thread' => $thread, 'reads' => $reads])
                </div>
                <div class="chat-typing" data-chat-typing aria-live="polite" hidden><span class="chat-typing-dots" aria-hidden="true"><i></i><i></i><i></i></span><span data-chat-typing-text></span></div>
                <form method="POST" action="{{ route('ops.chat.send', array_filter([$open, 'thread' => $thread?->id])) }}" class="chat-compose" enctype="multipart/form-data" data-chat-form data-no-loading>
                    @csrf
                    <input type="hidden" name="reply_to" value="{{ $thread?->id }}" data-chat-reply-to data-thread="{{ $thread?->id }}">
                    <div class="chat-replying" data-chat-replying hidden><x-icon name="chat" /><span data-chat-replying-text></span><button type="button" class="btn btn-ghost btn-sm" data-chat-reply-cancel aria-label="Cancel the reply"><x-icon name="x" /></button></div>
                    <label class="sr-only" for="chat-body">Message</label>
                    <div class="chat-input-wrap">
                        <textarea id="chat-body" name="body" rows="3" class="input" data-typing="{{ route('ops.chat.typing', $open) }}" maxlength="5000" placeholder="{{ $thread ? 'Reply in this thread' : 'Write a message' }} (type @ to mention someone or a case)" data-chat-input data-mentions="{{ route('ops.chat.mentions', ['conversation' => $open->uuid]) }}" aria-describedby="chat-help" aria-autocomplete="list" aria-controls="chat-suggest"></textarea>
                        <ul class="chat-suggest" id="chat-suggest" role="listbox" data-chat-suggest hidden></ul>
                    </div>
                    <div class="chat-send">
                        <label class="btn btn-ghost btn-icon chat-attach" title="Attach files or images (or paste a screenshot)">
                            <x-icon name="upload" /><span class="sr-only">Attach files or images</span>
                            <input type="file" name="files[]" multiple class="sr-only" data-chat-files accept="{{ collect(\App\Http\Controllers\Ops\Chat\ChatController::FILE_TYPES)->map(fn ($t) => '.'.$t)->implode(',') }},image/*">
                        </label>
                        <button type="submit" class="btn btn-primary"><x-icon name="arrow-up" /> Send</button>
                    </div>
                    <ul class="chat-picked" data-chat-picked hidden></ul>
                    <p id="chat-help" class="xsmall muted chat-help">Enter sends; Shift+Enter starts a new line. Attach up to 5 files, or paste a screenshot or image.</p>
                </form>
            @else
                <div class="empty chat-empty"><x-icon name="chat" /><h3>Choose a Conversation</h3><p>Pick one on the left, or choose New Chat to start one.</p></div>
            @endif
        </section>
    </div>

    @if ($errors->hasAny(['type', 'person', 'name', 'members']) && ! $errors->has('body'))<span data-open-modal="new-chat" hidden></span>@endif
    {{-- New chat: one person or a group --}}
    <dialog class="modal" id="new-chat" aria-labelledby="new-chat-title">
        <form method="POST" action="{{ route('ops.chat.store') }}">
            @csrf
            <div class="modal-header"><h3 id="new-chat-title">New Chat</h3><button type="button" class="btn btn-ghost btn-icon" data-modal-close aria-label="Close"><x-icon name="x" /></button></div>
            <div class="modal-body stack">
                <fieldset class="mode-switch" data-mode-switch>
                    <legend class="label">Who Is It With?</legend>
                    <div class="option-grid">
                        <label class="option"><input type="radio" name="type" value="direct" @checked(old('type', 'direct') === 'direct')><span class="option-text"><span class="option-title">One Person</span><span class="option-sub">A private conversation.</span></span></label>
                        <label class="option"><input type="radio" name="type" value="group" @checked(old('type') === 'group')><span class="option-text"><span class="option-title">A Group</span><span class="option-sub">Several people, with a name.</span></span></label>
                    </div>
                </fieldset>
                <div data-mode-panel="direct">
                    <x-field name="person" label="Person" type="select" id="chat-person">
                        <option value="">Choose a colleague</option>
                        @foreach ($colleagues as $person)<option value="{{ $person->id }}" @selected((int) old('person') === $person->id)>{{ $person->name }}</option>@endforeach
                    </x-field>
                </div>
                <div data-mode-panel="group" hidden>
                    <x-field name="name" label="Group Name" id="chat-group-name" maxlength="80" hint="For example: Verifications Team" />
                    <fieldset class="chat-people">
                        <legend class="label">Members</legend>
                        @foreach ($colleagues as $person)
                            <label class="check"><input type="checkbox" name="members[]" value="{{ $person->id }}" @checked(in_array($person->id, (array) old('members', []), false))> {{ $person->name }}</label>
                        @endforeach
                        <p class="xsmall muted mb-0">You are added automatically.</p>
                    </fieldset>
                </div>
            </div>
            <div class="modal-footer"><button type="button" class="btn" data-modal-close>Cancel</button><button type="submit" class="btn btn-primary"><x-icon name="chat" /> Start Chat</button></div>
        </form>
    </dialog>

    @if ($open?->isGroup())
        <dialog class="modal" id="manage-group" aria-labelledby="manage-group-title">
            <form method="POST" action="{{ route('ops.chat.members', $open) }}">
                @csrf @method('PUT')
                <div class="modal-header"><h3 id="manage-group-title">Manage Group</h3><button type="button" class="btn btn-ghost btn-icon" data-modal-close aria-label="Close"><x-icon name="x" /></button></div>
                <div class="modal-body stack">
                    <x-field name="name" label="Group Name" id="manage-group-name" :value="$open->name" maxlength="80" required />
                    <div><span class="label">Members</span><p class="small mt-0">{{ $open->members->sortBy('name')->pluck('name')->implode(', ') }}</p></div>
                    @php $others = $colleagues->whereNotIn('id', $open->members->pluck('id')); @endphp
                    @if ($others->isNotEmpty())
                        <fieldset class="chat-people">
                            <legend class="label">Add People</legend>
                            @foreach ($others as $person)
                                <label class="check"><input type="checkbox" name="add[]" value="{{ $person->id }}"> {{ $person->name }}</label>
                            @endforeach
                        </fieldset>
                    @endif
                </div>
                <div class="modal-footer"><button type="button" class="btn" data-modal-close>Cancel</button><button type="submit" class="btn btn-primary"><x-icon name="check" /> Save</button></div>
            </form>
            <form method="POST" action="{{ route('ops.chat.leave', $open) }}" class="modal-body row-between chat-leave" data-confirm="Leave “{{ $open->name }}”? You will no longer see its messages.">
                @csrf
                <span class="small muted">Leave this group</span>
                <button type="submit" class="btn btn-sm btn-danger"><x-icon name="logout" /> Leave Group</button>
            </form>
        </dialog>
    @endif
</x-layouts.ops>
