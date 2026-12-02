<?php

namespace App\Http\Controllers\Ops;

use App\Http\Controllers\Controller;
use App\Support\Audit;
use App\Support\SchemaStatus;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Throwable;

/** Applies pending database updates from the browser (Owner only), for hosting without a terminal. */
class SystemUpdateController extends Controller
{
    public function update(Request $request): RedirectResponse
    {
        abort_unless($request->user('staff')?->hasRole('Owner', 'staff'), 403);
        $pending = SchemaStatus::pending();

        try {
            Artisan::call('migrate', ['--force' => true]);
            Artisan::call('dae:sync-roles');
            Artisan::call('optimize:clear');
        } catch (Throwable $e) {
            report($e);

            return back()->with('warning', 'The update stopped: '.mb_substr($e->getMessage(), 0, 300));
        }

        SchemaStatus::flush();
        Audit::event('database_updated', null, ['migrations' => $pending]);

        return redirect()->route('ops.dashboard')->with('status', 'Database updated ('.count($pending).' '.str('step')->plural(count($pending)).'). Everything is ready.');
    }
}
