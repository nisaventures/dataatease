<?php

namespace Database\Seeders;

use App\Models\ConsentDocument;
use App\Models\FormTemplate;
use Illuminate\Database\Seeder;

/**
 * Default United States applicant form, published as version 1.
 * There is intentionally no previous-address page (review note 5).
 */
class DefaultFormTemplateSeeder extends Seeder
{
    public function run(): void
    {
        $consent = ConsentDocument::pluck('id', 'key');

        $template = FormTemplate::firstOrCreate(
            ['country_code' => 'US', 'state' => null, 'company_id' => null, 'is_default' => true],
            ['name' => 'United States – standard', 'is_active' => true],
        );

        if ($template->pages()->exists()) {
            return;
        }

        $pages = [
            ['welcome', 'content', 'Welcome', 'You have been asked to complete an Employment Screening for {company}. It takes about 10 minutes. Your answers are saved as you go.', null, null, [], false],
            ['personal_details', 'section', 'Personal details', null, 'identity', null, [], false],
            ['current_address', 'section', 'Current address', null, 'address', null, [], false],
            ['fcra_disclosure', 'consent', 'Disclosure', null, null, 'fcra_disclosure', [], false],
            ['authorization', 'signature', 'Authorization and e-signature', null, null, 'fcra_authorization', [], true],
            ['state_notices', 'consent', 'State notices', null, null, 'state_notices', ['copy_request_states' => ['CA', 'MN', 'OK']], false],
            ['california_notice', 'consent', 'California notice', null, null, 'california_notice', ['show_for_states' => ['CA']], false],
            ['searches', 'product_sections', 'Information for your searches', 'Only the sections the ordered searches need are shown.', null, null, [], false],
            ['documents', 'documents', 'Identity documents', 'Upload a clear photo of a government-issued photo ID.', 'documents', null, ['required' => false], false],
            ['review', 'review', 'Review and submit', null, null, null, [], false],
        ];

        foreach ($pages as $i => [$key, $type, $title, $body, $section, $consentKey, $settings, $applicantOnly]) {
            $template->pages()->create([
                'key' => $key, 'type' => $type, 'title' => $title, 'body' => $body,
                'section_key' => $section, 'consent_document_id' => $consentKey ? $consent[$consentKey] ?? null : null,
                'settings' => $settings ?: null, 'applicant_only' => $applicantOnly,
                'is_required' => $type !== 'documents', 'sort' => ($i + 1) * 10,
            ]);
        }

        $template->versions()->create([
            'version' => 1,
            'pages' => $template->snapshotPages(),
            'change_note' => 'Initial version',
            'published_at' => now(),
        ]);
    }
}
