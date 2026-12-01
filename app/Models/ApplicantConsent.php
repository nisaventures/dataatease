<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use LogicException;

/** An accepted or signed consent, tied to the exact consent version shown. Immutable. */
class ApplicantConsent extends Model
{
    use Auditable;

    public $timestamps = false;

    protected $fillable = [
        'order_id', 'page_key', 'consent_document_version_id', 'text_sha256', 'typed_name', 'copy_requested',
        'signature_document_id', 'on_behalf_by_type', 'on_behalf_by_id', 'signed_at', 'ip_address', 'user_agent',
    ];

    protected function casts(): array
    {
        return ['signed_at' => 'datetime', 'copy_requested' => 'boolean'];
    }

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('Signed consents cannot be changed.'));
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    public function version(): BelongsTo
    {
        return $this->belongsTo(ConsentDocumentVersion::class, 'consent_document_version_id');
    }

    public function onBehalfBy(): MorphTo
    {
        return $this->morphTo();
    }

    public function auditCompanyId(): ?int
    {
        return $this->order?->company_id;
    }
}
