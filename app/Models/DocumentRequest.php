<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

/**
 * A secure link emailed to the candidate to upload documents (round 24). Only the token's
 * SHA-256 is stored. The candidate's notes are encrypted and never copied into the audit history.
 */
class DocumentRequest extends Model
{
    use Auditable;

    public const DAYS_VALID = 14;

    protected $fillable = ['uuid', 'order_id', 'token_hash', 'sent_to', 'requested_by', 'expires_at', 'opened_at', 'submitted_at', 'files_count', 'notes'];

    protected array $auditExclude = ['token_hash', 'notes'];

    protected function casts(): array
    {
        return ['expires_at' => 'datetime', 'opened_at' => 'datetime', 'submitted_at' => 'datetime', 'notes' => 'encrypted:array', 'files_count' => 'integer'];
    }

    protected static function booted(): void
    {
        static::creating(fn (DocumentRequest $r) => $r->uuid ??= (string) Str::uuid());
    }

    /** A new request; returns [request, plain token]. The token itself is never stored. */
    public static function issue(Order $order, string $to, StaffUser $by): array
    {
        $token = Str::random(48);
        $request = self::create([
            'order_id' => $order->id, 'token_hash' => hash('sha256', $token), 'sent_to' => mb_strtolower($to),
            'requested_by' => $by->id, 'expires_at' => now()->addDays(self::DAYS_VALID)->endOfDay(),
        ]);

        return [$request, $token];
    }

    public static function findByToken(string $token): ?self
    {
        return strlen($token) === 48 ? self::where('token_hash', hash('sha256', $token))->first() : null;
    }

    public function isOpen(): bool
    {
        // Round 25: one send per link; once the candidate sends files or a message, the link closes.
        return $this->submitted_at === null && $this->expires_at->isFuture() && $this->order && ! in_array($this->order->status, ['cancelled'], true);
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    public function requester(): BelongsTo
    {
        return $this->belongsTo(StaffUser::class, 'requested_by')->withTrashed();
    }

    public function status(): string
    {
        return match (true) {
            $this->files_count > 0 => $this->files_count.' '.Str::plural('file', $this->files_count).' received'.(! empty($this->notes) ? ' with a message' : ''),
            $this->submitted_at !== null => 'Message received',
            $this->expires_at->isPast() => 'Expired',
            $this->opened_at !== null => 'Opened, nothing sent yet',
            default => 'Sent',
        };
    }
}
