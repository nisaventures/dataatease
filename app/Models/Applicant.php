<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use App\Models\Concerns\FormatsPhone;
use App\Support\Ssn;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;

/** The person being screened. Date of birth and national ID are encrypted. */
class Applicant extends Model
{
    use Auditable, FormatsPhone, SoftDeletes;

    /** Never written to the audit history in clear text. */
    protected array $auditExclude = ['national_id', 'national_id_last4', 'date_of_birth'];

    protected $fillable = [
        'company_id', 'first_name', 'middle_name', 'last_name', 'other_names', 'email', 'phone',
        'date_of_birth', 'id_country', 'national_id_type', 'national_id', 'national_id_last4',
    ];

    protected $hidden = ['national_id', 'date_of_birth'];

    protected function casts(): array
    {
        return ['date_of_birth' => 'encrypted', 'national_id' => 'encrypted'];
    }

    protected static function booted(): void
    {
        static::saving(function (Applicant $applicant) {
            if ($applicant->isDirty('national_id') || $applicant->isDirty('id_country')) {
                if ($applicant->isSsn()) {
                    $applicant->national_id = Ssn::format($applicant->national_id);
                    $applicant->id_country ??= 'US'; // the form no longer asks for the country (round 24)
                }
                $digits = preg_replace('/\W/', '', (string) $applicant->national_id);
                $applicant->national_id_last4 = $digits !== '' ? substr($digits, -4) : null;
                $applicant->national_id_type = $applicant->national_id ? ($applicant->isSsn() ? 'ssn' : 'national_id') : null;
            }
        });
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    public function order(): HasOne
    {
        return $this->hasOne(Order::class);
    }

    public function fullName(): string
    {
        return trim(implode(' ', array_filter([$this->first_name, $this->middle_name, $this->last_name])));
    }

    /**
     * A US Social Security number: issued by the United States, or no ID country given
     * (United States first) and nine digits. Older and imported records may say
     * "national_id" or have no country; they are still shown as SSNs.
     */
    public function isSsn(): bool
    {
        if (! $this->national_id) {
            return false;
        }
        if ($this->id_country && $this->id_country !== 'US') {
            return false;
        }

        return $this->national_id_type === 'ssn' || strlen(preg_replace('/\D/', '', (string) $this->national_id)) === 9;
    }

    /** The full number as written for staff: 123-45-6789 for an SSN. */
    public function formattedNationalId(): ?string
    {
        return $this->isSsn() ? Ssn::format($this->national_id) : $this->national_id;
    }

    /** SSN masked for client views: ***-**-1234. */
    public function maskedNationalId(): ?string
    {
        if (! $this->national_id_last4) {
            return null;
        }

        return $this->national_id_type === 'ssn' || $this->isSsn() ? '***-**-'.$this->national_id_last4 : '••••'.$this->national_id_last4;
    }

    public function auditCompanyId(): ?int
    {
        return $this->company_id;
    }
}
