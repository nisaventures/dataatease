<?php

namespace App\Http\Controllers\Ops;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\ClientUser;
use App\Models\Company;
use App\Models\StaffUser;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function index(): View
    {
        return view('ops.dashboard', [
            'stats' => [
                'clients' => Company::where('status', 'active')->count(),
                'clientUsers' => ClientUser::where('is_active', true)->count(),
                'staff' => StaffUser::where('is_active', true)->count(),
                'eventsToday' => AuditLog::where('created_at', '>=', today())->count(),
            ],
            'activity' => AuditLog::latest('id')->limit(8)->get(),
        ]);
    }
}
