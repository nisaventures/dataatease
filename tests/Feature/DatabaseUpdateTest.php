<?php

namespace Tests\Feature;

use App\Models\ClientUser;
use App\Support\SchemaStatus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/** New code uploaded before the database is updated: no 500 error, and the Owner can update from the browser. */
class DatabaseUpdateTest extends TestCase
{
    private function simulateOldDatabase(bool $dropTable = true): void
    {
        // Pretend the system settings migration has not run yet.
        DB::table('migrations')->where('migration', '2026_12_05_000100_create_system_settings_table')->delete();
        if ($dropTable) {
            Schema::dropIfExists('system_settings');
        }
        SchemaStatus::flush();
    }

    public function test_owner_sees_update_page_and_can_update_from_the_browser(): void
    {
        $this->signInStaff();
        $this->simulateOldDatabase();

        $this->get('/ops')->assertStatus(503)->assertSee('Database update needed')->assertSee('Update database now');
        $this->post('/ops/system/update')->assertRedirect('/ops');

        SchemaStatus::flush();
        $this->assertTrue(SchemaStatus::isCurrent());
        $this->assertTrue(Schema::hasTable('system_settings'));
        $this->get('/ops')->assertOk();
        $this->assertDatabaseHas('audit_logs', ['event' => 'database_updated']);
    }

    public function test_others_see_a_friendly_message_and_cannot_update(): void
    {
        $this->simulateOldDatabase(dropTable: false);

        $this->get('/ops/login')->assertOk(); // sign-in keeps working
        $this->actingAs(ClientUser::factory()->create(), 'client')->get('/portal')->assertStatus(503)->assertSee('We are updating Data At Ease')->assertDontSee('Update database now');

        $this->app['auth']->forgetGuards();
        $this->signInStaff('Operations');
        $this->get('/ops')->assertStatus(503)->assertDontSee('Update database now');
        $this->post('/ops/system/update')->assertForbidden();
    }
}
