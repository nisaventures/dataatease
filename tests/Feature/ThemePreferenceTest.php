<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\ClientUser;
use Tests\TestCase;

class ThemePreferenceTest extends TestCase
{
    public function test_staff_theme_is_saved_and_rendered_from_the_database(): void
    {
        $staff = $this->signInStaff();

        $this->get('/ops')->assertSee('<html lang="en" data-theme="dark">', false)->assertSee('name="dae-theme-endpoint"', false);

        $this->putJson('/ops/preferences/theme', ['theme' => 'light'])->assertNoContent();
        $this->assertSame('light', $staff->fresh()->theme);
        $this->get('/ops')->assertSee('<html lang="en" data-theme="light">', false)->assertSee('<meta name="dae-theme" content="light">', false);

        $this->putJson('/ops/preferences/theme', ['theme' => 'dark'])->assertNoContent();
        $this->assertSame('dark', $staff->fresh()->theme);
        $this->assertSame(0, AuditLog::where('event', 'updated')->where('auditable_type', 'staff_user')->count(), 'Theme changes are not audit events.');
    }

    public function test_client_theme_is_saved_per_user(): void
    {
        $client = ClientUser::factory()->create();
        $other = ClientUser::factory()->for($client->company)->create(['theme' => 'dark']);

        $this->actingAs($client, 'client')->putJson('/portal/preferences/theme', ['theme' => 'light'])->assertNoContent();
        $this->get('/portal')->assertSee('<html lang="en" data-theme="light">', false);

        $this->assertSame('light', $client->fresh()->theme);
        $this->assertSame('dark', $other->fresh()->theme);
    }

    public function test_theme_endpoint_validates_and_requires_the_right_area(): void
    {
        $client = ClientUser::factory()->create();

        $this->actingAs($client, 'client')->putJson('/portal/preferences/theme', ['theme' => 'purple'])->assertUnprocessable();
        $this->actingAs($client, 'client')->putJson('/ops/preferences/theme', ['theme' => 'light'])->assertUnauthorized();
    }
}
