<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class ChatMessage extends Model
{
    use SoftDeletes;

    protected $fillable = ['chat_conversation_id', 'staff_user_id', 'body'];

    public function conversation(): BelongsTo
    {
        return $this->belongsTo(ChatConversation::class, 'chat_conversation_id');
    }

    public function author(): BelongsTo
    {
        return $this->belongsTo(StaffUser::class, 'staff_user_id')->withTrashed();
    }

    /** Cases mentioned with @Order ID. */
    public function orders(): BelongsToMany
    {
        return $this->belongsToMany(Order::class, 'chat_message_orders');
    }
}
