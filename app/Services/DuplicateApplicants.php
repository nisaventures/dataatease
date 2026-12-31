<?php

namespace App\Services;

use App\Models\Applicant;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Throwable;

/**
 * "Possibly screened before" on a case (OP-09, extended in round 26). Operations Console only:
 * it looks across every client, so the Client Portal never calls it.
 *
 * Date of birth and the full SSN are encrypted (no database search), so candidates are narrowed
 * with plain columns first and only those few are decrypted and compared:
 *  - Same SSN: same last four, then the full number (any name, any time).
 *  - Same name and date of birth: same last name, then first name and the full date (any time).
 *  - Same name and SSN last four: within 180 days (the original rule), unless both full numbers are
 *    known and differ.
 */
final class DuplicateApplicants
{
    private const LIMIT = 5;

    private const CANDIDATES = 500;

    /** @return Collection<int, array{applicant: Applicant, reason: string}> newest first */
    public function for(Applicant $applicant): Collection
    {
        $found = collect();
        $ssn = self::digits($applicant->national_id);
        $dob = self::date($applicant->date_of_birth);
        $first = mb_strtolower(trim((string) $applicant->first_name));
        $last = mb_strtolower(trim((string) $applicant->last_name));

        if ($applicant->national_id_last4) {
            $sameFour = Applicant::where('id', '!=', $applicant->id)->where('national_id_last4', $applicant->national_id_last4)
                ->latest('id')->limit(self::CANDIDATES)->get();
            foreach ($sameFour as $other) {
                if (strlen($ssn) >= 9 && self::digits($other->national_id) === $ssn) {
                    $found[$other->id] = ['applicant' => $other, 'reason' => 'Same SSN'];
                } elseif (! (strlen($ssn) >= 9 && strlen(self::digits($other->national_id)) >= 9) // both full numbers known and different: another person
                    && mb_strtolower(trim((string) $other->first_name)) === $first && mb_strtolower(trim((string) $other->last_name)) === $last
                    && $other->created_at?->gte(now()->subDays(180))) {
                    $found[$other->id] = ['applicant' => $other, 'reason' => 'Same name and SSN last four'];
                }
            }
        }

        if ($dob && $last !== '' && $first !== '') {
            $sameName = Applicant::where('id', '!=', $applicant->id)->whereNotIn('id', $found->keys())
                ->whereRaw('LOWER(last_name) = ?', [$last])->whereRaw('LOWER(first_name) = ?', [$first])
                ->latest('id')->limit(self::CANDIDATES)->get();
            foreach ($sameName as $other) {
                if (self::date($other->date_of_birth) === $dob) {
                    $found[$other->id] = ['applicant' => $other, 'reason' => 'Same name and date of birth'];
                }
            }
        }

        $list = $found->values()->sortByDesc(fn ($m) => $m['applicant']->id)->take(self::LIMIT)->values();
        $list->each(fn ($m) => $m['applicant']->loadMissing(['order', 'company']));

        return $list->filter(fn ($m) => $m['applicant']->order)->values();
    }

    private static function digits(mixed $value): string
    {
        try {
            return preg_replace('/\D/', '', (string) $value);
        } catch (Throwable) {
            return '';
        }
    }

    /** A stored date of birth in any common form, as Y-m-d (null when missing or unreadable). */
    private static function date(mixed $value): ?string
    {
        $value = trim((string) $value);
        if ($value === '') {
            return null;
        }
        try {
            return Carbon::parse($value)->toDateString();
        } catch (Throwable) {
            return null;
        }
    }
}
