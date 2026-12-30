<?php

namespace App\Services;

use App\Models\Country;
use App\Models\Product;
use App\Models\ProductRequirement;
use App\Services\Application\SectionSchema;
use App\Support\DateFormat;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;

/**
 * The application part of the Excel order template (round 25). When the client chooses to
 * complete the application in the file, it holds everything the applicant would otherwise
 * enter online: personal details, current address and each section the ordered searches
 * need (several numbered copies of repeatable sections, such as Employer 1, 2 and 3).
 * Values are checked with the same rules as the online form (SectionSchema).
 *
 * Keys in the hidden column: "identity.date_of_birth", "address.line1", "employment.2.start".
 */
final class OrderWorkbook
{
    /** How many numbered copies of each repeatable section the template offers. */
    public const COPIES = ['address_history' => 3, 'employment' => 3, 'education' => 2, 'reference' => 3, 'licence' => 2];

    /** The "who completes the application" choices. */
    public const BY_APPLICANT = 'The applicant, through a secure email link';

    public const BY_CLIENT = 'We complete it in this file';

    /** Sections asked in the template beyond personal details and current address, in form order. */
    public static function sections(): array
    {
        return collect(config('screening.sections'))->keys()
            ->reject(fn ($k) => in_array($k, ['identity', 'address', 'documents'], true))->values()->all();
    }

    /** Template rows for the application. */
    public static function rows(array $values = []): array
    {
        $needs = self::productsBySection();
        $rows = [
            ['cells' => ['Application (Only If You Complete It in This File)'], 'style' => 'section'],
            ['cells' => ['Fill in this part only if you chose “'.self::BY_CLIENT.'” above. Complete Personal Details, Current Address and the sections for the searches you ordered (each section names them). After you place the order, the applicant signs the Disclosure and Authorization, and you upload it on the order page.'], 'style' => 'note'],
            ['cells' => ['Personal Details'], 'style' => 'header'],
        ];
        foreach (['middle_name', 'national_id', 'date_of_birth'] as $key) {
            $rows[] = self::fieldRow('identity', $key, config("screening.section_fields.identity.{$key}"), 'identity.'.$key, '', $values);
        }
        $rows[] = ['cells' => ['Current Address'], 'style' => 'header'];
        foreach (config('screening.section_fields.address') as $key => $field) {
            $rows[] = self::fieldRow('address', $key, $field, 'address.'.$key, '', $values);
        }

        foreach (self::sections() as $section) {
            $label = config("screening.sections.{$section}.label");
            $for = $needs[$section] ?? [];
            $rows[] = ['cells' => [$label], 'style' => 'header'];
            $rows[] = ['cells' => [$for ? 'Needed for: '.implode(', ', $for).'. Leave it empty if you did not order these.' : 'Not needed for any of the current searches. Leave it empty.'], 'style' => 'note'];
            $copies = self::COPIES[$section] ?? 1;
            $entry = ucfirst(config("screening.sections.{$section}.entry", $label));
            for ($n = 1; $n <= $copies; $n++) {
                $prefix = $copies > 1 ? $entry.' '.$n.': ' : '';
                foreach (config("screening.section_fields.{$section}") as $key => $field) {
                    $rows[] = self::fieldRow($section, $key, $field, $copies > 1 ? "{$section}.{$n}.{$key}" : "{$section}.{$key}", $prefix, $values);
                }
            }
        }

        return $rows;
    }

    private static function fieldRow(string $section, string $key, array $field, string $id, string $prefix, array $values): array
    {
        $required = (bool) ($field['required'] ?? false) && ! isset($field['show_when']);
        $help = match ($field['type']) {
            'date' => 'Format: '.DateFormat::placeholder('date').'.',
            'month', 'month_select' => 'Format: '.DateFormat::placeholder('month').'.',
            'national_id' => '9 digits, for example 123-45-6789.',
            'country' => 'Country name or 2-letter code. Empty means United States.',
            'state' => 'For the US, the 2-letter code, for example GA.',
            'tel' => 'For example, 404-555-0101.',
            'yes_no', 'checkbox' => 'Choose Yes or No.',
            'choice' => 'Choose from the list.',
            default => $required ? 'Required.' : 'Optional.',
        };
        if (isset($field['show_when'])) {
            [$other, $op, $want] = $field['show_when'];
            $otherLabel = config("screening.section_fields.{$section}.{$other}.label");
            $help .= $op === '='
                ? ' Required when “'.$otherLabel.'” is '.($want === 'yes' ? 'Yes' : $want).'.'
                : ' Leave empty when “'.$otherLabel.'” is Yes.';
        }
        $list = match ($field['type']) {
            'yes_no', 'checkbox' => 'yesno',
            'choice' => $field['options'] ?? null,
            default => null,
        };

        return ['cells' => [$prefix.$field['label'].($required ? ' *' : ''), $values[$id] ?? '', $help, $id], 'style' => $required ? 'required' : 'field', 'list' => $list];
    }

    /** Names of the active searches that need each section (for the template's notes). */
    private static function productsBySection(): array
    {
        $active = Product::active()->ordered()->get(['id', 'name'])->keyBy('id');

        return ProductRequirement::whereIn('product_id', $active->keys())->get()
            ->groupBy('section_key')->map(fn ($reqs) => $reqs->map(fn ($r) => $active[$r->product_id]->name)->unique()->values()->all())->all();
    }

    /** Strictest rule per section for these searches (as ApplicationForm::requirements()). */
    public static function requirements(array $productIds): array
    {
        $rules = [];
        foreach (ProductRequirement::whereIn('product_id', $productIds)->get() as $req) {
            $current = $rules[$req->section_key] ?? ['min' => 0, 'max' => null];
            $rules[$req->section_key] = [
                'min' => max($current['min'], (int) $req->min_entries),
                'max' => $current['max'] === null ? $req->max_entries : ($req->max_entries === null ? $current['max'] : min($current['max'], $req->max_entries)),
            ];
        }

        // In the order the form shows them.
        return collect(config('screening.sections'))->keys()->filter(fn ($k) => isset($rules[$k]))->mapWithKeys(fn ($k) => [$k => $rules[$k]])->all();
    }

    /**
     * Check the application in the file. Returns the cleaned values to save and the problems found.
     *
     * @param  array<string, string>  $by  values by hidden key
     * @param  array<string, string|null>  $applicant  first_name, last_name, email and phone from the top of the file
     * @return array{0: array{identity: array, address: array, entries: array<string, list<array>>}, 1: list<string>}
     */
    public static function read(array $by, array $applicant, array $productIds): array
    {
        $errors = [];
        $data = ['identity' => [], 'address' => [], 'entries' => []];
        $check = function (string $section, array $input, string $label) use (&$errors): ?array {
            try {
                return (new SectionSchema($section))->validate($input);
            } catch (ValidationException $e) {
                foreach ($e->errors() as $field => $messages) {
                    $name = config("screening.section_fields.{$section}.".preg_replace('/_(month|year)$/', '', $field).'.label', $field);
                    $errors[] = $label.': '.$name.': '.$messages[0];
                }

                return null;
            }
        };

        $identity = self::input('identity', $by, 'identity.') + array_filter([
            'first_name' => $applicant['first_name'] ?? null, 'last_name' => $applicant['last_name'] ?? null,
            'email' => $applicant['email'] ?? null, 'phone' => $applicant['phone'] ?? null,
        ], fn ($v) => $v !== null);
        $data['identity'] = $check('identity', $identity, 'Personal Details') ?? [];
        $data['address'] = $check('address', self::input('address', $by, 'address.'), 'Current Address') ?? [];

        foreach (self::requirements($productIds) as $section => $rule) {
            if (in_array($section, ['identity', 'address', 'documents'], true)) {
                continue;
            }
            $label = config("screening.sections.{$section}.label");
            $copies = self::COPIES[$section] ?? 1;
            $entry = ucfirst(config("screening.sections.{$section}.entry", $label));
            $entries = [];
            for ($n = 1; $n <= $copies; $n++) {
                $prefix = $copies > 1 ? "{$section}.{$n}." : "{$section}.";
                $input = self::input($section, $by, $prefix);
                if (! array_filter($input, fn ($v) => $v !== '' && $v !== null && $v !== '0' && $v !== 'no' && ! in_array($v, ['US'], true))) {
                    continue; // this copy was left empty
                }
                $clean = $check($section, $input, $copies > 1 ? $entry.' '.$n : $label);
                if ($clean !== null) {
                    $entries[] = $clean;
                }
            }
            $need = max(1, $rule['min']);
            if (count($entries) < $need && ! collect($errors)->contains(fn ($e) => str_starts_with($e, $entry) || str_starts_with($e, $label))) {
                $errors[] = $label.': add at least '.$need.' '.str(config("screening.sections.{$section}.entry", 'entry'))->plural($need).' (needed for the searches ordered).';
            }
            if ($rule['max'] && count($entries) > $rule['max']) {
                $errors[] = $label.': add no more than '.$rule['max'].'.';
            }
            $data['entries'][$section] = $entries;
        }

        return [$data, $errors];
    }

    /** One section's values from the file, converted to what the online form sends. */
    private static function input(string $section, array $by, string $prefix): array
    {
        $input = [];
        foreach (config("screening.section_fields.{$section}") as $key => $field) {
            if (! array_key_exists($prefix.$key, $by)) {
                continue;
            }
            $value = trim((string) $by[$prefix.$key]);
            switch ($field['type']) {
                case 'yes_no':
                    $value = $value === '' ? '' : (in_array(mb_strtolower($value), ['yes', 'y', 'true', '1'], true) ? 'yes' : 'no');
                    break;
                case 'checkbox':
                    $value = in_array(mb_strtolower($value), ['yes', 'y', 'true', '1', 'x'], true) ? '1' : '0';
                    break;
                case 'country':
                    $value = self::country($value);
                    break;
                case 'date':
                case 'month':
                case 'month_select':
                    $value = self::excelDate($value, $field['type'] === 'date' ? 'date' : 'month');
                    break;
            }
            if ($field['type'] === 'month_select') {
                // The online form sends a month and a year list.
                [$m, $y] = preg_match('/^(\d{1,2})\D+(\d{4})$/', $value, $p) ? [$p[1], $p[2]] : ($value === '' ? ['', ''] : ['', 'x']);
                $input[$key.'_month'] = $m;
                $input[$key.'_year'] = $y;

                continue;
            }
            $input[$key] = $value;
        }

        return $input;
    }

    /** "United States", "usa" or "US" → "US"; empty → "US". */
    private static function country(string $value): string
    {
        if ($value === '') {
            return 'US';
        }
        if (in_array(mb_strtolower($value), ['usa', 'u.s.', 'u.s.a.', 'united states of america', 'america'], true)) {
            return 'US';
        }
        $match = Country::where('code', mb_strtoupper($value))->orWhereRaw('LOWER(name) = ?', [mb_strtolower($value)])->value('code');

        return $match ?? $value;
    }

    /** A date Excel stored as a number (days since 1899-12-30) back to the typed format. */
    private static function excelDate(string $value, string $type): string
    {
        if (preg_match('/^\d{4,6}(\.\d+)?$/', $value) && (float) $value > 1000) {
            $date = Carbon::create(1899, 12, 30)->addDays((int) $value);

            return $date->format($type === 'date' ? DateFormat::php() : DateFormat::monthPhp());
        }

        return $value;
    }
}
