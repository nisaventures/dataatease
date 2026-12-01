<?php

namespace App\Http\Controllers;

use App\Support\AuthArea;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/** Per-user preferences saved from the interface (currently the light/dark theme). */
class PreferenceController extends Controller
{
    public function theme(Request $request, string $area): Response
    {
        $data = $request->validate(['theme' => ['required', 'in:light,dark']]);

        // The signed-in user of THIS area only (staff on /ops, client on /portal).
        $request->user(AuthArea::make($area)->guard)->forceFill(['theme' => $data['theme']])->save();

        return response()->noContent();
    }
}
