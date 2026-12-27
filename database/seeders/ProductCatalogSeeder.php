<?php

namespace Database\Seeders;

use App\Models\ConsentDocument;
use App\Models\Product;
use App\Support\ReferenceQuestions;
use App\Support\Text;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

/**
 * The 67 searches of the legacy system, mapped onto the configurable
 * catalogue. legacy_id keeps the old product.product_id for the data
 * migration (Part 8). Standard prices are left empty because the old
 * rates were never maintained; set them in the Operations Console.
 */
class ProductCatalogSeeder extends Seeder
{
    /** legacy id => [name, category, status, source url] */
    private const PRODUCTS = [
        1 => ['Professional reference check', 'verification'],
        2 => ['Education verification', 'verification'],
        3 => ['Employment verification', 'verification'],
        5 => ['OIG exclusion list (LEIE)', 'sanctions', 'active', 'https://exclusions.oig.hhs.gov/'],
        6 => ['SAM.gov exclusions', 'sanctions', 'active', 'https://sam.gov/search/'],
        7 => ['National sex offender registry', 'registry', 'active', 'https://www.nsopw.gov/'],
        8 => ['OFAC sanctions list', 'sanctions', 'active', 'https://sanctionssearch.ofac.treas.gov/'],
        9 => ['NY OMIG exclusion list', 'sanctions', 'active', 'https://apps.omig.ny.gov/exclusions/ex_search.aspx'],
        10 => ['Social Security number verification', 'identity', 'retired'],
        11 => ['SSN and address trace, 7 years', 'identity'],
        12 => ['FDA debarment list', 'sanctions', 'active', 'https://www.fda.gov/inspections-compliance-enforcement-and-criminal-investigations/compliance-actions-and-activities/fda-debarment-list-drug-product-applications'],
        13 => ['Global security watch list', 'registry', 'retired'],
        14 => ['FBI most wanted list', 'registry'],
        15 => ['Global terrorist watch list', 'registry'],
        16 => ['Terrorist exclusion list', 'registry'],
        17 => ['Professional license verification', 'verification'],
        18 => ['County criminal, 7 years', 'criminal'],
        19 => ['State criminal, 7 years', 'criminal'],
        20 => ['Federal criminal, 7 years', 'criminal'],
        21 => ['FACIS level 3', 'sanctions'],
        22 => ['National criminal database', 'criminal'],
        23 => ['DEA most wanted', 'registry'],
        24 => ['Nationwide wants and warrants', 'criminal'],
        25 => ['County civil, 7 years', 'criminal'],
        26 => ['FACIS level 1', 'sanctions'],
        27 => ['FACIS level 2', 'sanctions'],
        28 => ['Federal civil, 7 years', 'criminal'],
        29 => ['Global blacklist', 'registry'],
        30 => ['US Dept. of Commerce denied parties list', 'sanctions'],
        31 => ['US Dept. of Health and Human Services', 'sanctions'],
        32 => ['Motor vehicle record (MVR)', 'identity'],
        33 => ['California Medi-Cal suspended and ineligible list', 'sanctions'],
        34 => ['International criminal verification', 'criminal'],
        35 => ['Address history', 'identity', 'retired'],
        36 => ['Pennsylvania criminal history (PATCH)', 'criminal'],
        37 => ['Pennsylvania child abuse history', 'registry'],
        38 => ['County criminal, 10 years', 'criminal'],
        39 => ['State criminal, 10 years', 'criminal'],
        40 => ['Federal criminal, 10 years', 'criminal'],
        41 => ['County civil, 10 years', 'criminal'],
        42 => ['Federal civil, 10 years', 'criminal'],
        43 => ['National criminal, 10 years', 'criminal'],
        44 => ['County criminal, 5 years', 'criminal'],
        45 => ['Federal criminal, 5 years', 'criminal'],
        46 => ['State criminal, 5 years', 'criminal'],
        47 => ['Federal civil, unlimited', 'criminal'],
        48 => ['County criminal, unlimited', 'criminal'],
        49 => ['Federal criminal, unlimited', 'criminal'],
        50 => ['County civil, unlimited', 'criminal'],
        51 => ['National criminal, unlimited', 'criminal'],
        52 => ['SSN and address trace, 10 years', 'identity'],
        53 => ['Healthcare sanctions search', 'sanctions'],
        54 => ['Kentucky child abuse search', 'registry'],
        55 => ['New York State sex offender registry', 'registry'],
        56 => ['FHFA suspended counterparty search', 'sanctions'],
        57 => ['Elder abuse search', 'registry'],
        58 => ['Credit report', 'credit'],
        59 => ['Illinois child abuse registry (CANTS)', 'registry'],
        60 => ['Managed adjudication', 'other'],
        61 => ['SSN trace, unlimited', 'identity'],
        62 => ['Statewide criminal, unlimited', 'criminal'],
        63 => ['Missouri employee disqualification list (EDL)', 'registry'],
        64 => ['Social media and news media search', 'other'],
        65 => ['5-panel drug test', 'drug'],
        66 => ['7-panel drug test', 'drug'],
        67 => ['9-panel drug test', 'drug'],
        68 => ['10-panel drug test', 'drug'],
    ];

    /** Legacy ids whose search needs applicant information beyond identity. */
    private const REQUIREMENTS = [
        1 => ['reference', 2, null, null],
        2 => ['education', 1, null, null],
        3 => ['employment', 1, null, 7],
        17 => ['licence', 1, null, null],
        32 => ['driver_licence', 1, 1, null],
        35 => ['address_history', 1, null, 7],
    ];

    private const VERIFICATIONS = [1, 2, 3, 17];

    /** Extra consents by legacy id. */
    private const CONSENTS = [
        32 => 'mvr_authorization',
        58 => 'credit_authorization',
        65 => 'drug_test_consent', 66 => 'drug_test_consent', 67 => 'drug_test_consent', 68 => 'drug_test_consent',
    ];

    public function run(): void
    {
        $consents = ConsentDocument::pluck('id', 'key');
        $sort = 0;

        foreach (self::PRODUCTS as $legacyId => $row) {
            [$name, $category, $status, $url] = $row + [2 => 'active', 3 => null];
            $sort += 10;

            $product = Product::updateOrCreate(['legacy_id' => $legacyId], [
                'code' => Str::slug($name, '_'),
                'name' => Text::title($name),
                'category' => $category,
                'status' => $status,
                'per_entry' => in_array($legacyId, self::VERIFICATIONS, true),
                'result_layout' => in_array($legacyId, [1, 2, 3], true) ? 'questions' : 'standard',
                'source_url' => $url,
                'standard_price' => null,
                'currency' => config('screening.currency'),
                'sort' => $sort,
            ]);

            if ($req = self::REQUIREMENTS[$legacyId] ?? null) {
                $product->requirements()->updateOrCreate(['section_key' => $req[0]], [
                    'min_entries' => $req[1], 'max_entries' => $req[2], 'years_history' => $req[3],
                ]);
            }

            foreach ($this->resultFields($legacyId, $category) as $i => $field) {
                $product->resultFields()->updateOrCreate(['key' => $field['key']], $field + ['sort' => ($i + 1) * 10]);
            }

            $consentIds = $consents->only(array_filter(['fcra_disclosure', 'fcra_authorization', self::CONSENTS[$legacyId] ?? null]))->values();
            $product->consents()->sync($consentIds);
        }
    }

    private function resultFields(int $legacyId, string $category): array
    {
        if ($legacyId === 1) {
            return ReferenceQuestions::resultFields();
        }
        if ($legacyId === 2) {
            return ReferenceQuestions::resultFields(ReferenceQuestions::EDUCATION);
        }
        if ($legacyId === 3) {
            return ReferenceQuestions::resultFields(ReferenceQuestions::EMPLOYMENT);
        }
        if (in_array($legacyId, self::VERIFICATIONS, true)) {
            return [
                ['key' => 'outcome', 'label' => 'Outcome', 'type' => 'select', 'is_required' => true, 'is_record_flag' => false,
                    'options' => ['Verified', 'Verified with discrepancy', 'Unable to verify']],
                ['key' => 'discrepancy', 'label' => 'Record Found', 'type' => 'yes_no', 'is_required' => true, 'is_record_flag' => true, 'flag_when' => 'no'],
                ['key' => 'verified_by', 'label' => 'Verified By (Name and Title)', 'type' => 'text', 'is_required' => false, 'is_record_flag' => false],
                ['key' => 'details', 'label' => 'Details', 'type' => 'textarea', 'is_required' => false, 'is_record_flag' => false],
                ['key' => 'comment', 'label' => 'Comment', 'type' => 'textarea', 'is_required' => false, 'is_record_flag' => false],
            ];
        }

        $fields = [
            ['key' => 'record_found', 'label' => 'Record Found', 'type' => 'yes_no', 'is_required' => true, 'is_record_flag' => true],
            ['key' => 'details', 'label' => 'Details', 'type' => 'textarea', 'is_required' => false, 'is_record_flag' => false],
            ['key' => 'comment', 'label' => 'Comment', 'type' => 'textarea', 'is_required' => false, 'is_record_flag' => false],
        ];

        if ($category === 'drug') {
            $fields[0] = ['key' => 'result', 'label' => 'Result', 'type' => 'select', 'is_required' => true, 'is_record_flag' => false,
                'options' => ['Negative', 'Positive', 'Dilute', 'Cancelled']];
            $fields[] = ['key' => 'positive', 'label' => 'Non-Negative Result', 'type' => 'yes_no', 'is_required' => true, 'is_record_flag' => true];
            $fields[] = ['key' => 'collected_on', 'label' => 'Collection Date', 'type' => 'date', 'is_required' => false, 'is_record_flag' => false];
        }

        return $fields;
    }
}
