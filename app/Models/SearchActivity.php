<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Staff attribution per search (Super Admin only, never shown to clients). Append-only. */
class SearchActivity extends Model
{
    public const UPDATED_AT = null;

    protected $table = 'search_activity';

    protected $fillable = ['order_search_id', 'staff_user_id', 'action', 'note'];

    public const LABELS = [
        'started' => 'Started', 'saved_ongoing' => 'Saved, kept ongoing', 'completed' => 'Completed',
        'edited' => 'Edited findings', 'deleted' => 'Deleted findings', 'reopened' => 'Reopened',
        'uploaded_pdf' => 'Uploaded PDF', 'removed_pdf' => 'Removed uploaded PDF', 'assigned' => 'Assigned',
        'attempt' => 'Logged contact attempt', 'fee' => 'Third-party fee', 'added' => 'Search added', 'removed' => 'Search removed',
    ];

    protected function casts(): array
    {
        return ['created_at' => 'datetime'];
    }

    public function staff(): BelongsTo
    {
        return $this->belongsTo(StaffUser::class, 'staff_user_id')->withTrashed();
    }

    public function label(): string
    {
        return self::LABELS[$this->action] ?? ucfirst(str_replace('_', ' ', $this->action));
    }
}
