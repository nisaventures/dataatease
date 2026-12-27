<?php

namespace Tests\Feature;

use App\Models\Product;
use App\Support\Text;
use Database\Seeders\ConsentDocumentSeeder;
use Database\Seeders\ProductCatalogSeeder;
use Tests\TestCase;

/** Which Yes / No answer needs review is set per search; references use the old questionnaire. */
class ResultFormFlagTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([ConsentDocumentSeeder::class, ProductCatalogSeeder::class]);
    }

    public function test_verifications_flag_no_and_record_searches_flag_yes(): void
    {
        $this->assertTrue(Product::where('name', 'Education Verification')->firstOrFail()->foundIsGood());
        $this->assertFalse(Product::where('name', 'County Criminal, 7 Years')->firstOrFail()->foundIsGood());
    }

    public function test_staff_choose_the_answer_that_raises_the_flag(): void
    {
        $this->signInStaff();
        $product = Product::where('name', 'County Criminal, 7 Years')->firstOrFail();
        $field = $product->resultFields()->where('key', 'record_found')->firstOrFail();

        $this->put("/ops/products/{$product->id}/fields/{$field->id}", ['label' => 'Record Found', 'type' => 'yes_no', 'flag' => 'no', 'is_required' => 1])->assertSessionHas('status');
        $this->assertSame('no', $field->fresh()->flagAnswer());
        $this->assertTrue($product->fresh()->foundIsGood());

        // A second flag question replaces the first.
        $this->post("/ops/products/{$product->id}/fields", ['label' => 'Identity confirmed', 'type' => 'yes_no', 'flag' => 'yes'])->assertSessionHas('status');
        $this->assertFalse($field->fresh()->is_record_flag);
        $this->assertSame(1, $product->resultFields()->where('is_record_flag', true)->count());

        $this->get("/ops/products/{$product->id}?tab=results")->assertOk()->assertSee('Flag when the answer is No')->assertSee('Flags Yes');
    }

    public function test_professional_reference_uses_the_previous_systems_questions(): void
    {
        $this->signInStaff();
        $reference = Product::where('code', 'professional_reference_check')->firstOrFail();
        $this->assertSame('questions', $reference->result_layout);
        $this->assertTrue($reference->foundIsGood());
        $this->assertSame('How long have you known the applicant?', $reference->resultFields->firstWhere('key', 'known_for')->label);

        // Questions can be reworded on the Result Form; they keep sentence case.
        $field = $reference->resultFields->firstWhere('key', 'rehire');
        $this->put("/ops/products/{$reference->id}/fields/{$field->id}", ['label' => 'Is the applicant eligible for rehire?', 'type' => 'text', 'flag' => 'none'])->assertSessionHas('status');
        $this->assertSame('Is the applicant eligible for rehire?', $field->fresh()->label);

        $this->put("/ops/products/{$reference->id}/result-layout", ['result_layout' => 'standard'])->assertSessionHas('status');
        $this->assertSame('standard', $reference->fresh()->result_layout);
    }

    public function test_questions_keep_sentence_case(): void
    {
        $this->assertSame("Describe the responsibilities of the applicant's position.", Text::title("Describe the responsibilities of the applicant's position."));
        $this->assertSame('Verified By', Text::title('Verified by'));
    }
}
