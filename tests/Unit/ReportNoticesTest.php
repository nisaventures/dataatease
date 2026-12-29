<?php

namespace Tests\Unit;

use App\Support\ReportNotices;
use Illuminate\Support\Collection;
use PHPUnit\Framework\TestCase;

class ReportNoticesTest extends TestCase
{
    private function searches(array $products): Collection
    {
        return collect($products)->map(fn ($p) => (object) ['product' => (object) ['category' => $p[0], 'code' => $p[1], 'name' => $p[2]]]);
    }

    public function test_notices_stack_by_the_searches_in_the_report_and_the_disclaimer_is_always_last(): void
    {
        $labels = fn ($p) => array_column(ReportNotices::for($this->searches($p)), 0);

        $this->assertSame(['DISCLAIMER'], $labels([['verification', 'education_verification', 'Education Verification']]));
        $this->assertSame(['WARNING', 'DISCLAIMER'], $labels([['identity', 'ssn_and_address_trace_7_years', 'SSN and Address Trace, 7 Years']]));
        $this->assertSame(['WARNING', 'DISCLAIMER'], $labels([['identity', 'social_security_number_verification', 'Social Security Number Verification']]));
        $this->assertSame(['CAUTION', 'DISCLAIMER'], $labels([['criminal', 'county_criminal_7_years', 'County Criminal, 7 Years']]));
        $this->assertSame(['DISCLAIMER'], $labels([['criminal', 'county_civil_7_years', 'County Civil, 7 Years']]), 'Civil court searches are not criminal.');
        $this->assertSame(['WARNING', 'CAUTION', 'DISCLAIMER'], $labels([
            ['criminal', 'national_criminal_database', 'National Criminal Database'],
            ['identity', 'ssn_trace_unlimited', 'SSN Trace, Unlimited'],
            ['verification', 'employment_verification', 'Employment Verification'],
        ]));
        $this->assertSame(['DISCLAIMER'], $labels([['identity', 'address_history', 'Address History']]));
    }
}
