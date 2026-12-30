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
 * The application part of the Excel order template (round 25). The client completes the whole
 * application in the file; the order then only needs the signed Disclosure and Authorization. When the client chooses to
 * complete the application in the file, it holds everything the applicant would otherwise
 * enter online: personal details, current address and each section the ordered searches
 * need (several numbered copies of repeatable sections, such as Employer 1, 2 and 3).
 * Values are checked with the same rules as the online form (SectionSchema).
 *
 * Keys in the hidden column: "identity.date_of_birth", "address.line1", "employment.2.start".
 */
final class OrderWorkbook
{
    /**
     * Sections entered as a table, one entry per row, each on its own sheet:
     * section => [sheet name, rows ready to fill].
     */
    public const TABLES = ['employment' => ['Employers', 15], 'education' => ['Schools', 10], 'reference' => ['References', 10], 'licence' => ['Licenses', 10]];

    /** Sections asked once on the main sheet (beyond personal details and current address). */
    public const SINGLE = ['driver_licence'];

    /** Asked only online, never in the file (round 25: the file has the current address only). */
    public const NOT_IN_FILE = ['address_history'];

    /**
     * Fields the file requires beyond the online form's own rules (round 25). A country that is
     * required must be filled in (it no longer falls back to the United States).
     */
    public const REQUIRED_IN_FILE = [
        'address' => ['country_code', 'state'],
        'employment' => ['supervisor', 'country_code', 'state'],
        'education' => ['start', 'state', 'country_code'],
        'licence' => ['country_code', 'state'],
    ];

    /** Personal-details fields asked with the applicant's name (name, email and phone come first). */
    public const IDENTITY = ['date_of_birth', 'national_id'];

    public static function sections(): array
    {
        return collect(config('screening.sections'))->keys()
            ->reject(fn ($k) => in_array($k, ['identity', 'address', 'documents'], true))->values()->all();
    }

    /** Personal-details rows for the Applicant part of the main sheet (Middle Name sits between First and Last Name). */
    public static function identityRows(array $values = [], ?array $keys = null): array
    {
        return array_map(fn ($key) => self::fieldRow('identity', $key, config("screening.section_fields.identity.{$key}"), 'identity.'.$key, '', $values), $keys ?? self::IDENTITY);
    }

    /** True when the file requires this field. */
    private static function requiredInFile(string $section, string $key, array $field): bool
    {
        return in_array($key, self::REQUIRED_IN_FILE[$section] ?? [], true)
            || ((bool) ($field['required'] ?? false) && ! isset($field['show_when']) && ! isset($field['default']));
    }

    /** Problems for file-required fields left empty (checked on the raw values, before any default). */
    private static function missingInFile(string $section, array $raw, string $label): array
    {
        $errors = [];
        foreach (self::REQUIRED_IN_FILE[$section] ?? [] as $key) {
            if (trim((string) ($raw[$key] ?? '')) === '') {
                $errors[] = $label.': '.config("screening.section_fields.{$section}.{$key}.label").': This field is required.';
            }
        }

        return $errors;
    }

    /** Main-sheet rows after the searches: current address, previous address, driver's license, and where the tables are. */
    public static function rows(array $values = []): array
    {
        $needs = self::productsBySection();
        $rows = [['cells' => ['Current Address'], 'style' => 'section']];
        foreach (config('screening.section_fields.address') as $key => $field) {
            $rows[] = self::fieldRow('address', $key, $field, 'address.'.$key, '', $values);
        }
        foreach (self::SINGLE as $section) {
            $for = $needs[$section] ?? [];
            $rows[] = ['cells' => [$section === 'address_history' ? 'Previous Address' : config("screening.sections.{$section}.label")], 'style' => 'section'];
            $rows[] = ['cells' => [$for ? 'Needed for: '.implode(', ', $for).'. Leave it empty if you did not order these.' : 'Not needed for any of the current searches. Leave it empty.'], 'style' => 'note'];
            foreach (config("screening.section_fields.{$section}") as $key => $field) {
                $rows[] = self::fieldRow($section, $key, $field, "{$section}.{$key}", '', $values);
            }
        }
        $rows[] = ['cells' => ['Employers, Schools, References and Licenses'], 'style' => 'section'];
        $rows[] = ['cells' => ['Use the tabs at the bottom of this file: '.implode(', ', array_column(self::TABLES, 0)).'. One per row; add as many rows as you need.'], 'style' => 'note'];

        return $rows;
    }

    /** The extra sheets: one row per employer, school, reference or license. */
    public static function tables(array $values = []): array
    {
        $needs = self::productsBySection();
        $tables = [];
        foreach (self::TABLES as $section => [$name, $ready]) {
            $entry = config("screening.sections.{$section}.entry");
            $for = $needs[$section] ?? [];
            $columns = [];
            foreach (config("screening.section_fields.{$section}") as $key => $field) {
                $row = self::fieldRow($section, $key, $field, $key, '', []);
                $columns[] = ['key' => $key, 'label' => $field['label'], 'required' => str_ends_with($row['cells'][0], ' *'), 'help' => $row['cells'][2], 'list' => $row['list'],
                    'width' => in_array($field['type'], ['textarea', 'address_line1', 'school'], true) || in_array($key, ['employer', 'institution', 'degree'], true) ? 30 : 20];
            }
            $tables[] = [
                'name' => $name, 'section' => $section, 'columns' => $columns, 'rows' => $ready, 'values' => $values[$section] ?? [],
                'title' => config("screening.sections.{$section}.label"),
                'note' => 'One '.$entry.' per row, starting with row 1. Need more than '.$ready.'? Keep typing in the rows below. '
                    .($for ? 'Needed for: '.implode(', ', $for).'.' : 'Not needed for any of the current searches.').' Leave this sheet empty if you did not order these searches.',
            ];
        }

        return $tables;
    }

    private static function fieldRow(string $section, string $key, array $field, string $id, string $prefix, array $values): array
    {
        // Fields that fall back to a default (Country: United States) carry no star, unless the file requires them.
        $required = self::requiredInFile($section, $key, $field);
        $help = match ($field['type']) {
            'date' => 'Format: '.DateFormat::placeholder('date').'.',
            'month', 'month_select' => 'Format: '.DateFormat::placeholder('month').'.',
            'national_id' => '9 digits, for example 123-45-6789.',
            'country' => in_array($key, self::REQUIRED_IN_FILE[$section] ?? [], true) ? 'Country name or 2-letter code, for example United States or US.' : 'Country name or 2-letter code. Empty means United States.',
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
     * @param  array<string, string>  $by  main-sheet values by hidden key
     * @param  array<string, string|null>  $applicant  first_name, last_name, email and phone from the top of the file
     * @param  array<string, list<array<string, string>>>  $tables  rows from the table sheets, by section
     * @return array{0: array{identity: array, address: array, entries: array<string, list<array>>}, 1: list<string>}
     */
    public static function read(array $by, array $applicant, array $productIds, array $tables = []): array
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
        $isEmpty = fn (array $input) => ! array_filter($input, fn ($v) => $v !== '' && $v !== null && $v !== '0' && $v !== 'no' && $v !== 'US');

        $identity = self::input('identity', $by, 'identity.') + array_filter([
            'first_name' => $applicant['first_name'] ?? null, 'last_name' => $applicant['last_name'] ?? null,
            'email' => $applicant['email'] ?? null, 'phone' => $applicant['phone'] ?? null,
        ], fn ($v) => $v !== null);
        $data['identity'] = $check('identity', $identity, 'Personal Details') ?? [];
        $raw = fn (string $prefix) => collect($by)->filter(fn ($v, $k) => str_starts_with((string) $k, $prefix))->keyBy(fn ($v, $k) => substr((string) $k, strlen($prefix)))->all();
        $missing = self::missingInFile('address', $raw('address.'), 'Current Address');
        $errors = array_merge($errors, $missing);
        $data['address'] = $check('address', self::input('address', $by, 'address.'), 'Current Address') ?? [];

        foreach (self::requirements($productIds) as $section => $rule) {
            if (in_array($section, ['identity', 'address', 'documents'], true) || in_array($section, self::NOT_IN_FILE, true)) {
                continue;
            }
            $label = config("screening.sections.{$section}.label");
            $entry = ucfirst(config("screening.sections.{$section}.entry", $label));
            $before = count($errors);
            $entries = [];
            if (isset(self::TABLES[$section])) {
                foreach ($tables[$section] ?? [] as $n => $row) {
                    $input = self::input($section, $row, '');
                    if ($isEmpty($input)) {
                        continue;
                    }
                    $where = self::TABLES[$section][0].', row '.($row['_row'] ?? $n + 1);
                    $missing = self::missingInFile($section, $row, $where);
                    $errors = array_merge($errors, $missing);
                    if (($clean = $check($section, $input, $where)) && ! $missing) {
                        $entries[] = $clean;
                    }
                }
            } else {
                $input = self::input($section, $by, $section.'.');
                if (! $isEmpty($input) && ($clean = $check($section, $input, $label))) {
                    $entries[] = $clean;
                }
            }
            $need = max(1, $rule['min']);
            if (count($entries) < $need && count($errors) === $before) {
                $where = isset(self::TABLES[$section]) ? ' on the '.self::TABLES[$section][0].' sheet' : '';
                $errors[] = $label.': add at least '.$need.' '.str(config("screening.sections.{$section}.entry", 'entry'))->plural($need).$where.' (needed for the searches ordered).';
            }
            if ($rule['max'] && count($entries) > $rule['max']) {
                $errors[] = $label.': add no more than '.$rule['max'].'.';
            }
            $data['entries'][$section] = $entries;
        }

        return [$data, $errors];
    }

    /**
     * Rows of the table sheets, by section: [section => [[key => value], …]] (empty rows skipped).
     *
     * @param  array<string, array<int, array<string, string>>>  $sheets  SimpleXlsx::readAll()
     */
    public static function tableRows(array $sheets): array
    {
        $out = [];
        foreach ($sheets as $rows) {
            $marker = $rows[1]['A'] ?? '';
            if (! str_starts_with($marker, '@') || ! isset(self::TABLES[substr($marker, 1)])) {
                continue;
            }
            $keys = array_filter(array_diff_key($rows[1], ['A' => true]));
            $section = substr($marker, 1);
            $out[$section] = [];
            foreach ($rows as $r => $cells) {
                if ($r < 6) {
                    continue;
                }
                $entry = [];
                foreach ($keys as $col => $key) {
                    $entry[$key] = trim((string) ($cells[$col] ?? ''));
                }
                if (array_filter($entry, fn ($v) => $v !== '')) {
                    $out[$section][] = $entry + ['_row' => $r - 5];
                }
            }
        }

        return $out;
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
