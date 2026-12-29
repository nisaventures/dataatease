<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ChatReaction extends Model
{
    public const UPDATED_AT = null;

    /** The reactions offered, in this order: key => [emoji, name]. */
    public const KINDS = ['thumbs_up' => ['👍', 'Thumbs up'], 'question' => ['❓', 'Question'], 'check' => ['✅', 'Done'], 'cross' => ['❌', 'No']];

    protected $fillable = ['chat_message_id', 'staff_user_id', 'reaction'];

    public function staff(): BelongsTo
    {
        return $this->belongsTo(StaffUser::class, 'staff_user_id')->withTrashed();
    }
}
