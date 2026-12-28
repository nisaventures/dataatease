<?php

namespace App\Http\Controllers\Ops\Chat;

use App\Http\Controllers\Controller;
use App\Models\ChatConversation;
use App\Models\ChatMessage;
use App\Models\StaffUser;
use App\Services\TeamChat;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Team Chat (round 22). Every query is limited to the conversations the signed-in
 * staff member belongs to: nobody, not even an Owner, can open someone else's chat.
 */
class ChatController extends Controller
{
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

        return view('ops.chat.index', [
            'me' => $me,
            'conversations' => $conversations,
            'lastMessages' => $last,
            'open' => $open,
            'messages' => $open ? $open->messages()->withTrashed()->with(['author', 'orders'])->latest('id')->limit(200)->get()->reverse()->values() : collect(),
            'q' => $q,
            'results' => $q !== '' ? $this->chat->search($me, $q) : null,
            'people' => StaffUser::where('is_active', true)->whereKeyNot($me->id)->orderBy('name')->get(['id', 'name']),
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
        $body = $request->validate(['body' => ['required', 'string', 'max:5000']], ['body.required' => 'Write a message first.'])['body'];
        $message = $this->chat->send($chat, $request->user('staff'), $body);

        if ($request->expectsJson()) {
            return response()->json(['html' => $this->messagesHtml($request, collect([$message->load(['author', 'orders'])])), 'last_id' => $message->id]);
        }

        return redirect()->to(route('ops.chat.show', $chat).'#message-'.$message->id);
    }

    /** New messages since the last one on screen (the page asks every few seconds). */
    public function poll(Request $request, string $conversation): JsonResponse
    {
        $chat = $this->conversation($request, $conversation);
        $after = $request->integer('after');
        $messages = $chat->messages()->with(['author', 'orders'])->where('id', '>', $after)->orderBy('id')->limit(100)->get();
        if ($messages->isNotEmpty()) {
            $this->chat->markRead($chat, $request->user('staff'), $messages->last()->id);
        }

        return response()->json(['html' => $this->messagesHtml($request, $messages), 'last_id' => $messages->last()?->id ?? $after]);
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

    /** Cases to mention while typing "@" (needs permission to see cases). */
    public function mentions(Request $request): JsonResponse
    {
        if (! Gate::forUser($request->user('staff'))->allows('cases.view')) {
            return response()->json([]);
        }

        return response()->json($this->chat->mentionable((string) $request->query('q'))->map(fn ($o) => [
            'reference' => $o->reference, 'name' => $o->applicant?->fullName(),
        ])->values());
    }

    public function unread(Request $request): JsonResponse
    {
        return response()->json(['unread' => $this->chat->unreadTotal($request->user('staff'))]);
    }

    private function conversation(Request $request, string $uuid): ChatConversation
    {
        return ChatConversation::for($request->user('staff'))->where('uuid', $uuid)->with(['members', 'participants.staff'])->firstOrFail();
    }

    private function messagesHtml(Request $request, $messages): string
    {
        return view('ops.chat._messages', ['messages' => $messages, 'me' => $request->user('staff')])->render();
    }
}
