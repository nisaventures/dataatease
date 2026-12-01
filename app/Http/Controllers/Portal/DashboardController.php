<?php

namespace App\Http\Controllers\Portal;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function index(Request $request): View
    {
        $user = $request->user('client')->load('company');

        return view('portal.dashboard', [
            'user' => $user,
            'company' => $user->company,
            'teamSize' => $user->company->users()->where('is_active', true)->count(),
        ]);
    }
}
