<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use App\Support\Money;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphOne;
use Illuminate\Database\Eloquent\SoftDeletes;
use LogicException;

/**
 * An invoice or credit memo. Drafts are editable; once issued the lines and
 * amounts are locked (BL-13): corrections go on a credit memo or the next invoice.
 */
class Invoice extends Model
{
    use Auditable, SoftDeletes;

    public const STATUSES = ['draft' => 'Draft', 'issued' => 'Issued', 'partially_paid' => 'Partially Paid', 'paid' => 'Paid', 'void' => 'Void'];

    protected $fillable = ['number', 'type', 'company_id', 'credit_for_invoice_id', 'status', 'period_start', 'period_end', 'issue_date', 'due_date',
        'currency', 'subtotal', 'tax_rate', 'tax', 'total', 'amount_paid', 'notes', 'created_by', 'issued_by', 'issued_at', 'overdue_notified_at'];

    protected function casts(): array
    {
        return ['period_start' => 'date', 'period_end' => 'date', 'issue_date' => 'date', 'due_date' => 'date', 'issued_at' => 'datetime',
            'overdue_notified_at' => 'datetime', 'subtotal' => 'decimal:2', 'tax_rate' => 'decimal:2', 'tax' => 'decimal:2', 'total' => 'decimal:2', 'amount_paid' => 'decimal:2'];
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    public function lines(): HasMany
    {
        return $this->hasMany(InvoiceLine::class)->orderBy('sort')->orderBy('id');
    }

    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class)->latest('paid_on');
    }

    public function creditFor(): BelongsTo
    {
        return $this->belongsTo(Invoice::class, 'credit_for_invoice_id');
    }

    public function creditNotes(): HasMany
    {
        return $this->hasMany(Invoice::class, 'credit_for_invoice_id');
    }

    public function scopeIssued(Builder $q): Builder
    {
        return $q->whereIn('status', ['issued', 'partially_paid', 'paid']);
    }

    public function isDraft(): bool
    {
        return $this->status === 'draft';
    }

    public function isCredit(): bool
    {
        return $this->type === 'credit_note';
    }

    public function label(): string
    {
        return $this->number ?? ($this->isCredit() ? 'Draft credit memo' : 'Draft invoice').' #'.$this->id;
    }

    /** Amount still owed (credit memos applied against this invoice reduce it). */
    /** An invoice prepared outside the system and uploaded as a PDF (round 25): the PDF is the original. */
    public function uploadedPdf(): MorphOne
    {
        return $this->morphOne(Document::class, 'owner')->where('category', 'invoice_pdf')->latest('id');
    }

    public function isUploaded(): bool
    {
        return $this->uploadedPdf !== null;
    }

    public function balance(): string
    {
        if ($this->isCredit() || $this->isDraft()) {
            return '0.00';
        }
        $credits = $this->creditNotes()->issued()->sum('total'); // negative totals

        return Money::decimal(max(0, Money::cents($this->total) + Money::cents($credits) - Money::cents($this->amount_paid)));
    }

    public function isOverdue(): bool
    {
        return in_array($this->status, ['issued', 'partially_paid'], true) && $this->due_date?->isPast() && Money::cents($this->balance()) > 0;
    }

    public function daysOverdue(): int
    {
        return $this->isOverdue() ? (int) $this->due_date->startOfDay()->diffInDays(today()) : 0;
    }

    /** Recalculate totals from the lines (drafts only). */
    public function recalculate(): void
    {
        if (! $this->isDraft()) {
            throw new LogicException('Issued invoices are locked.');
        }
        $subtotal = $this->lines()->get()->sum(fn ($l) => Money::cents($l->amount));
        $tax = (int) round($subtotal * ((float) $this->tax_rate) / 100);
        $this->forceFill(['subtotal' => Money::decimal($subtotal), 'tax' => Money::decimal($tax), 'total' => Money::decimal($subtotal + $tax)])->save();
    }

    public function auditCompanyId(): ?int
    {
        return $this->company_id;
    }
}
