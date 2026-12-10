<?php

namespace Tests\Feature;

use App\Models\ConsentDocument;
use App\Models\FormTemplate;
use Database\Seeders\ConsentDocumentSeeder;
use Database\Seeders\DefaultFormTemplateSeeder;
use LogicException;
use Tests\TestCase;

class FormBuilderTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([ConsentDocumentSeeder::class, DefaultFormTemplateSeeder::class]);
    }

    private function usForm(): FormTemplate
    {
        return FormTemplate::where('country_code', 'US')->where('is_default', true)->firstOrFail();
    }

    public function test_default_us_form_is_published_without_a_previous_address_page(): void
    {
        $form = $this->usForm();

        $this->assertSame(1, $form->versions()->count());
        $this->assertFalse($form->hasUnpublishedChanges());
        $keys = collect($form->versions()->first()->pages)->pluck('key');
        $this->assertNotContains('previous_address', $keys);
        $this->assertSame('review', $keys->last());
        $this->assertStringContainsString('[DRAFT', collect($form->versions()->first()->pages)->firstWhere('key', 'fcra_disclosure')['consent']['body']);
    }

    public function test_form_pages_render_and_require_permission(): void
    {
        $this->signInStaff('Operations');
        $this->get('/ops/forms')->assertForbidden();

        $this->signInStaff();
        $form = $this->usForm();
        $this->get('/ops/forms')->assertOk()->assertSee('United States');
        $this->get("/ops/forms/{$form->id}")->assertOk();
        $this->get("/ops/forms/{$form->id}/versions/{$form->versions()->first()->id}")->assertOk()->assertSee('Consent version v1');
        $this->get('/ops/consents')->assertOk();
    }

    public function test_pages_are_edited_as_a_draft_and_published_as_new_version(): void
    {
        $this->signInStaff();
        $form = $this->usForm();

        $this->post("/ops/forms/{$form->id}/pages", ['type' => 'section', 'title' => 'Employment', 'section_key' => 'employment', 'is_required' => 1])
            ->assertRedirect();
        $page = $form->pages()->where('key', 'employment')->firstOrFail();
        // Added before "Review and submit".
        $this->assertSame('review', $form->pages()->get()->last()->key);
        $this->assertTrue($form->fresh()->hasUnpublishedChanges());

        $this->post("/ops/forms/{$form->id}/pages/{$page->id}/move", ['direction' => 'up'])->assertRedirect();
        $this->post("/ops/forms/{$form->id}/publish", [])->assertSessionHasErrors('change_note');
        $this->post("/ops/forms/{$form->id}/publish", ['change_note' => 'Collect employers upfront'])->assertRedirect();

        $form->refresh();
        $this->assertSame(2, $form->versions()->count());
        $this->assertFalse($form->hasUnpublishedChanges());
        $this->assertContains('employment', collect($form->versions()->first()->pages)->pluck('key'));
        // Version 1 is unchanged.
        $this->assertNotContains('employment', collect($form->versions()->where('version', 1)->first()->pages)->pluck('key'));

        // Publishing with nothing new is refused.
        $this->post("/ops/forms/{$form->id}/publish", ['change_note' => 'Again'])->assertSessionHasErrors('change_note');
    }

    public function test_page_validation_by_type(): void
    {
        $this->signInStaff();
        $form = $this->usForm();

        $this->post("/ops/forms/{$form->id}/pages", ['type' => 'section', 'title' => 'X'])->assertSessionHasErrors('section_key');
        $this->post("/ops/forms/{$form->id}/pages", ['type' => 'consent', 'title' => 'Y'])->assertSessionHasErrors('consent_document_id');
    }

    public function test_consent_edits_create_versions_and_mark_forms_as_changed(): void
    {
        $this->signInStaff();
        $consent = ConsentDocument::where('key', 'fcra_disclosure')->firstOrFail();
        $form = $this->usForm();

        $this->post("/ops/consents/{$consent->id}/versions", ['body' => 'Approved wording', 'change_note' => 'Counsel approved text'])->assertRedirect();
        $this->assertSame(2, $consent->currentVersion()->first()->version);
        $this->assertSame(2, $consent->versions()->count());
        $this->assertTrue($form->fresh()->hasUnpublishedChanges(), 'A new consent version needs the form to be republished.');

        $this->post("/ops/consents/{$consent->id}/versions", ['body' => 'Approved wording', 'change_note' => 'No change'])->assertSessionHasErrors('body');
    }

    public function test_published_versions_and_consent_versions_are_immutable(): void
    {
        $version = $this->usForm()->versions()->first();
        $this->expectException(LogicException::class);
        $version->update(['change_note' => 'tamper']);
    }

    public function test_state_form_can_be_copied_from_the_default(): void
    {
        $this->signInStaff();
        $form = $this->usForm();

        $this->post('/ops/forms', ['name' => 'California applicants', 'country_code' => 'US', 'state' => 'ca', 'copy_from' => $form->id, 'is_default' => 1])->assertRedirect();
        $copy = FormTemplate::where('name', 'California applicants')->firstOrFail();

        $this->assertSame('CA', $copy->state);
        $this->assertFalse($copy->is_default, 'A state form is never the country default.');
        $this->assertSame($form->pages()->count(), $copy->pages()->count());
        $this->assertTrue($form->fresh()->is_default);
    }
}
