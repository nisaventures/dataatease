<?php

namespace App\Services;

use App\Models\ChatConversation;
use App\Models\ChatMessage;
use App\Models\Document;
use App\Models\Order;
use App\Models\StaffUser;
use App\Support\Audit;
use App\Support\ImageCompressor;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\HtmlString;

/**
 * Team Chat (round 22): one-to-one and group conversations between staff.
 * A message mentioning "@DAE-A-3" links that case (chat_message_orders), so it
 * opens from the message and is found by the case's Order ID or applicant name.
 */
class TeamChat
{
    public const MENTION = '/@(DAE-[A-Z0-9]+-\d+)/i';

    /** The one direct conversation between two people (created the first time). */
    public function direct(StaffUser $me, StaffUser $other): ChatConversation
    {
        $existing = ChatConversation::where('type', 'direct')->for($me)
            ->whereHas('participants', fn ($p) => $p->where('staff_user_id', $other->id))->first();
        if ($existing) {
            return $existing;
        }

        return DB::transaction(function () use ($me, $other) {
            $conversation = ChatConversation::create(['type' => 'direct', 'created_by' => $me->id]);
            foreach (array_unique([$me->id, $other->id]) as $id) {
                $conversation->participants()->create(['staff_user_id' => $id]);
            }
            Audit::event('chat_started', $conversation, ['with' => $other->name], actor: $me);

            return $conversation;
        });
    }

    /** @param  array<int, int>  $memberIds */
    public function group(StaffUser $me, string $name, array $memberIds): ChatConversation
    {
        return DB::transaction(function () use ($me, $name, $memberIds) {
            $conversation = ChatConversation::create(['type' => 'group', 'name' => $name, 'created_by' => $me->id]);
            $ids = collect($memberIds)->push($me->id)->unique();
            foreach ($ids as $id) {
                $conversation->participants()->create(['staff_user_id' => $id]);
            }
            Audit::event('chat_group_created', $conversation, ['name' => $name, 'members' => StaffUser::whereIn('id', $ids)->orderBy('name')->pluck('name')->all()], actor: $me);

            return $conversation;
        });
    }

    /** @param  array<int, int>  $add */
    public function addMembers(ChatConversation $conversation, StaffUser $me, array $add): void
    {
        $names = [];
        foreach (StaffUser::whereIn('id', $add)->where('is_active', true)->get() as $staff) {
            $conversation->participants()->updateOrCreate(['staff_user_id' => $staff->id], ['left_at' => null]);
            $names[] = $staff->name;
        }
        if ($names) {
            Audit::event('chat_members_added', $conversation, ['members' => $names], actor: $me);
        }
    }

    public function leave(ChatConversation $conversation, StaffUser $me): void
    {
        $conversation->participants()->where('staff_user_id', $me->id)->update(['left_at' => now()]);
        Audit::event('chat_left', $conversation, ['member' => $me->name], actor: $me);
    }

    /** @param  list<UploadedFile>  $files  attachments; images are compressed (ImageCompressor) */
    public function send(ChatConversation $conversation, StaffUser $me, string $body, ?int $replyTo = null, array $files = []): ChatMessage
    {
        // A reply must answer a message in the same conversation; a reply to a reply joins the same thread.
        $parent = $replyTo ? $conversation->messages()->withTrashed()->find($replyTo) : null;
        $threadId = $parent ? ($parent->reply_to_id ?: $parent->id) : null;

        $message = DB::transaction(function () use ($conversation, $me, $body, $threadId, $files) {
            $message = $conversation->messages()->create(['staff_user_id' => $me->id, 'body' => trim($body), 'reply_to_id' => $threadId]);
            foreach ($files as $file) {
                [$contents, $name, $mime] = ImageCompressor::prepare($file);
                Document::storeContents($message, $contents, $name, $mime, 'chat_attachment', $me);
            }
            preg_match_all(self::MENTION, $body, $m);
            if ($m[1]) {
                $message->orders()->sync(Order::whereIn('reference', array_map('strtoupper', $m[1]))->pluck('id'));
            }
            $conversation->forceFill(['last_message_at' => $message->created_at])->save();
            $this->markRead($conversation, $me, $message->id);

            return $message;
        });

        $mentioned = $this->mentionedPeople($conversation, $body)->reject(fn ($s) => $s->id === $me->id);
        if ($mentioned->isNotEmpty()) {
            app(Notifier::class)->chatMention($conversation, $message, $me, $mentioned);
        }

        return $message;
    }

    /**
     * Colleagues named in a message with "@Full Name" (round 24). Only current members of the
     * conversation count, so a mention never reveals the message to anyone outside it.
     *
     * @return Collection<int, StaffUser>
     */
    public function mentionedPeople(ChatConversation $conversation, string $body): Collection
    {
        return $conversation->members()->get()->filter(fn (StaffUser $s) => preg_match('/@'.preg_quote($s->name, '/').'(?![\p{L}\p{N}])/iu', $body))->values();
    }

    /** Add or remove one of the person's reactions on a message. */
    public function toggleReaction(ChatMessage $message, StaffUser $me, string $reaction): void
    {
        $existing = $message->reactions()->where('staff_user_id', $me->id)->where('reaction', $reaction)->first();
        $existing ? $existing->delete() : $message->reactions()->create(['staff_user_id' => $me->id, 'reaction' => $reaction]);
    }

    /** The author changes the text of a message; it then shows "Edited". Case mentions follow the new text. */
    public function edit(ChatMessage $message, StaffUser $me, string $body): ChatMessage
    {
        $body = trim($body);
        if ($body === trim((string) $message->body)) {
            return $message;
        }
        DB::transaction(function () use ($message, $me, $body) {
            $message->update(['body' => $body, 'edited_at' => now()]);
            preg_match_all(self::MENTION, $body, $m);
            $message->orders()->sync($m[1] ? Order::whereIn('reference', array_map('strtoupper', $m[1]))->pluck('id') : []);
            Audit::event('chat_message_edited', $message->conversation, ['message' => $message->id], actor: $me);
        });

        return $message;
    }

    public function delete(ChatMessage $message, StaffUser $me): void
    {
        $message->delete();
        Audit::event('chat_message_deleted', $message->conversation, ['message' => $message->id], actor: $me);
    }

    public function markRead(ChatConversation $conversation, StaffUser $me, ?int $upTo = null): void
    {
        $upTo ??= (int) $conversation->messages()->withTrashed()->max('id');
        $conversation->participants()->where('staff_user_id', $me->id)
            ->where(fn ($q) => $q->whereNull('last_read_message_id')->orWhere('last_read_message_id', '<', $upTo))
            ->update(['last_read_message_id' => $upTo]);
    }

    /**
     * Read receipts for my messages (round 26): under my latest message each colleague has read,
     * "Read by Megha", "Read by Megha and Raj" or, in a group, "Read by everyone".
     *
     * @return array<int, string> message id => label
     */
    public function readReceipts(ChatConversation $conversation, StaffUser $me): array
    {
        $others = $conversation->members->reject(fn ($m) => $m->is($me));
        $mine = $conversation->messages()->where('staff_user_id', $me->id)->orderBy('id')->pluck('id');
        if ($others->isEmpty() || $mine->isEmpty()) {
            return [];
        }
        $readers = [];
        foreach ($others as $person) {
            $upTo = (int) $person->pivot->last_read_message_id;
            $seen = $mine->filter(fn ($id) => $id <= $upTo)->last();
            if ($seen) {
                $readers[$seen][] = strtok((string) $person->name, ' ');
            }
        }
        krsort($readers);
        $labels = [];
        foreach ($readers as $id => $names) {
            // A colleague who read a later message has also read the earlier ones: show each name once, at the latest.
            $labels[$id] = 'Read by '.($others->count() > 1 && count($names) === $others->count() ? 'everyone' : self::listNames($names));
        }

        return $labels;
    }

    /** Someone is typing: remembered for a few seconds (no database table needed). */
    public function typing(ChatConversation $conversation, StaffUser $me, bool $typing = true): void
    {
        $key = 'chat-typing:'.$conversation->id;
        $list = array_filter((array) Cache::get($key, []), fn ($until) => $until > time());
        if ($typing) {
            $list[$me->id] = time() + 6;
        } else {
            unset($list[$me->id]);
        }
        $list ? Cache::put($key, $list, 30) : Cache::forget($key);
    }

    /** "Megha is typing…", "Megha and Raj are typing…" or null. */
    public function typingLabel(ChatConversation $conversation, StaffUser $me): ?string
    {
        $ids = array_keys(array_filter((array) Cache::get('chat-typing:'.$conversation->id, []), fn ($until) => $until > time()));
        $names = $conversation->members->whereIn('id', $ids)->reject(fn ($m) => $m->is($me))
            ->map(fn ($m) => strtok((string) $m->name, ' '))->values()->all();
        if (! $names) {
            return null;
        }

        return (count($names) > 3 ? 'Several people' : self::listNames($names)).(count($names) === 1 ? ' is typing…' : ' are typing…');
    }

    /** "Megha", "Megha and Raj", "Megha, Raj and Ana". */
    private static function listNames(array $names): string
    {
        $last = array_pop($names);

        return $names ? implode(', ', $names).' and '.$last : (string) $last;
    }

    /**
     * Unread messages from others per conversation (uuid => count), for the live sidebar badge
     * and conversation list.
     *
     * @return array<string, int>
     */
    public function unreadByConversation(StaffUser $me): array
    {
        return DB::table('chat_messages as m')
            ->join('chat_participants as p', fn ($j) => $j->on('p.chat_conversation_id', '=', 'm.chat_conversation_id')->where('p.staff_user_id', $me->id)->whereNull('p.left_at'))
            ->join('chat_conversations as c', 'c.id', '=', 'm.chat_conversation_id')
            ->whereNull('m.deleted_at')->where('m.staff_user_id', '!=', $me->id)
            ->whereRaw('m.id > COALESCE(p.last_read_message_id, 0)')
            ->groupBy('c.uuid')->selectRaw('c.uuid, COUNT(*) as n')->pluck('n', 'uuid')->map(fn ($n) => (int) $n)->all();
    }

    /** Messages from others not yet read, over all of this person's conversations. */
    public function unreadTotal(StaffUser $me): int
    {
        return (int) DB::table('chat_messages as m')
            ->join('chat_participants as p', fn ($j) => $j->on('p.chat_conversation_id', '=', 'm.chat_conversation_id')->where('p.staff_user_id', $me->id)->whereNull('p.left_at'))
            ->whereNull('m.deleted_at')->where('m.staff_user_id', '!=', $me->id)
            ->whereRaw('m.id > COALESCE(p.last_read_message_id, 0)')
            ->count();
    }

    /**
     * Find text in this person's conversations: the message text, or a case it
     * mentions (Order ID, applicant name). Newest first.
     *
     * @return Collection<int, ChatMessage>
     */
    public function search(StaffUser $me, string $q): Collection
    {
        $q = trim($q);
        if (mb_strlen($q) < 2) {
            return collect();
        }
        $like = '%'.str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $q).'%';

        return ChatMessage::query()
            ->whereHas('conversation', fn ($c) => $c->for($me))
            ->where(fn ($w) => $w->where('body', 'like', $like)
                ->orWhereHas('orders', fn ($o) => $o->where('reference', 'like', $like)
                    ->orWhereHas('applicant', fn ($a) => $a->where('first_name', 'like', $like)->orWhere('last_name', 'like', $like)
                        ->orWhereRaw(self::fullName().' LIKE ?', [$like]))))
            ->with(['conversation.members', 'conversation.participants.staff', 'author', 'orders'])
            ->latest('id')->limit(50)->get();
    }

    /** Cases to mention: by Order ID or applicant name. */
    public function mentionable(string $q): Collection
    {
        $like = '%'.str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], trim($q)).'%';

        return Order::with('applicant')
            ->where(fn ($w) => $w->where('reference', 'like', $like)
                ->orWhereHas('applicant', fn ($a) => $a->where('first_name', 'like', $like)->orWhere('last_name', 'like', $like)
                    ->orWhereRaw(self::fullName().' LIKE ?', [$like])))
            ->latest('id')->limit(8)->get();
    }

    /** "First Last" in SQL, for MariaDB/MySQL and SQLite (tests). */
    private static function fullName(): string
    {
        return DB::connection()->getDriverName() === 'sqlite' ? "first_name || ' ' || last_name" : "CONCAT(first_name, ' ', last_name)";
    }

    /** Message text, escaped, with line breaks, mentioned cases as links and the search words marked. */
    /** @param  list<string>  $people  Names of the conversation's members, shown as @mentions. */
    public static function render(ChatMessage $message, ?string $highlight = null, bool $links = true, array $people = []): HtmlString
    {
        $html = e($message->body);
        // Longest names first, so "@Ana Maria Lopez" is not cut short by "@Ana Maria".
        usort($people, fn ($a, $b) => mb_strlen($b) <=> mb_strlen($a));
        foreach ($people as $name) {
            $html = preg_replace('/@('.preg_quote(e($name), '/').')(?![\p{L}\p{N}])/iu', '<span class="chat-mention-person">@$1</span>', $html);
        }
        $orders = $links ? ($message->relationLoaded('orders') ? $message->orders : $message->orders()->get()) : collect();
        foreach ($orders as $order) {
            $html = preg_replace('/@('.preg_quote($order->reference, '/').')\b/i',
                '<a class="chat-mention" href="'.e(route('ops.cases.show', $order)).'">@$1</a>', $html);
        }
        if ($highlight !== null && mb_strlen(trim($highlight)) >= 2) {
            // Mark the words in the text only, never inside a link's markup.
            $word = '/('.preg_quote(e(trim($highlight)), '/').')/iu';
            $html = preg_replace_callback('/(<[^>]+>)|([^<]+)/u', fn ($p) => $p[1] !== '' ? $p[1] : preg_replace($word, '<mark>$1</mark>', $p[2]), $html);
        }

        return new HtmlString(nl2br($html, false));
    }
}
