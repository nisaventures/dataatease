<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Support\Str;

/**
 * Secure, expiring link to the applicant form. Only a SHA-256 hash of the
 * token is stored; the token itself exists only in the email.
 */
class ApplicantInvitation extends Model
{
    use Auditable;

    protected $fillable = ['order_id', 'token_hash', 'token_encrypted', 'sent_to', 'expires_at', 'opened_at', 'revoked_at', 'reminders_sent', 'last_reminded_at', 'sent_by_type', 'sent_by_id'];

    protected array $auditExclude = ['token_hash', 'token_encrypted'];

    protected function casts(): array
    {
        return ['expires_at' => 'datetime', 'opened_at' => 'datetime', 'revoked_at' => 'datetime', 'last_reminded_at' => 'datetime', 'token_encrypted' => 'encrypted'];
    }

    /** Create a new link (revoking older ones) and return [invitation, plain token]. */
    public static function issue(Order $order, ?Model $sentBy = null): array
    {
        $order->invitations()->whereNull('revoked_at')->update(['revoked_at' => now()]);

        $token = Str::random(48);
        $invitation = $order->invitations()->create([
            'token_hash' => hash('sha256', $token),
            'token_encrypted' => $token, // encrypted at rest; lets reminders resend the same link
            'sent_to' => $order->applicant->email,
            'expires_at' => now()->addDays(config('screening.invitation_days')),
            'sent_by_type' => $sentBy?->getMorphClass(),
            'sent_by_id' => $sentBy?->getKey(),
        ]);

        return [$invitation, $token];
    }

    public static function findByToken(string $token): ?self
    {
        return strlen($token) === 48 ? static::where('token_hash', hash('sha256', $token))->first() : null;
    }

    public function isUsable(): bool
    {
        return ! $this->revoked_at && $this->expires_at->isFuture() && $this->order?->isAwaitingForm();
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    public function sentBy(): MorphTo
    {
        return $this->morphTo();
    }

    public function auditCompanyId(): ?int
    {
        return $this->order?->company_id;
    }
}
