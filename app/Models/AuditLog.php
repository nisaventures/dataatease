<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use LogicException;

/**
 * Append-only audit entry. Rows cannot be updated or deleted through the
 * application.
 */
class AuditLog extends Model
{
    public const UPDATED_AT = null;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'old_values' => 'array',
            'new_values' => 'array',
            'created_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('Audit log entries are immutable.'));
        static::deleting(fn () => throw new LogicException('Audit log entries are immutable.'));
    }

    /**
     * Who really acted, as [actor_type, actor_name]. Before round 20, an action taken in
     * the Client Portal by a browser that was also signed in to the Operations Console
     * was recorded under the staff member. Such rows (a portal address, a staff actor,
     * not "signed in as" a client) are read as the client user who last signed in from
     * the same browser before it. The row itself is never changed (audit rows are immutable).
     *
     * @return array{0: ?string, 1: ?string}
     */
    public function realActor(): array
    {
        $path = (string) parse_url((string) $this->url, PHP_URL_PATH);
        if ($this->actor_type !== 'staff' || ! preg_match('#/portal(/|$)#', $path) || str_contains((string) $this->actor_name, '(signed in as')) {
            return [$this->actor_type, $this->actor_name];
        }
        $client = self::where('event', 'login')->where('actor_type', 'client')
            ->where('ip_address', $this->ip_address)->where('user_agent', $this->user_agent)
            ->where('created_at', '<=', $this->created_at)->latest('id')->value('actor_name');

        return ['client', $client];
    }

    public function auditable(): MorphTo
    {
        return $this->morphTo();
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class)->withTrashed();
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class)->withTrashed();
    }

    public function applicant(): BelongsTo
    {
        return $this->belongsTo(Applicant::class)->withTrashed();
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class)->withTrashed();
    }

    public function scopeForSubject(Builder $query, Model $model): Builder
    {
        return $query->where('auditable_type', $model->getMorphClass())
            ->where('auditable_id', $model->getKey());
    }
}
