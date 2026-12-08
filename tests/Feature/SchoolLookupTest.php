<?php

namespace Tests\Feature;

use App\Models\ClientUser;
use App\Models\School;
use Database\Seeders\SchoolSeeder;
use Tests\TestCase;

class SchoolLookupTest extends TestCase
{
    public function test_school_search_needs_a_form_session_or_sign_in(): void
    {
        $this->getJson('/lookup/school?q=harvard')->assertForbidden();
    }

    public function test_the_built_in_list_loads_and_suggests_schools(): void
    {
        (new SchoolSeeder)->run();
        $this->assertGreaterThan(40000, School::count());
        $this->assertTrue(School::where('kind', 'high_school')->where('country_code', 'US')->exists());
        $this->assertTrue(School::where('kind', 'college')->where('country_code', '!=', 'US')->exists());

        $user = ClientUser::factory()->create();
        $this->actingAs($user, 'client')->getJson('/lookup/school?q=georgia tech&country=US')->assertOk()
            ->assertJsonPath('results.0.name', 'Georgia Institute of Technology-Main Campus')
            ->assertJsonPath('results.0.city', 'Atlanta')
            ->assertJsonPath('results.0.state', 'GA')
            ->assertJsonPath('results.0.kind', 'College or university');

        // Punctuation does not matter, and city names narrow the search.
        $this->getJson('/lookup/school?q=st. pius x atlanta')->assertJsonPath('results.0.label', 'St Pius X Catholic High School · Atlanta, GA');
        $this->getJson('/lookup/school?q=university of toronto&country=CA')->assertJsonPath('results.0.country_code', 'CA');
        $this->getJson('/lookup/school?q=zzqxv')->assertOk()->assertJsonCount(0, 'results');
        $this->getJson('/lookup/school?q=ab')->assertUnprocessable();

        // Running the seeder again adds nothing.
        $count = School::count();
        (new SchoolSeeder)->run();
        $this->assertSame($count, School::count());
    }
}
