<?php

namespace Tests\Feature;

use App\Services\Application\SectionSchema;
use Illuminate\Support\ViewErrorBag;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class EducationFieldsTest extends TestCase
{
    private function base(array $extra = []): array
    {
        return $extra + ['institution' => 'Stanford University', 'degree' => "Master's Degree", 'city' => 'Stanford', 'state' => 'CA', 'country_code' => 'US', 'graduated' => 'yes', 'graduation_month' => '06', 'graduation_year' => '2015'];
    }

    public function test_degree_is_a_list_and_graduation_date_is_month_and_year(): void
    {
        $schema = new SectionSchema('education');
        $this->assertSame('choice', $schema->fields()['degree']['type']);
        $this->assertContains('Juris Doctor (J.D.)', $schema->fields()['degree']['options']);
        $this->assertSame(['institution', 'degree', 'major', 'graduated', 'graduation'], array_slice(array_keys($schema->fields()), 0, 5), 'Graduation comes right after the degree.');

        $clean = $schema->validate($this->base());
        $this->assertSame("Master's Degree", $clean['degree']);
        $this->assertSame('2015-06', $clean['graduation']);

        foreach ([['degree' => 'Masters'], ['graduation_year' => ''], ['graduation_year' => (string) (now()->year + 1), 'graduation_month' => '01']] as $bad) {
            try {
                $schema->validate($this->base($bad));
                $this->fail('Expected a validation error for '.json_encode($bad));
            } catch (ValidationException $e) {
                $this->assertNotEmpty($e->errors());
            }
        }
        // Not graduated: no date asked.
        $this->assertArrayNotHasKey('graduation', $schema->validate($this->base(['graduated' => 'no', 'graduation_month' => '', 'graduation_year' => ''])));
    }

    public function test_the_fields_render_as_lists(): void
    {
        view()->share('errors', new ViewErrorBag);
        $fields = (new SectionSchema('education'))->fields();
        $degree = view('application._field', ['key' => 'degree', 'field' => $fields['degree'], 'values' => ['degree' => 'Bachelor of Science (B.S.)']])->render();
        $this->assertStringContainsString('<option value="Bachelor of Science (B.S.)" selected', $degree);
        $grad = view('application._field', ['key' => 'graduation', 'field' => $fields['graduation'], 'values' => ['graduation' => '2015-06']])->render();
        $this->assertStringContainsString('name="graduation_month"', $grad);
        $this->assertStringContainsString('<option value="06" selected', $grad);
        $this->assertStringContainsString('<option value="2015" selected', $grad);
        // An answer typed before the list existed stays selectable.
        $old = view('application._field', ['key' => 'degree', 'field' => $fields['degree'], 'values' => ['degree' => 'MBA']])->render();
        $this->assertStringContainsString('<option value="MBA" selected', $old);
    }
}
