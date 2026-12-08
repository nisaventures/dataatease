<?php

namespace App\Http\Controllers\Ops\Admin;

use App\Http\Controllers\Controller;
use App\Models\SystemSetting;
use App\Support\Audit;
use App\Support\DateFormat;
use App\Support\Features;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** Platform-wide settings managed by Super Admin. */
class SystemSettingsController extends Controller
{
    public function index(): View
    {
        $lastRun = Cache::get('scheduler:last-run');

        return view('ops.settings.index', [
            'dateFormat' => DateFormat::php(),
            'example' => now()->setDate(now()->year, 12, 31),
            'reminderDays' => implode(', ', (array) SystemSetting::get('reminder_days', config('notifications.reminder_days'))),
            'opsMailbox' => SystemSetting::get('ops_mailbox'),
            'clientMessages' => Features::clientMessages(),
            'schedulerLastRun' => $lastRun ? CarbonImmutable::parse($lastRun) : null,
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'date_format' => ['required', Rule::in(array_keys(DateFormat::OPTIONS))],
            'reminder_days' => ['nullable', 'string', 'max:60', 'regex:/^\s*(\d{1,2}\s*(,\s*\d{1,2}\s*)*)?$/'],
            'ops_mailbox' => ['nullable', 'email', 'max:255'],
            'client_messages' => ['nullable', 'boolean'],
            'reason' => ['required', 'string', 'min:5', 'max:500'],
        ], ['reminder_days.regex' => 'List days as numbers separated by commas, for example, 2, 5, 9. Leave empty to switch reminders off.']);

        $days = collect(explode(',', (string) ($data['reminder_days'] ?? '')))->map(fn ($d) => (int) trim($d))->filter(fn ($d) => $d > 0 && $d < 60)->unique()->sort()->values()->all();

        Audit::withReason($data['reason'], function () use ($data, $days, $request) {
            if ($data['date_format'] !== DateFormat::php()) {
                SystemSetting::put('date_format', $data['date_format']);
            }
            if ($days !== (array) SystemSetting::get('reminder_days', config('notifications.reminder_days'))) {
                SystemSetting::put('reminder_days', $days);
            }
            if ($request->boolean('client_messages') !== Features::clientMessages()) {
                SystemSetting::put('client_messages', $request->boolean('client_messages'));
            }
            if (($data['ops_mailbox'] ?? null) !== SystemSetting::get('ops_mailbox')) {
                SystemSetting::put('ops_mailbox', $data['ops_mailbox'] ?? null);
            }
        });

        return to_route('ops.settings.index')->with('status', 'Settings saved.');
    }
}
