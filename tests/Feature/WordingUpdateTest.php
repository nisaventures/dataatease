<?php

namespace Tests\Feature;

use App\Models\ConsentDocument;
use App\Models\FormTemplate;
use Database\Seeders\ConsentDocumentSeeder;
use Database\Seeders\DefaultFormTemplateSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class WordingUpdateTest extends TestCase
{
    use RefreshDatabase;

    public function test_stored_texts_get_the_new_name_through_new_consent_and_form_versions(): void
    {
        $this->seed([ConsentDocumentSeeder::class, DefaultFormTemplateSeeder::class]);

        // A server installed before this change: old spelling in the consent and the published form.
        $consent = ConsentDocument::where('key', 'fcra_authorization')->firstOrFail();
        $old = $consent->publishVersion('I authorize {company} and its consumer reporting agency, Data@Ease, to obtain a consumer report.', 'Old wording');
        $form = FormTemplate::firstOrFail();
        $form->versions()->create(['version' => 2, 'pages' => $form->snapshotPages(), 'change_note' => 'Old', 'published_at' => now()]);
        $form->pages()->where('type', 'content')->update(['title' => 'Unpublished draft title']);
        DB::table('verification_templates')->update(['body' => "Hello,\nData@Ease is checking.\nLast 4 of SSN: {ssn_last4}\n\nKind regards,\n{staff_name}"]);
        DB::table('products')->insert(['code' => 'LIC', 'name' => 'Professional licence verification', 'category' => 'verification', 'status' => 'active', 'standard_price' => 0, 'created_at' => now(), 'updated_at' => now()]);

        (require database_path('migrations/2026_12_15_000100_rename_to_data_at_ease_and_us_wording.php'))->up();

        $current = $consent->fresh()->currentVersion;
        $this->assertSame($old->version + 1, $current->version);
        $this->assertStringContainsString('agency, Data At Ease, to obtain', $current->body);
        $this->assertStringContainsString('Data@Ease', $old->fresh()->body, 'Earlier versions are never changed.');

        $latest = $form->versions()->first();
        $this->assertSame(3, $latest->version);
        $page = collect($latest->pages)->firstWhere('consent_document_id', $consent->id);
        $this->assertSame($current->id, $page['consent']['version_id']);
        $this->assertSame($current->body, $page['consent']['body']);
        $this->assertNotContains('Unpublished draft title', collect($latest->pages)->pluck('title'), 'Draft changes are not published.');
        $this->assertFalse(collect($latest->pages)->contains(fn ($p) => str_contains(json_encode($p), 'Data@Ease')));

        $body = DB::table('verification_templates')->value('body');
        $this->assertStringContainsString('Data At Ease is checking.', $body);
        $this->assertStringContainsString('Last four digits of SSN:', $body);
        $this->assertStringContainsString('Best regards,', $body);
        $this->assertTrue(DB::table('products')->where('name', 'Professional license verification')->exists());

        // Running it again changes nothing.
        (require database_path('migrations/2026_12_15_000100_rename_to_data_at_ease_and_us_wording.php'))->up();
        $this->assertSame(3, $form->versions()->max('version'));
        $this->assertSame($current->version, $consent->fresh()->currentVersion->version);
    }
}
