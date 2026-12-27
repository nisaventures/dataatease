<?php

namespace App\Services\Legacy;

use Carbon\CarbonImmutable;
use DateTimeInterface;
use Throwable;

/** Cleaning and converting legacy values (free text everywhere, dates in several formats, states by name). */
final class LegacyValues
{
    private const MONTHS = ['january' => 1, 'february' => 2, 'march' => 3, 'april' => 4, 'may' => 5, 'june' => 6, 'july' => 7,
        'august' => 8, 'september' => 9, 'october' => 10, 'november' => 11, 'december' => 12];

    public static function text(mixed $value, int $max = 255): ?string
    {
        $value = trim((string) $value);

        return $value === '' || in_array(strtolower($value), ['null', 'n/a', '0000-00-00'], true) ? null : mb_substr($value, 0, $max);
    }

    public static function email(mixed $value): ?string
    {
        $value = strtolower(trim((string) $value));

        return filter_var($value, FILTER_VALIDATE_EMAIL) ? $value : null;
    }

    public static function digits(mixed $value): ?string
    {
        $digits = preg_replace('/\D/', '', (string) $value);

        return $digits === '' ? null : $digits;
    }

    /** A date/time from the legacy database (Atlanta time), or null for empty and zero dates. */
    public static function date(mixed $value): ?CarbonImmutable
    {
        if ($value instanceof DateTimeInterface) {
            return CarbonImmutable::instance($value);
        }
        if (is_int($value)) {
            return CarbonImmutable::createFromTimestamp($value, config('app.timezone'));
        }
        $value = trim((string) $value);
        if ($value === '' || str_starts_with($value, '0000-00-00')) {
            return null;
        }
        foreach (['Y-m-d H:i:s', 'Y-m-d', 'm/d/Y', 'm-d-Y', 'Y/m/d'] as $format) {
            try {
                $date = CarbonImmutable::createFromFormat('!'.$format, $value, config('app.timezone'));
                if ($date && $date->format($format) === $value) {
                    return $date;
                }
            } catch (Throwable) {
                // try the next format
            }
        }
        try {
            return CarbonImmutable::parse($value, config('app.timezone'));
        } catch (Throwable) {
            return null;
        }
    }

    /** Date of birth as Y-m-d. The old form saved unreadable dates as 1970-01-01: those become empty. */
    public static function birthDate(mixed $value): ?string
    {
        $date = self::date($value);

        return $date && $date->toDateString() !== '1970-01-01' && $date->year > 1900 && $date->isPast() ? $date->toDateString() : null;
    }

    /** @return array{created_at?: CarbonImmutable, updated_at?: CarbonImmutable} */
    public static function timestamps(mixed $created, mixed $updated): array
    {
        $c = self::date($created);
        $u = self::date($updated) ?? $c;

        return array_filter(['created_at' => $c, 'updated_at' => $u]);
    }

    /** "YYYY-MM" from a month (name or number) and a year. */
    public static function month(mixed $month, mixed $year): ?string
    {
        $year = (int) preg_replace('/\D/', '', (string) $year);
        if ($year < 1900 || $year > 2100) {
            return null;
        }
        $m = trim(strtolower((string) $month));
        $number = self::MONTHS[$m] ?? (self::MONTHS[substr($m, 0, 3)] ?? null);
        if ($number === null) {
            foreach (self::MONTHS as $name => $n) {
                if ($m !== '' && str_starts_with($name, $m)) {
                    $number = $n;
                }
            }
        }
        $number ??= ctype_digit($m) && (int) $m >= 1 && (int) $m <= 12 ? (int) $m : 1;

        return sprintf('%04d-%02d', $year, $number);
    }

    public static function yes(mixed $value): bool
    {
        return in_array(strtolower(trim((string) $value)), ['yes', 'y', '1', 'true', 'on', 'verified', 'active'], true);
    }

    public static function yesNo(?bool $value): ?string
    {
        return $value === null ? null : ($value ? 'yes' : 'no');
    }

    /** "YES" / "NO" (and variants such as "NO RECORD FOUND"), or null when it cannot be read. */
    public static function recordFound(mixed $value): ?bool
    {
        $v = strtolower(trim((string) $value));

        return match (true) {
            $v === '' => null,
            str_starts_with($v, 'no') || str_contains($v, 'no record') || str_contains($v, 'clear') => false,
            str_starts_with($v, 'yes') || str_contains($v, 'record found') => true,
            default => null,
        };
    }

    public static function active(mixed $value): bool
    {
        return in_array(strtolower(trim((string) $value)), ['1', 'active', 'yes'], true);
    }

    public static function money(mixed $value): ?string
    {
        $clean = preg_replace('/[^\d.]/', '', (string) $value);

        return is_numeric($clean) ? number_format((float) $clean, 2, '.', '') : null;
    }

    /** US state code from a name or code; anything else is kept as written. */
    public static function state(mixed $value): ?string
    {
        $value = self::text($value, 120);
        if ($value === null) {
            return null;
        }
        $states = config('screening.us_states');
        if (isset($states[strtoupper($value)])) {
            return strtoupper($value);
        }
        $code = array_search(strtolower($value), array_map('strtolower', $states), true);

        return $code !== false ? $code : $value;
    }

    public static function country(mixed $value): string
    {
        $v = strtolower(trim((string) $value));

        return $v === '' || in_array($v, ['us', 'usa', 'u.s.', 'u.s.a.', 'united states', 'united states of america', 'america'], true) ? 'US' : (strlen($v) === 2 ? strtoupper($v) : 'US');
    }

    /** @return array{0: string, 1: ?string, 2: string} */
    public static function splitName(string $name): array
    {
        $parts = preg_split('/\s+/', trim($name)) ?: [];
        if (count($parts) <= 1) {
            return [$parts[0] ?? '', null, ''];
        }
        $last = array_pop($parts);
        $first = array_shift($parts);

        return [$first, $parts ? implode(' ', $parts) : null, $last];
    }

    /** Applicant information row => entry data for the new section, or null when the row is empty. */
    public static function entry(string $section, array $r): ?array
    {
        $extra = fn (array $pairs) => ($lines = collect($pairs)->filter(fn ($v) => self::text($v) !== null)->map(fn ($v, $k) => $k.': '.$v)->implode('; ')) !== '' ? $lines : null;

        $data = match ($section) {
            'address', 'address_history' => [
                'line1' => self::text($r['line1']), 'line2' => self::text($r['line2']), 'postal_code' => self::text($r['zip'], 20),
                'country_code' => self::country($r['country']), 'city' => self::text($r['city'], 120), 'state' => self::state($r['state']),
            ],
            'education' => [
                'institution' => self::text($r['institute']), 'city' => self::text($r['city'], 120), 'state' => self::state($r['state']),
                'country_code' => 'US', 'degree' => self::text($r['degree']) ?? self::text($r['type']) ?? self::text($r['certificate']),
                'major' => self::text(trim(($r['major'] ?? '').(self::text($r['minor']) ? ' (minor: '.$r['minor'].')' : ''))),
                'start' => self::month($r['start_month'], $r['start_year']), 'end' => self::month($r['end_month'], $r['end_year']),
                'graduated' => self::month($r['grad_month'], $r['grad_year']) ? 'yes' : 'no',
                'graduation' => self::month($r['grad_month'], $r['grad_year']),
                'legacy_details' => $extra(['Type' => $r['type'], 'Obtained in the US' => $r['obtained_in_us'], 'Certificate' => $r['certificate'], 'ZIP' => $r['zip']]),
            ],
            'employment' => (function () use ($r, $extra) {
                $current = (string) $r['end_year'] === '1975' || preg_match('/present|current|till date|now/i', $r['end_month'].' '.$r['end_year']);

                return [
                    'employer' => self::text($r['employer']), 'position' => self::text($r['position']), 'city' => self::text($r['city'], 120),
                    'state' => self::state($r['state']), 'country_code' => self::country($r['country']),
                    'start' => self::month($r['start_month'], $r['start_year']),
                    'is_current' => $current ? '1' : null, 'end' => $current ? null : self::month($r['end_month'], $r['end_year']),
                    'may_contact' => self::text($r['may_contact']) === null ? null : (self::yes($r['may_contact']) ? 'yes' : 'no'),
                    'leaving_reason' => $current ? null : self::text($r['reason'], 1000),
                    'legacy_details' => $extra(['Address' => $r['address'], 'ZIP' => $r['zip'], 'Franchise' => $r['franchise'], 'Temporary agency or sub-contractor' => $r['temporary'], 'Military' => $r['military']]),
                ];
            })(),
            'reference' => [
                'name' => self::text($r['name']), 'relationship' => self::text($r['relationship'], 120), 'company' => self::text($r['where_worked']),
                'phone' => self::text($r['phone'], 40), 'email' => self::email($r['email']),
            ],
            'licence' => self::text($r['number']) === null && ! self::yes($r['has_licence']) && self::text($r['licence_type']) === null ? null : [
                'licence_type' => self::text($r['licence_type']) ?? self::text($r['profession']), 'number' => self::text($r['number'], 100),
                'country_code' => 'US', 'state' => self::state($r['state']), 'agency' => self::text($r['agency']),
                'legacy_details' => $extra(['Profession' => $r['profession']]),
            ],
            'driver_licence' => self::text($r['number']) === null ? null : ['number' => self::text($r['number'], 60), 'country_code' => 'US', 'state' => self::state($r['state'])],
            default => null,
        };

        return $data === null ? null : array_filter($data, fn ($v) => $v !== null);
    }

    /**
     * Legacy verification row => findings for the verification products.
     * "discrepancy" is the Record Found question: Yes when the reference,
     * school, employer or license was found and verified. Professional
     * references also fill the questionnaire fields, keyed by the old columns.
     */
    public static function verification(string $table, array $r): array
    {
        $lines = fn (array $pairs) => collect($pairs)->filter(fn ($v) => self::text($v) !== null)->map(fn ($v, $k) => $k.': '.$v)->implode("\n") ?: null;

        return match ($table) {
            'professional_ref' => [
                'verified' => self::yes($r['verified']) ? 'yes' : 'no', 'verified_on' => self::date($r['verified_on'])?->format('Y-m-d'),
                'title' => self::text($r['title']), 'works_at' => self::text($r['works_at']), 'known_for' => self::text($r['known_for']),
                'responsibilities' => self::text($r['responsibilities'], 5000), 'attendance' => self::text($r['attendance']), 'on_time' => self::text($r['on_time']),
                'improve' => self::text($r['improve'], 5000), 'strengths' => self::text($r['strengths'], 5000), 'nature' => self::text($r['nature'], 5000),
                'stress' => self::text($r['stress']), 'discipline' => self::text($r['discipline'], 5000), 'promote' => self::text($r['promote']),
                'leaving' => self::text($r['leaving']), 'rehire' => self::text($r['rehire']),
                'outcome' => self::yes($r['verified']) ? 'Verified' : 'Unable to verify', 'discrepancy' => self::yes($r['verified']) ? 'yes' : 'no', 'verified_by' => self::text($r['verified_by']),
                'details' => $lines(['Verified on' => $r['verified_on'], 'Title' => $r['title'], 'Worked together at' => $r['works_at'], 'Known for' => $r['known_for'],
                    'Responsibilities' => $r['responsibilities'], 'Attendance' => $r['attendance'], 'Punctuality' => $r['on_time'], 'Areas to improve' => $r['improve'],
                    'Strengths' => $r['strengths'], 'Nature' => $r['nature'], 'Handling stress' => $r['stress'], 'Discipline' => $r['discipline'],
                    'Recommended for promotion' => $r['promote'], 'Reason for leaving' => $r['leaving'], 'Eligible for rehire' => $r['rehire']]),
                'comment' => self::text($r['comment'], 5000),
            ],
            'education_ref' => (function () use ($r, $lines) {
                $attended = self::yes($r['attended']);
                $graduated = self::yes($r['graduation_verified']);

                return [
                    'attended' => $attended ? 'yes' : 'no',
                    'graduation_verified' => self::text($r['graduation_verified']) === null ? null : ($graduated ? 'yes' : 'no'),
                    'graduation_date' => self::date($r['graduation_date'])?->format('Y-m-d'), 'degree_type' => self::text($r['degree_type']),
                    'major' => self::text($r['major']), 'method' => self::text($r['method']),
                    'outcome' => $attended ? ($graduated || self::text($r['graduation_verified']) === null ? 'Verified' : 'Verified with discrepancy') : 'Unable to verify',
                    'discrepancy' => $attended ? 'yes' : 'no',
                    'verified_by' => self::text($r['method']),
                    'details' => $lines(['Attended' => $r['attended'], 'Graduation date' => $r['graduation_date'], 'Graduation verified' => $r['graduation_verified'], 'Degree' => $r['degree_type'], 'Major' => $r['major']]),
                    'comment' => self::text($r['comment'], 5000),
                ];
            })(),
            'employment_ref' => [
                'was_employed' => self::yes($r['was_employed']) ? 'yes' : 'no', 'obtained_from' => self::text($r['obtained_from']),
                'start' => self::date($r['start'])?->format('Y-m-d'),
                'end' => preg_match('/present|current|till date|now/i', (string) $r['end']) ? 'present' : self::date($r['end'])?->format('Y-m-d'),
                'position' => self::text($r['position']), 'method' => self::text($r['method']),
                'outcome' => self::yes($r['was_employed']) ? 'Verified' : 'Unable to verify', 'discrepancy' => self::yes($r['was_employed']) ? 'yes' : 'no',
                'verified_by' => self::text($r['obtained_from']),
                'details' => $lines(['Employed' => $r['was_employed'], 'Start date' => $r['start'], 'End date' => $r['end'], 'Position' => $r['position'], 'Method' => $r['method']]),
                'comment' => self::text($r['comment'], 5000),
            ],
            default => [ // pro_licence_ref
                'outcome' => self::yes($r['verified']) ? 'Verified' : 'Unable to verify', 'discrepancy' => self::yes($r['verified']) ? 'yes' : 'no',
                'verified_by' => self::text($r['profession']),
                'details' => $lines(['License number' => $r['number'], 'License type' => $r['licence_type'], 'State' => $r['state'], 'Agency' => $r['agency'],
                    'Owner' => $r['owner'], 'Owner address' => $r['owner_address'], 'Issued' => $r['issued'], 'Expires' => $r['expires'], 'Status' => $r['licence_status']]),
                'comment' => self::text($r['comment'], 5000),
            ],
        };
    }
}
