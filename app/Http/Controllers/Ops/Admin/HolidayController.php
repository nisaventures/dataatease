<?php

namespace App\Http\Controllers\Ops\Admin;

use App\Http\Controllers\Controller;
use App\Models\Holiday;
use App\Support\DateFormat;
use Database\Seeders\HolidaySeeder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Non-working days excluded from the internal business-day counter. */
class HolidayController extends Controller
{
    public function index(Request $request): View
    {
        $year = (int) $request->query('year', now()->year);
        $year = max(2000, min(2100, $year));

        return view('ops.holidays.index', [
            'year' => $year,
            'holidays' => Holiday::whereYear('date', $year)->orderBy('date')->get(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $request->merge(['date' => DateFormat::toIso($request->input('date'))]);
        $data = $request->validate([
            'date' => ['required', 'date', 'unique:holidays,date'],
            'name' => ['required', 'string', 'max:120'],
        ], ['date.unique' => 'That date is already a holiday.', 'date.date' => 'Enter the date as '.DateFormat::placeholder().'.']);

        $holiday = Holiday::create($data);

        return to_route('ops.holidays.index', ['year' => $holiday->date->year])->with('status', "{$holiday->name} added.");
    }

    /** Add the US federal holidays (observed dates) for a year. */
    public function addFederal(Request $request): RedirectResponse
    {
        $year = $request->validate(['year' => ['required', 'integer', 'between:2000,2100']])['year'];
        $added = 0;

        foreach (HolidaySeeder::federalHolidays((int) $year) as $date => $name) {
            $added += (int) Holiday::firstOrCreate(['date' => $date], ['name' => $name])->wasRecentlyCreated;
        }

        return to_route('ops.holidays.index', ['year' => $year])->with('status', "{$added} US federal holidays added for {$year}.");
    }

    public function destroy(Holiday $holiday): RedirectResponse
    {
        $holiday->delete();

        return to_route('ops.holidays.index', ['year' => $holiday->date->year])->with('status', "{$holiday->name} removed.");
    }
}
