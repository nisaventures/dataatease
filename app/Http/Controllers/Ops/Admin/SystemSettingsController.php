<?php

namespace App\Http\Controllers\Ops\Admin;

use App\Http\Controllers\Controller;
use App\Models\SystemSetting;
use App\Support\Audit;
use App\Support\DateFormat;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** Platform-wide settings managed by Super Admin. */
class SystemSettingsController extends Controller
{
    public function index(): View
    {
        return view('ops.settings.index', [
            'dateFormat' => DateFormat::php(),
            'example' => now()->setDate(now()->year, 12, 31),
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'date_format' => ['required', Rule::in(array_keys(DateFormat::OPTIONS))],
            'reason' => ['required', 'string', 'min:5', 'max:500'],
        ]);

        if ($data['date_format'] !== DateFormat::php()) {
            Audit::withReason($data['reason'], fn () => SystemSetting::put('date_format', $data['date_format']));
        }

        return to_route('ops.settings.index')->with('status', 'Settings saved. Dates now show as '.DateFormat::placeholder().'.');
    }
}
