<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class ChatMessage extends Model
{
    use SoftDeletes;

    protected $fillable = ['chat_conversation_id', 'staff_user_id', 'reply_to_id', 'body', 'edited_at'];

    protected function casts(): array
    {
        return ['edited_at' => 'datetime'];
    }

    public function conversation(): BelongsTo
    {
        return $this->belongsTo(ChatConversation::class, 'chat_conversation_id');
    }

    public function author(): BelongsTo
    {
        return $this->belongsTo(StaffUser::class, 'staff_user_id')->withTrashed();
    }

    /** The message this one answers (a thread). */
    public function replyTo(): BelongsTo
    {
        return $this->belongsTo(self::class, 'reply_to_id')->withTrashed();
    }

    public function replies(): HasMany
    {
        return $this->hasMany(self::class, 'reply_to_id');
    }

    /** Files sent with the message (round 25): documents owned by the message. */
    public function attachments(): MorphMany
    {
        return $this->morphMany(Document::class, 'owner')->orderBy('id');
    }

    public function reactions(): HasMany
    {
        return $this->hasMany(ChatReaction::class)->orderBy('id');
    }

    /** Cases mentioned with @Order ID. */
    public function orders(): BelongsToMany
    {
        return $this->belongsToMany(Order::class, 'chat_message_orders');
    }
}
