<?php

namespace Tests\Feature;

use App\Models\ClientUser;
use App\Models\PostalCode;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class AddressLookupTest extends TestCase
{
    public function test_lookups_need_a_form_session_or_signed_in_user(): void
    {
        $this->getJson('/lookup/postal-code?code=30303')->assertForbidden();
        $this->getJson('/lookup/address?q=100 Peachtree')->assertForbidden();
    }

    public function test_us_zip_code_fills_city_and_state_from_the_built_in_table(): void
    {
        PostalCode::create(['country_code' => 'US', 'postal_code' => '30303', 'place' => 'Atlanta', 'state_code' => 'GA', 'state_name' => 'Georgia']);
        Http::fake();

        $this->actingAs(ClientUser::factory()->create(), 'client')
            ->getJson('/lookup/postal-code?code=30303-1234&country=US')
            ->assertOk()->assertJson(['found' => true, 'city' => 'Atlanta', 'state' => 'GA', 'source' => 'built-in']);

        Http::assertNothingSent();
    }

    public function test_postal_code_falls_back_to_geoapify_when_configured(): void
    {
        config(['services.geoapify.key' => 'test-key']);
        Http::fake(['api.geoapify.com/*' => Http::response(['results' => [['formatted' => 'London', 'city' => 'London', 'state' => 'England', 'postcode' => 'SW1A 1AA', 'country_code' => 'gb']]])]);

        $this->actingAs(ClientUser::factory()->create(), 'client')
            ->getJson('/lookup/postal-code?code=SW1A 1AA&country=GB')
            ->assertOk()->assertJson(['found' => true, 'city' => 'London', 'source' => 'geoapify']);
    }

    public function test_address_autocomplete_proxies_geoapify_and_keeps_the_key_on_the_server(): void
    {
        config(['services.geoapify.key' => 'secret-key']);
        Http::fake(['api.geoapify.com/*' => Http::response(['results' => [[
            'formatted' => '100 Peachtree Street Northwest, Atlanta, GA 30303, United States of America',
            'housenumber' => '100', 'street' => 'Peachtree Street Northwest', 'city' => 'Atlanta',
            'state' => 'Georgia', 'state_code' => 'GA', 'postcode' => '30303', 'country_code' => 'us',
        ]]])]);

        $response = $this->actingAs(ClientUser::factory()->create(), 'client')->getJson('/lookup/address?q=100 Peachtree&country=US');

        $response->assertOk()->assertJsonPath('results.0.line1', '100 Peachtree Street Northwest')
            ->assertJsonPath('results.0.state_code', 'GA')->assertJsonPath('results.0.country_code', 'US');
        $this->assertStringNotContainsString('secret-key', $response->getContent());
        Http::assertSent(fn ($request) => str_contains($request->url(), 'apiKey=secret-key') && str_contains($request->url(), 'countrycode%3Aus'));
    }

    public function test_autocomplete_is_simply_off_without_a_key(): void
    {
        config(['services.geoapify.key' => null]);
        Http::fake();

        $this->actingAs(ClientUser::factory()->create(), 'client')->getJson('/lookup/address?q=100 Peachtree')
            ->assertOk()->assertJson(['enabled' => false, 'results' => []]);
        Http::assertNothingSent();
    }
}
