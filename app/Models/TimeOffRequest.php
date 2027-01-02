<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Carbon\CarbonPeriod;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A staff member's time-off request, approved or rejected by a reviewer (staff.manage). */
class TimeOffRequest extends Model
{
    use Auditable;

    /** Types offered when requesting (round 23: Vacation, Sick, Other). */
    public const TYPES = ['vacation' => 'Vacation', 'sick' => 'Sick', 'other' => 'Other'];

    /** Types used before round 23: shown by name, and counted as Other in totals. */
    public const OLD_TYPES = ['personal' => 'Personal', 'bereavement' => 'Bereavement', 'unpaid' => 'Unpaid Leave'];

    public const DURATIONS = ['full_day' => 'Full Day', 'half_day_am' => 'Half Day (Morning)', 'half_day_pm' => 'Half Day (Afternoon)'];

    public const STATUSES = ['pending' => 'Pending', 'approved' => 'Approved', 'rejected' => 'Rejected', 'canceled' => 'Canceled'];

    protected $fillable = ['staff_user_id', 'type', 'start_date', 'end_date', 'duration', 'days', 'reason', 'status', 'reviewed_by', 'reviewed_at', 'review_note'];

    protected function casts(): array
    {
        return ['start_date' => 'date', 'end_date' => 'date', 'reviewed_at' => 'datetime'];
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

    public function typeLabel(): string
    {
        return self::TYPES[$this->type] ?? self::OLD_TYPES[$this->type] ?? ucfirst((string) $this->type);
    }

    /** The type it counts under in totals: Vacation, Sick or Other. */
    public function reportType(): string
    {
        return isset(self::TYPES[$this->type]) ? $this->type : 'other';
    }

    /**
     * A working day for time off: Monday to Saturday. Only Sundays are not counted;
     * holidays count like any other day (round 25). Case turnaround (BusinessDays) is unchanged.
     */
    public static function isWorkingDay(CarbonInterface $day): bool
    {
        return ! $day->isSunday();
    }

    /** Working days in a range: Sundays are not counted; a half day counts 0.5. */
    public static function workingDays(string $start, string $end, string $duration): float
    {
        $days = 0;
        foreach (CarbonPeriod::create(CarbonImmutable::parse($start), CarbonImmutable::parse($end)) as $day) {
            $days += self::isWorkingDay($day) ? 1 : 0;
        }

        return $duration === 'full_day' ? (float) $days : ($days > 0 ? 0.5 : 0.0);
    }

    /** Days off, counted from the dates (so requests made before round 23 count Saturdays too). */
    protected function days(): Attribute
    {
        return Attribute::make(get: fn ($stored) => isset($this->attributes['start_date'], $this->attributes['end_date'], $this->attributes['duration'])
            ? self::workingDays($this->start_date->toDateString(), $this->end_date->toDateString(), (string) $this->duration)
            : (float) $stored);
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
            if (self::isWorkingDay($day)) {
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

    /** Requests by staff who take time off (Owners are left out, round 26). */
    public function scopeFromEmployees($query)
    {
        return $query->whereHas('staff', fn ($q) => $q->whoTakeTimeOff());
    }

    /** Pending requests an approver still has to review (the sidebar badge). */
    public static function waitingForReview(): int
    {
        return static::where('status', 'pending')->fromEmployees()->count();
    }
}
