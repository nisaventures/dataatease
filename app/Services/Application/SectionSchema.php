<?php

namespace App\Services\Application;

use App\Models\Country;
use App\Support\DateFormat;
use App\Support\Phone;
use App\Support\Ssn;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Validation and clean-up of one applicant section, driven entirely by
 * config('screening.section_fields'). Hidden fields (show_when) are neither
 * required nor stored, so "I currently work here" can be ticked and unticked
 * freely.
 */
class SectionSchema
{
    public function __construct(public readonly string $section) {}

    /** @return array<string, array<string, mixed>> */
    public function fields(): array
    {
        return config("screening.section_fields.{$this->section}", []);
    }

    public function label(): string
    {
        return config("screening.sections.{$this->section}.label", $this->section);
    }

    public function isRepeatable(): bool
    {
        return (bool) config("screening.sections.{$this->section}.repeatable");
    }

    /** Whether a field applies given the other answers. */
    public static function conditionHolds(?array $condition, array $input): bool
    {
        if (! $condition) {
            return true;
        }
        [$other, $op, $value] = $condition;
        $actual = (string) ($input[$other] ?? '');

        return $op === '!=' ? $actual !== (string) $value : $actual === (string) $value;
    }

    /**
     * Validate input and return only the defined, visible fields.
     *
     * @param  array<string, mixed>  $input
     * @param  array<string, mixed>  $existing  current values (a stored national ID may be kept by leaving it empty)
     * @return array<string, mixed>
     *
     * @throws ValidationException
     */
    public function validate(array $input, array $existing = []): array
    {
        $fields = $this->fields();
        $input = $this->normalise($input);
        $rules = [];
        $attributes = [];

        foreach ($fields as $key => $field) {
            $attributes[$key] = mb_strtolower($field['label']);
            if (! self::conditionHolds($field['show_when'] ?? null, $input)) {
                continue;
            }

            $required = ($field['required'] ?? false) || (isset($field['required_when']) && self::conditionHolds($field['required_when'], $input));
            // A national ID already on file may be kept by leaving the field empty.
            if ($field['type'] === 'national_id' && ! empty($existing[$key])) {
                $required = false;
            }

            $rules[$key] = array_merge([$required ? 'required' : 'nullable'], $this->typeRules($key, $field, $input));
        }

        Validator::make($input, $rules, [
            'national_id.regex' => 'Enter a 9-digit Social Security number, for example, 123-45-6789.',
            'national_id.required' => 'Enter the Social Security number (SSN).',
            '*.regex' => 'Enter the month as '.DateFormat::placeholder('month').'.',
            ...collect($fields)->filter(fn ($f) => $f['type'] === 'month_select')->mapWithKeys(fn ($f, $k) => [$k.'.regex' => 'Choose both the month and the year.'])->all(),
            ...collect($fields)->filter(fn ($f) => $f['type'] === 'choice')->mapWithKeys(fn ($f, $k) => [$k.'.in' => 'Choose one of the options in the list.'])->all(),
            '*.date' => 'Enter the date as '.DateFormat::placeholder('date').'.',
        ], $attributes)->validate();

        $clean = [];
        foreach ($fields as $key => $field) {
            if (! array_key_exists($key, $rules)) {
                continue; // hidden by a condition: not stored
            }
            $value = $input[$key] ?? null;
            if ($field['type'] === 'checkbox') {
                $value = filter_var($value, FILTER_VALIDATE_BOOLEAN) ? '1' : '0';
            }
            if ($field['type'] === 'national_id' && ($value === null || $value === '')) {
                if (! empty($existing[$key])) {
                    continue; // keep the stored value
                }
            }
            if ($field['type'] === 'national_id' && $value && in_array($input['id_country'] ?? null, [null, '', 'US'], true)) {
                $value = Ssn::format($value);
            }
            if ($field['type'] === 'tel' && $value) {
                $value = Phone::format($value);
            }
            $clean[$key] = $value === '' ? null : $value;
        }

        return $clean;
    }

    /** @return array<int, mixed> */
    private function typeRules(string $key, array $field, array $input): array
    {
        $max = isset($field['max']) ? ['max:'.$field['max']] : [];
        $rules = match ($field['type']) {
            'email' => ['email', ...$max],
            'tel' => ['regex:/^[0-9 +().\-x]{5,40}$/i', ...$max],
            'date' => ['date', ...(($field['past'] ?? false) ? ['before_or_equal:today'] : []), 'after:1900-01-01'],
            'choice' => [Rule::in($field['options'] ?? [])],
            'month_select' => ['regex:/^(19|20)\d{2}-(0[1-9]|1[0-2])$/', ...(($field['past'] ?? false) ? [fn ($a, $v, $fail) => $v > now()->format('Y-m') ? $fail('The date cannot be in the future.') : null] : [])],
            'month' => ['regex:/^(19|20)\d{2}-(0[1-9]|1[0-2])$/', ...(($field['past'] ?? false) ? [fn ($a, $v, $fail) => $v > now()->format('Y-m') ? $fail('The date cannot be in the future.') : null] : [])],
            'country' => [Rule::exists('countries', 'code')],
            'state' => (($input['country_code'] ?? 'US') === 'US') ? [Rule::in(array_keys(config('screening.us_states')))] : ['string', ...$max],
            'yes_no' => [Rule::in(['yes', 'no'])],
            'checkbox' => ['in:0,1,on,true,false'],
            'number' => ['integer', 'min:'.($field['min'] ?? 0), 'max:'.($field['max'] ?? 9999)],
            // A US Social Security number, unless an older record named another country.
            'national_id' => in_array($input['id_country'] ?? 'US', ['US', null, ''], true) ? ['regex:/^\d{3}-?\d{2}-?\d{4}$/'] : ['string', 'max:40'],
            default => ['string', ...$max],
        };

        if (isset($field['after'])) {
            $other = $field['after'];
            $rules[] = function ($attribute, $value, $fail) use ($input, $other) {
                if (! empty($input[$other]) && $value < $input[$other]) {
                    $fail('This date must be after the start date.');
                }
            };
        }

        return $rules;
    }

    private function normalise(array $input): array
    {
        // Month and Year lists (month_select) arrive as {key}_month and {key}_year and are stored as YYYY-MM.
        foreach ($this->fields() as $key => $field) {
            if ($field['type'] === 'month_select' && (isset($input[$key.'_month']) || isset($input[$key.'_year']))) {
                $m = trim((string) ($input[$key.'_month'] ?? ''));
                $y = trim((string) ($input[$key.'_year'] ?? ''));
                $input[$key] = ($m === '' && $y === '') ? '' : ($m !== '' && $y !== '' ? $y.'-'.str_pad($m, 2, '0', STR_PAD_LEFT) : 'incomplete');
            }
        }
        $input = Arr::only($input, array_keys($this->fields()));
        $input = array_map(fn ($v) => is_string($v) ? trim($v) : $v, $input);

        // Dates are typed in the system format (System settings) and stored as ISO.
        foreach ($this->fields() as $key => $field) {
            if (in_array($field['type'], ['date', 'month'], true) && isset($input[$key])) {
                $input[$key] = DateFormat::toIso($input[$key], $field['type']);
            }
        }

        // Accept full US state names ("Georgia") as well as codes ("GA", "ga").
        $states = config('screening.us_states');
        foreach ($this->fields() as $key => $field) {
            if ($field['type'] === 'state' && ! empty($input[$key]) && ($input['country_code'] ?? 'US') === 'US') {
                $value = strtoupper($input[$key]);
                $byName = array_search(mb_strtolower($input[$key]), array_map('mb_strtolower', $states), true);
                $input[$key] = isset($states[$value]) ? $value : ($byName ?: $input[$key]);
            }
        }

        return $input;
    }

    /** Human-readable value for summaries. */
    public function display(string $key, mixed $value): string
    {
        $field = $this->fields()[$key] ?? ['type' => 'text'];
        if ($value === null || $value === '') {
            return '—';
        }

        return match ($field['type']) {
            'checkbox' => $value === '1' ? 'Yes' : 'No',
            'yes_no' => ucfirst($value),
            'country' => Country::find($value)?->name ?? $value,
            'state' => config("screening.us_states.{$value}", $value),
            'month', 'month_select' => DateFormat::displayMonth($value),
            'date' => DateFormat::display($value),
            'tel' => Phone::format($value),
            default => (string) $value,
        };
    }

    /** One-line title for an entry in a list. */
    public function summary(array $data): string
    {
        $first = match ($this->section) {
            'employment' => ($data['employer'] ?? '').' · '.($data['position'] ?? ''),
            'education' => ($data['institution'] ?? '').' · '.($data['degree'] ?? ''),
            'reference' => ($data['name'] ?? '').' · '.($data['relationship'] ?? ''),
            'licence' => ($data['licence_type'] ?? '').' · '.($data['number'] ?? ''),
            'address', 'address_history' => trim(($data['line1'] ?? '').', '.($data['city'] ?? '')),
            default => (string) collect($data)->first(),
        };

        return trim($first, ' ·,');
    }

    /** Date range shown under an entry (employment, education, addresses). */
    public function period(array $data): ?string
    {
        $from = $data['start'] ?? $data['from'] ?? null;
        if (! $from) {
            return null;
        }
        $to = ($data['is_current'] ?? '0') === '1' ? 'present' : ($data['end'] ?? $data['to'] ?? null);

        $month = fn ($v) => DateFormat::displayMonth((string) $v);

        return $month($from).' – '.($to === 'present' ? 'present' : ($to ? $month($to) : '…'));
    }
}
