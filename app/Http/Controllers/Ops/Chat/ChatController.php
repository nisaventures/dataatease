<?php

namespace App\Http\Controllers\Ops\Chat;

use App\Http\Controllers\Controller;
use App\Models\ChatConversation;
use App\Models\ChatMessage;
use App\Models\ChatReaction;
use App\Models\Document;
use App\Models\StaffUser;
use App\Services\TeamChat;
use App\Support\FilePreview;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Team Chat (round 22). Every query is limited to the conversations the signed-in
 * staff member belongs to: nobody, not even an Owner, can open someone else's chat.
 */
class ChatController extends Controller
{
    public const MAX_FILES = 5;

    public const FILE_TYPES = ['jpg', 'jpeg', 'png', 'gif', 'webp', 'heic', 'pdf', 'doc', 'docx', 'xls', 'xlsx', 'csv', 'txt'];

    private const WITH = ['author', 'orders', 'replyTo.author', 'attachments', 'reactions.staff'];

    public function __construct(private readonly TeamChat $chat) {}

    public function index(Request $request): View
    {
        return $this->page($request, null);
    }

    public function show(Request $request, string $conversation): View
    {
        $chat = $this->conversation($request, $conversation);
        $this->chat->markRead($chat, $request->user('staff'));

        return $this->page($request, $chat);
    }

    private function page(Request $request, ?ChatConversation $open): View
    {
        $me = $request->user('staff');
        $q = trim((string) $request->query('q'));
        $conversations = ChatConversation::for($me)->with(['members', 'participants.staff'])
            ->withMax('messages', 'id')
            ->orderByDesc('last_message_at')->orderByDesc('id')->get();
        $last = ChatMessage::whereIn('id', $conversations->pluck('messages_max_id')->filter())->with('author')->get()->keyBy('chat_conversation_id');
        // A thread: one message and the replies to it (round 24).
        $thread = $open && $request->integer('thread') ? $open->messages()->withTrashed()->whereNull('reply_to_id')->find($request->integer('thread')) : null;
        $messages = collect();
        if ($open) {
            $messages = $open->messages()->withTrashed()->with(self::WITH)->withCount('replies')
                ->when($thread, fn ($q) => $q->where(fn ($w) => $w->whereKey($thread->id)->orWhere('reply_to_id', $thread->id)))
                ->latest('id')->limit(200)->get()->reverse()->values();
        }

        return view('ops.chat.index', [
            'me' => $me,
            'conversations' => $conversations,
            'lastMessages' => $last,
            'open' => $open,
            'messages' => $messages,
            'thread' => $thread,
            'people' => $open ? $open->members->pluck('name')->all() : [],
            'reads' => $open ? $this->chat->readReceipts($open, $me) : [],
            'q' => $q,
            'results' => $q !== '' ? $this->chat->search($me, $q) : null,
            'colleagues' => StaffUser::where('is_active', true)->whereKeyNot($me->id)->orderBy('name')->get(['id', 'name']),
        ]);
    }

    /** New conversation: one person (direct) or a named group. */
    public function store(Request $request): RedirectResponse
    {
        $me = $request->user('staff');
        $data = $request->validate([
            'type' => ['required', Rule::in(['direct', 'group'])],
            'person' => ['required_if:type,direct', 'nullable', 'integer', Rule::exists('staff_users', 'id')->where('is_active', true)],
            'name' => ['required_if:type,group', 'nullable', 'string', 'max:80'],
            'members' => ['required_if:type,group', 'array'],
            'members.*' => ['integer', Rule::exists('staff_users', 'id')->where('is_active', true)],
        ], ['name.required_if' => 'Give the group a name.', 'members.required_if' => 'Choose at least one person for the group.', 'person.required_if' => 'Choose who to message.']);

        $conversation = $data['type'] === 'direct'
            ? $this->chat->direct($me, StaffUser::findOrFail($data['person']))
            : $this->chat->group($me, trim($data['name']), $data['members']);

        return to_route('ops.chat.show', $conversation);
    }

    public function send(Request $request, string $conversation): RedirectResponse|JsonResponse
    {
        $chat = $this->conversation($request, $conversation);
        $data = $request->validate([
            'body' => ['required_without:files', 'nullable', 'string', 'max:5000'],
            'reply_to' => ['nullable', 'integer'],
            'files' => ['array', 'max:'.self::MAX_FILES],
            'files.*' => ['file', 'max:10240', 'mimes:'.implode(',', self::FILE_TYPES)],
        ], [
            'body.required_without' => 'Write a message or attach a file.',
            'files.max' => 'Attach up to '.self::MAX_FILES.' files at a time.',
            'files.*.max' => 'Each file can be up to 10 MB.',
            'files.*.mimes' => 'Attach images, PDFs, Word or Excel files, or text files.',
        ]);
        $this->chat->typing($chat, $request->user('staff'), false);
        $message = $this->chat->send($chat, $request->user('staff'), (string) ($data['body'] ?? ''), $data['reply_to'] ?? null, $request->file('files', []));

        if ($request->expectsJson()) {
            return response()->json(['html' => $this->messagesHtml($request, $chat, collect([$message->load(self::WITH)->loadCount('replies')])), 'last_id' => $message->id]);
        }

        return redirect()->to(route('ops.chat.show', array_filter([$chat, 'thread' => $request->integer('thread') ?: null])).'#message-'.$message->id);
    }

    /** New messages since the last one on screen (the page asks every few seconds). */
    public function poll(Request $request, string $conversation): JsonResponse
    {
        $chat = $this->conversation($request, $conversation);
        $after = $request->integer('after');
        $thread = $request->integer('thread');
        $messages = $chat->messages()->with(self::WITH)->withCount('replies')->where('id', '>', $after)
            ->when($thread, fn ($q) => $q->where('reply_to_id', $thread))->orderBy('id')->limit(100)->get();
        if ($messages->isNotEmpty()) {
            $this->chat->markRead($chat, $request->user('staff'), $messages->last()->id);
        }

        // Reactions on recent messages, so others' reactions appear without reloading.
        $me = $request->user('staff');
        $recent = $chat->messages()->with(self::WITH)->withCount('replies')->where('id', '<=', $after)->latest('id')->limit(100)->get();
        $reactions = $recent->mapWithKeys(fn ($m) => [$m->id => view('ops.chat._reactions', ['message' => $m, 'me' => $me, 'open' => $chat])->render()]);
        // Edited messages, so everyone sees the new text (the page compares data-edited).
        $edits = $recent->whereNotNull('edited_at')->mapWithKeys(fn ($m) => [$m->id => ['at' => $m->edited_at->getTimestamp(), 'html' => $this->messagesHtml($request, $chat, collect([$m]))]]);

        return response()->json(['html' => $this->messagesHtml($request, $chat, $messages), 'last_id' => $messages->last()?->id ?? $after, 'reactions' => $reactions, 'edits' => $edits,
            'typing' => $this->chat->typingLabel($chat, $me), 'reads' => (object) $this->chat->readReceipts($chat->load('members'), $me)]);
    }

    /** The page says "I am typing" every few seconds while someone types, and "stopped" when the box is cleared. */
    public function typing(Request $request, string $conversation): JsonResponse
    {
        $chat = $this->conversation($request, $conversation);
        $this->chat->typing($chat, $request->user('staff'), ! $request->boolean('stopped'));

        return response()->json(['ok' => true]);
    }

    /** Add or remove a reaction (👍 ❓ ✅ ❌). */
    public function react(Request $request, string $conversation, int $message): RedirectResponse|JsonResponse
    {
        $chat = $this->conversation($request, $conversation);
        $item = $chat->messages()->findOrFail($message);
        $reaction = $request->validate(['reaction' => ['required', Rule::in(array_keys(ChatReaction::KINDS))]])['reaction'];
        $this->chat->toggleReaction($item, $request->user('staff'), $reaction);

        if ($request->expectsJson()) {
            return response()->json(['html' => view('ops.chat._reactions', ['message' => $item->load('reactions.staff'), 'me' => $request->user('staff'), 'open' => $chat])->render()]);
        }

        return redirect()->to(route('ops.chat.show', $chat).'#message-'.$item->id);
    }

    /** A file sent in the conversation: members only. Images open in the browser, other files download. */
    public function attachment(Request $request, string $conversation, string $document): StreamedResponse
    {
        $chat = $this->conversation($request, $conversation);
        $doc = Document::where('uuid', $document)->where('category', 'chat_attachment')->where('owner_type', 'chat_message')
            ->whereIn('owner_id', $chat->messages()->withTrashed()->select('id'))->firstOrFail();
        abort_if(ChatMessage::withTrashed()->find($doc->owner_id)?->trashed(), 404);
        $disk = Storage::disk($doc->disk);
        abort_unless($disk->exists($doc->path), 404);
        // Stray output from the host (a blank line, a notice) would corrupt the file, so clear it first.
        while (ob_get_level() > 0) {
            ob_end_clean();
        }

        return FilePreview::response($doc, ! $request->boolean('download'));
    }

    /** The author edits their own message (round 25). */
    public function update(Request $request, string $conversation, int $message): RedirectResponse|JsonResponse
    {
        $chat = $this->conversation($request, $conversation);
        $item = $chat->messages()->findOrFail($message);
        abort_unless($item->staff_user_id === $request->user('staff')->id, 403, 'You can edit only your own messages.');
        $required = $item->attachments()->exists() ? 'nullable' : 'required';
        $body = (string) $request->validate(['body' => [$required, 'string', 'max:5000']], ['body.required' => 'Write a message, or delete it instead.'])['body'];
        $this->chat->edit($item, $request->user('staff'), $body);

        if ($request->expectsJson()) {
            return response()->json(['html' => $this->messagesHtml($request, $chat, collect([$item->fresh(self::WITH)->loadCount('replies')]))]);
        }

        return redirect()->to(route('ops.chat.show', $chat).'#message-'.$item->id)->with('status', 'Message edited.');
    }

    public function destroy(Request $request, string $conversation, int $message): RedirectResponse
    {
        $chat = $this->conversation($request, $conversation);
        $item = $chat->messages()->findOrFail($message);
        abort_unless($item->staff_user_id === $request->user('staff')->id, 403, 'You can delete only your own messages.');
        $this->chat->delete($item, $request->user('staff'));

        return redirect()->to(route('ops.chat.show', $chat).'#message-'.$item->id)->with('status', 'Message deleted.');
    }

    public function members(Request $request, string $conversation): RedirectResponse
    {
        $chat = $this->conversation($request, $conversation);
        abort_unless($chat->isGroup(), 404);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:80'],
            'add' => ['array'],
            'add.*' => ['integer', Rule::exists('staff_users', 'id')->where('is_active', true)],
        ]);
        if ($data['name'] !== $chat->name) {
            $chat->update(['name' => trim($data['name'])]);
        }
        $this->chat->addMembers($chat, $request->user('staff'), $data['add'] ?? []);

        return to_route('ops.chat.show', $chat)->with('status', 'Group saved.');
    }

    public function leave(Request $request, string $conversation): RedirectResponse
    {
        $chat = $this->conversation($request, $conversation);
        abort_unless($chat->isGroup(), 404);
        $this->chat->leave($chat, $request->user('staff'));

        return to_route('ops.chat.index')->with('status', 'You left “'.$chat->name.'”.');
    }

    /** While typing "@": colleagues in this conversation first, then cases (cases need permission to see them). */
    public function mentions(Request $request): JsonResponse
    {
        $me = $request->user('staff');
        $q = mb_strtolower(trim((string) $request->query('q')));
        $people = collect();
        if ($uuid = (string) $request->query('conversation')) {
            $chat = ChatConversation::for($me)->where('uuid', $uuid)->first();
            $people = $chat ? $chat->members()->whereKeyNot($me->id)->orderBy('name')->get()
                ->filter(fn ($s) => $q === '' || str_contains(mb_strtolower($s->name), $q))
                ->map(fn ($s) => ['type' => 'person', 'name' => $s->name])->take(6)->values() : collect();
        }
        $cases = Gate::forUser($me)->allows('cases.view') && mb_strlen($q) >= 2
            ? $this->chat->mentionable($q)->map(fn ($o) => ['type' => 'case', 'reference' => $o->reference, 'name' => $o->applicant?->fullName()])
            : collect();

        return response()->json($people->concat($cases)->values());
    }

    public function unread(Request $request): JsonResponse
    {
        $by = $this->chat->unreadByConversation($request->user('staff'));

        return response()->json(['unread' => array_sum($by), 'conversations' => (object) $by]);
    }

    private function conversation(Request $request, string $uuid): ChatConversation
    {
        return ChatConversation::for($request->user('staff'))->where('uuid', $uuid)->with(['members', 'participants.staff'])->firstOrFail();
    }

    private function messagesHtml(Request $request, ChatConversation $chat, $messages): string
    {
        return view('ops.chat._messages', ['messages' => $messages, 'me' => $request->user('staff'), 'open' => $chat,
            'people' => $chat->members->pluck('name')->all(),
            'thread' => $request->integer('thread') ? $chat->messages()->withTrashed()->find($request->integer('thread')) : null])->render();
    }
}
