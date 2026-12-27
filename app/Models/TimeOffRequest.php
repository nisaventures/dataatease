<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use App\Support\BusinessDays;
use Carbon\CarbonImmutable;
use Carbon\CarbonPeriod;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A staff member's time-off request, approved or rejected by a reviewer (staff.manage). */
class TimeOffRequest extends Model
{
    use Auditable;

    public const TYPES = ['vacation' => 'Vacation', 'sick' => 'Sick Leave', 'personal' => 'Personal', 'bereavement' => 'Bereavement', 'unpaid' => 'Unpaid Leave', 'other' => 'Other'];

    public const DURATIONS = ['full_day' => 'Full Day', 'half_day_am' => 'Half Day (Morning)', 'half_day_pm' => 'Half Day (Afternoon)'];

    public const STATUSES = ['pending' => 'Pending', 'approved' => 'Approved', 'rejected' => 'Rejected', 'canceled' => 'Canceled'];

    protected $fillable = ['staff_user_id', 'type', 'start_date', 'end_date', 'duration', 'days', 'reason', 'status', 'reviewed_by', 'reviewed_at', 'review_note'];

    protected function casts(): array
    {
        return ['start_date' => 'date', 'end_date' => 'date', 'reviewed_at' => 'datetime', 'days' => 'float'];
    }

    public function staff(): BelongsTo
    {
        return $this->belongsTo(StaffUser::class, 'staff_user_id')->withTrashed();
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(StaffUser::class, 'reviewed_by')->withTrashed();
    }

    public function isHalfDay(): bool
    {
        return $this->duration !== 'full_day';
    }

    /** Working days in a range: weekends and holidays are not counted; a half day counts 0.5. */
    public static function workingDays(string $start, string $end, string $duration): float
    {
        $days = BusinessDays::between(CarbonImmutable::parse($start)->subDay(), CarbonImmutable::parse($end));

        return $duration === 'full_day' ? (float) $days : ($days > 0 ? 0.5 : 0.0);
    }

    /**
     * Working days taken per month ("2026-12" => 3.0), for requests that span months.
     *
     * @return array<string, float>
     */
    public function daysByMonth(): array
    {
        $perDay = $this->isHalfDay() ? 0.5 : 1.0;
        $months = [];
        foreach (CarbonPeriod::create($this->start_date, $this->end_date) as $day) {
            if (BusinessDays::between($day->copy()->subDay(), $day) === 1) {
                $months[$day->format('Y-m')] = ($months[$day->format('Y-m')] ?? 0) + $perDay;
            }
        }

        return $months;
    }

    public function period(): string
    {
        $from = $this->start_date->appDate();

        return $this->start_date->isSameDay($this->end_date) ? $from : $from.' – '.$this->end_date->appDate();
    }
}
