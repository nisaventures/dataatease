<?php

namespace Tests\Feature;

use App\Support\AssetSync;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

/** An update that replaces only dataatease-app still brings the web folder's styles and scripts up to date. */
class AssetSyncTest extends TestCase
{
    private string $web;

    protected function setUp(): void
    {
        parent::setUp();
        $this->web = sys_get_temp_dir().'/dae-web-'.uniqid();
        File::ensureDirectoryExists($this->web.'/assets/dae');
        File::put($this->web.'/assets/dae/glass.css', '/* old styles */');
        File::put($this->web.'/assets/dae/glass.js', '/* old script */');
        File::put($this->web.'/assets/dae/keep-me.txt', 'not shipped');
        $this->app->usePublicPath($this->web);
        Cache::flush();
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->web);
        parent::tearDown();
    }

    public function test_old_web_assets_are_replaced_on_the_next_page_load(): void
    {
        $this->assertTrue(AssetSync::failed());
        $this->get('/ops/login')->assertOk();

        $this->assertFileEquals(base_path('public/assets/dae/glass.css'), $this->web.'/assets/dae/glass.css');
        $this->assertFileEquals(base_path('public/assets/dae/glass.js'), $this->web.'/assets/dae/glass.js');
        $this->assertFileExists($this->web.'/assets/dae/keep-me.txt'); // nothing is deleted
        $this->assertFalse(AssetSync::failed());
    }

    public function test_owners_are_told_when_the_folder_cannot_be_written(): void
    {
        // A folder where glass.css should be: the copy cannot replace it (works even when running as root).
        File::delete($this->web.'/assets/dae/glass.css');
        File::ensureDirectoryExists($this->web.'/assets/dae/glass.css');
        File::put($this->web.'/assets/dae/glass.css/blocker', 'x');

        $this->signInStaff();
        $this->get('/ops')->assertOk()->assertSee('could not update them itself');
        $this->signInStaff('Operations');
        $this->get('/ops')->assertOk()->assertDontSee('could not update them itself');
    }
}
