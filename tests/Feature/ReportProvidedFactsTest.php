<?php

namespace Tests\Feature;

use App\Models\ApplicantEntry;
use App\Services\Reports;
use Tests\TestCase;

/** Reports show what the applicant gave above what Data At Ease verified (round 26). */
class ReportProvidedFactsTest extends TestCase
{
    public function test_employment_and_education_facts_from_the_applicant(): void
    {
        $reports = app(Reports::class);
        $job = new ApplicantEntry(['section_key' => 'employment', 'data' => [
            'employer' => 'Burger King', 'position' => 'Cashier', 'supervisor' => 'Dana Lee, Manager', 'phone' => '4045551234',
            'line1' => '12 Peachtree St', 'line2' => '', 'city' => 'Atlanta', 'state' => 'GA', 'postal_code' => '30303', 'country_code' => 'US',
            'is_current' => '0', 'start' => '2019-03', 'end' => '2021-08', 'may_contact' => 'yes', 'leaving_reason' => 'Moved to college',
        ]]);
        $facts = $reports->providedFacts($job);
        $this->assertSame(['Employer', 'Job Title', 'Dates of Employment', 'Supervisor', 'Employer Phone', 'Employer Address', 'May We Contact This Employer?', 'Reason for Leaving'], array_keys($facts));
        $this->assertSame('03/2019 – 08/2021', $facts['Dates of Employment']);
        $this->assertSame('12 Peachtree St, Atlanta, Georgia, 30303', $facts['Employer Address']);
        $this->assertSame('Yes', $facts['May We Contact This Employer?']);

        $school = new ApplicantEntry(['section_key' => 'education', 'data' => [
            'institution' => 'University of Central Florida', 'degree' => 'Bachelor of Science (B.S.)', 'major' => '', 'graduated' => 'yes',
            'graduation' => '2010-05', 'start' => '2006-08', 'end' => '2010-05', 'city' => 'Orlando', 'state' => 'FL', 'country_code' => 'US',
        ]]);
        $facts = $reports->providedFacts($school);
        $this->assertArrayNotHasKey('Major / Field of Study', $facts, 'Empty answers are left out.');
        $this->assertSame('Orlando, Florida', $facts['Location']);
        $this->assertSame('Yes', $facts['Graduated']);
        $this->assertSame([], $reports->providedFacts(null));
    }
}
