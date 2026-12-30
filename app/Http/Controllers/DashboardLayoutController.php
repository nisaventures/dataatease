<?php

namespace App\Http\Controllers;

use App\Support\DashboardLayout;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Saves a person's dashboard layout (round 25). The area ("ops" or "portal") comes from the
 * route default, so each guard only ever changes its own user's layout.
 */
class DashboardLayoutController extends Controller
{
    private function user(Request $request): array
    {
        $area = $request->route('area');
        abort_unless(in_array($area, ['ops', 'portal'], true), 404);
        /** @var Model $user */
        $user = $request->user($area === 'ops' ? 'staff' : 'client');

        return [$area, $user];
    }

    /** From the page (drag, resize, collapse: JSON) or from Customize View (shown widgets and widths). */
    public function update(Request $request): RedirectResponse|JsonResponse
    {
        [$area, $user] = $this->user($request);

        if ($request->boolean('customize')) {
            $data = $request->validate(['shown' => ['array'], 'shown.*' => ['string'], 'cols' => ['array'], 'cols.*' => ['integer', 'between:3,12'], 'order' => ['array'], 'order.*' => ['string']]);
            $shown = $data['shown'] ?? [];
            // The order chosen with the Up and Down buttons (widgets not listed keep their place after them).
            $position = array_flip(array_values($data['order'] ?? []));
            $items = collect(DashboardLayout::for($area, $user))
                ->sortBy(fn ($w) => $position[$w['key']] ?? 1000 + $w['order'])
                ->map(fn ($w) => ['key' => $w['key'], 'hidden' => ! in_array($w['key'], $shown, true), 'cols' => $data['cols'][$w['key']] ?? $w['cols']])
                ->values()->all();
        } else {
            $items = $request->validate([
                'widgets' => ['required', 'array', 'max:30'],
                'widgets.*.key' => ['required', 'string', 'max:40'],
                'widgets.*.cols' => ['nullable', 'integer', 'between:1,12'],
                'widgets.*.height' => ['nullable', 'integer', 'between:0,5000'],
                'widgets.*.collapsed' => ['nullable', 'boolean'],
            ])['widgets'];
        }
        DashboardLayout::save($area, $user, $items);

        if ($request->expectsJson()) {
            return response()->json(['saved' => true]);
        }

        return redirect()->route($area.'.dashboard')->with('status', 'Your dashboard was updated.');
    }

    public function reset(Request $request): RedirectResponse
    {
        [$area, $user] = $this->user($request);
        DashboardLayout::reset($area, $user);

        return redirect()->route($area.'.dashboard')->with('status', 'Your dashboard is back to the standard layout.');
    }
}
