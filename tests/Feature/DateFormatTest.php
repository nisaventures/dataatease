<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\Holiday;
use App\Models\SystemSetting;
use App\Support\DateFormat;
use App\Support\Phone;
use App\Support\Ssn;
use Tests\TestCase;

class DateFormatTest extends TestCase
{
    public function test_default_is_month_day_year(): void
    {
        $this->assertSame('m/d/Y', DateFormat::php());
        $this->assertSame('12/31/2026', DateFormat::display('2026-12-31'));
        $this->assertSame('06/2021', DateFormat::displayMonth('2021-06'));
        $this->assertSame('MM/DD/YYYY', DateFormat::placeholder());
    }

    public function test_typed_dates_are_read_strictly_in_the_chosen_format(): void
    {
        $this->assertSame('1990-04-12', DateFormat::toIso('04/12/1990'));
        $this->assertSame('1990-04-05', DateFormat::toIso('4/5/1990'));
        $this->assertSame('1990-04-12', DateFormat::toIso('1990-04-12'), 'ISO is always accepted.');
        $this->assertSame('02/31/2020', DateFormat::toIso('02/31/2020'), 'Impossible dates are left for validation to reject.');
        $this->assertSame('13/01/2020', DateFormat::toIso('13/01/2020'));
        $this->assertSame('2021-06', DateFormat::toIso('06/2021', 'month'));

        SystemSetting::put('date_format', 'd/m/Y');
        $this->assertSame('04/12/1990', DateFormat::display('1990-04-12'), 'A saved old choice is ignored: always MM/DD/YYYY.');
    }

    public function test_settings_page_has_no_date_format_choice(): void
    {
        $this->signInStaff();

        $this->get('/ops/settings')->assertOk()->assertDontSee('Date Format')->assertDontSee('DD/MM/YYYY');
        $this->put('/ops/settings', ['reminder_days' => '2, 5', 'reason' => 'Fewer reminders'])->assertRedirect();
        $this->assertSame('m/d/Y', DateFormat::php());

        $this->signInStaff('Operations');
        $this->get('/ops/settings')->assertForbidden();
    }

    public function test_date_fields_use_the_system_format(): void
    {
        $this->signInStaff();

        $this->get('/ops/holidays?year=2028')->assertSee('placeholder="MM/DD/YYYY"', false)->assertDontSee('type="date" value', false);
        $this->post('/ops/holidays', ['date' => '12/26/2028', 'name' => 'Office closure'])->assertSessionHasNoErrors();
        $this->assertSame('2028-12-26', Holiday::where('name', 'Office closure')->first()->date->toDateString());
        $this->get('/ops/holidays?year=2028')->assertSee('12/26/2028');

        $this->post('/ops/holidays', ['date' => '31/12/2028', 'name' => 'Wrong order'])->assertSessionHasErrors('date');
    }

    public function test_phone_numbers_and_ssns_use_the_us_dash_format(): void
    {
        $cases = [
            '(404) 555-1234' => '404-555-1234',
            '4045551234' => '404-555-1234',
            '+1 404 555 1234' => '+1-404-555-1234',
            '1-404-555-1234' => '+1-404-555-1234',
            '+91 98765 43210' => '+91-987-654-3210',
            '0091 9876543210' => '+91-987-654-3210',
            '404.555.1234 ext 22' => '404-555-1234 ext. 22',
            '555-1234' => '555-1234',
            '020 7946 0958' => '020 7946 0958',
            'call reception' => 'call reception',
        ];
        foreach ($cases as $in => $out) {
            $this->assertSame($out, Phone::format($in), $in);
        }
        $this->assertSame('123-45-6789', Ssn::format('123456789'));
        $this->assertSame('123-45-6789', Ssn::format('123 45 6789'));

        $company = Company::factory()->create(['phone' => '+1 (678) 555 0100']);
        $this->assertSame('+1-678-555-0100', $company->fresh()->phone);
        $this->assertSame('+1-678-555-0100', $company->fresh()->getRawOriginal('phone'));
    }
}
