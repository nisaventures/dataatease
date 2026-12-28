<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

/**
 * A Team Chat conversation: "direct" (two people) or "group" (named, any number).
 * Only current participants can read it. Message text is not copied into the audit
 * history; creating a conversation and changing its members are recorded there.
 */
class ChatConversation extends Model
{
    protected $fillable = ['uuid', 'type', 'name', 'created_by', 'last_message_at'];

    protected function casts(): array
    {
        return ['last_message_at' => 'datetime'];
    }

    protected static function booted(): void
    {
        static::creating(fn (ChatConversation $c) => $c->uuid ??= (string) Str::uuid());
    }

    public function getRouteKeyName(): string
    {
        return 'uuid';
    }

    public function participants(): HasMany
    {
        return $this->hasMany(ChatParticipant::class);
    }

    /** Current members (people who left a group are kept for history but excluded). */
    public function members(): BelongsToMany
    {
        return $this->belongsToMany(StaffUser::class, 'chat_participants')->wherePivotNull('left_at')->withPivot('last_read_message_id')->withTimestamps();
    }

    public function messages(): HasMany
    {
        return $this->hasMany(ChatMessage::class);
    }

    public function scopeFor(Builder $query, StaffUser $user): Builder
    {
        return $query->whereHas('participants', fn ($p) => $p->where('staff_user_id', $user->id)->whereNull('left_at'));
    }

    public function isGroup(): bool
    {
        return $this->type === 'group';
    }

    /** "Megha Shah" for a direct chat (the other person), the group name otherwise. */
    public function titleFor(StaffUser $user): string
    {
        if ($this->isGroup()) {
            return $this->name ?: 'Group Chat';
        }
        $other = $this->members->firstWhere('id', '!=', $user->id) ?? $this->participants->firstWhere('staff_user_id', '!=', $user->id)?->staff;

        return $other?->name ?? 'Former Staff Member';
    }

    public function unreadFor(StaffUser $user): int
    {
        $last = (int) $this->participants->firstWhere('staff_user_id', $user->id)?->last_read_message_id;

        return $this->messages()->where('id', '>', $last)->where('staff_user_id', '!=', $user->id)->count();
    }
}
