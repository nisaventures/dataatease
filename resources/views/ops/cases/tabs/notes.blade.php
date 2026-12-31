<div class="grid grid-2">
    <section class="card">
        <div class="card-header"><h3>Internal Notes</h3><span class="small muted">Never visible to the client</span></div>
        <div class="card-body">
            <ul class="messages">
                @forelse ($order->notes as $note)
                    @php $mine = $note->staff_user_id === auth('staff')->id(); $bag = $errors->getBag('note'.$note->id); @endphp
                    <li class="message from-us" id="note-{{ $note->id }}">
                        <div class="message-meta note-meta">
                            <span><strong>{{ $note->staff?->name ?? 'Staff' }}</strong> · {{ $note->created_at->appDateTime() }}@if ($note->edited_at) · <span class="chat-edited" title="Edited {{ $note->edited_at->appDateTime() }}">Edited</span>@endif</span>
                            @if ($mine)<button type="button" class="btn btn-ghost btn-sm note-edit-btn" data-note-edit="note-edit-{{ $note->id }}" @if ($bag->any()) hidden @endif><x-icon name="pencil" /> Edit</button>@endif
                        </div>
                        <div class="message-body" @if ($mine && $bag->any()) hidden @endif>{{ $note->body }}</div>
                        @if ($mine)
                            <form method="POST" action="{{ route('ops.cases.notes.update', [$order, $note->id]) }}" class="note-edit" id="note-edit-{{ $note->id }}" @unless ($bag->any()) hidden @endunless>
                                @csrf @method('PUT')
                                <label class="sr-only" for="note-edit-body-{{ $note->id }}">Edit your note</label>
                                <textarea id="note-edit-body-{{ $note->id }}" name="body" rows="3" class="input" maxlength="5000" required>{{ $bag->any() ? old('body') : $note->body }}</textarea>
                                @if ($bag->has('body'))<p class="field-error">{{ $bag->first('body') }}</p>@endif
                                <div class="note-edit-actions">
                                    <button type="button" class="btn btn-ghost btn-sm" data-note-edit-cancel>Cancel</button>
                                    <button type="submit" class="btn btn-primary btn-sm"><x-icon name="check" /> Save</button>
                                </div>
                            </form>
                        @endif
                    </li>
                @empty
                    <li class="small muted">No notes yet.</li>
                @endforelse
            </ul>
            @can('cases.manage')
                <form method="POST" action="{{ route('ops.cases.notes', $order) }}" class="mt-2">@csrf
                    <x-field name="body" label="New Note" type="textarea" rows="3" id="note-body" required />
                    <div class="text-right"><button type="submit" class="btn btn-sm">Add Note</button></div>
                </form>
            @endcan
        </div>
    </section>
    @php $messagesOn = \App\Support\Features::clientMessages(); @endphp
    @if ($messagesOn || $order->messages->isNotEmpty())
    <section class="card">
        <div class="card-header"><h3>Messages with the Client</h3><span class="small muted">The client sees you as “Data At Ease”</span></div>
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
                    <x-field name="body" label="Reply to the Client" type="textarea" rows="3" id="message-body" required />
                    <div class="text-right"><button type="submit" class="btn btn-sm btn-primary"><x-icon name="mail" /> Send</button></div>
                </form>
                @endif
            @endcan
        </div>
    </section>
    @endif
</div>
