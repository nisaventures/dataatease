<?php

namespace Database\Seeders;

use App\Models\ConsentDocument;
use App\Support\ConsentWording;
use App\Support\Text;
use Illuminate\Database\Seeder;

/**
 * Starting consent texts. DRAFT WORDING ONLY: every text must be replaced
 * with counsel-approved wording in the Operations Console before go-live.
 * Editing creates a new version; applicants keep the version they signed.
 */
class ConsentDocumentSeeder extends Seeder
{
    private const DRAFT = "[DRAFT – replace with counsel-approved wording before go-live]\n\n";

    public function run(): void
    {
        $documents = [
            'fcra_disclosure' => ['Disclosure regarding Employment Screening', 'US', false,
                "{company} may obtain information about you from a consumer reporting agency for employment purposes. This disclosure is provided in a document that consists solely of the disclosure, as required by the Fair Credit Reporting Act (FCRA).\n\nThe consumer reporting agency is Data At Ease. The report may contain information about your character, general reputation, personal characteristics and mode of living."],
            'fcra_authorization' => [ConsentWording::AUTHORIZATION_TITLE, 'US', true,
                'I authorize {company} and its consumer reporting agency, Data At Ease, to obtain a consumer report and/or investigative consumer report about me. I understand that this authorization remains valid for the duration of my application and, where permitted by law, employment.'],
            'state_notices' => ['State law notices', 'US', false,
                'Residents of some states have additional rights. California, Minnesota and Oklahoma applicants may request a free copy of any consumer report obtained about them by checking the box below.'],
            'california_notice' => ['California disclosure (ICRAA)', 'US-CA', false,
                'Under California Civil Code §1786.22 you may view the file maintained about you by the consumer reporting agency during normal business hours, in person, by mail or by telephone, with proper identification.'],
            'credit_authorization' => ['Credit report authorization', 'US', true,
                'I authorize the procurement of a credit report for employment purposes. I understand some states and cities restrict the use of credit history in employment decisions.'],
            'mvr_authorization' => ['Motor vehicle record authorization', 'US', true,
                "I authorize Data At Ease to obtain my motor vehicle record from the issuing state agency, as permitted under the Driver's Privacy Protection Act."],
            'drug_test_consent' => ['Drug test consent', 'US', true,
                'I consent to a drug test by an approved collection site and laboratory, and to release of the result to {company} through Data At Ease.'],
        ];

        foreach ($documents as $key => [$title, $jurisdiction, $signature, $body]) {
            $document = ConsentDocument::updateOrCreate(['key' => $key], [
                'title' => Text::title($title),
                'jurisdiction' => $jurisdiction,
                'requires_signature' => $signature,
                'is_active' => true,
            ]);

            if (! $document->versions()->exists()) {
                // The authorization has the wording supplied by Data At Ease (round 24); the others are drafts.
                $key === 'fcra_authorization'
                    ? $document->publishVersion(ConsentWording::AUTHORIZATION, 'Wording supplied by Data At Ease')
                    : $document->publishVersion(self::DRAFT.$body, 'Initial draft');
            }
        }
    }
}
