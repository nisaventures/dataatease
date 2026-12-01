<?php

namespace App\Http\Controllers\Portal;

use App\Http\Controllers\Controller;
use App\Models\Order;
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
            'counts' => Order::forCompany($user->company)->selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status'),
            'recent' => Order::forCompany($user->company)->with('applicant')->latest('id')->limit(6)->get(),
        ]);
    }
}
