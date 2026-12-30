<?php

namespace App\Http\Controllers\Portal;

use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * The client's team, view only (round 22): Data At Ease creates, changes and
 * deactivates client users in the Operations Console (Clients > Users).
 * The list is scoped to the signed-in user's company.
 */
class TeamController extends Controller
{
    public function index(Request $request): View|RedirectResponse
    {
        $company = $request->user('client')->company;
        if ($request->user('client')->can('company.edit')) {
            return redirect()->to(route('portal.company.edit').'#team'); // round 25: shown at the bottom of the Company Profile
        }

        return view('portal.team.index', [
            'company' => $company,
            'members' => $company->users()->with('roles')->orderByDesc('is_active')->orderBy('name')->get(),
        ]);
    }
}
