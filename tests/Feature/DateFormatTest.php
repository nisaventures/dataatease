<?php

namespace Tests\Feature;

use App\Models\Holiday;
use App\Models\SystemSetting;
use App\Support\DateFormat;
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
        $this->assertSame('1990-04-12', DateFormat::toIso('12/04/1990'));
        $this->assertSame('12/04/1990', DateFormat::display('1990-04-12'));
    }

    public function test_super_admin_changes_the_format_with_a_reason(): void
    {
        $this->signInStaff();

        $this->get('/ops/settings')->assertOk()->assertSee('MM/DD/YYYY')->assertSee('DD/MM/YYYY');
        $this->put('/ops/settings', ['date_format' => 'd/m/Y'])->assertSessionHasErrors('reason');
        $this->put('/ops/settings', ['date_format' => 'd/m/Y', 'reason' => 'Team prefers day first'])->assertRedirect();

        $this->assertSame('d/m/Y', DateFormat::php());
        $this->assertDatabaseHas('audit_logs', ['auditable_type' => 'system_setting', 'reason' => 'Team prefers day first']);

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
}
