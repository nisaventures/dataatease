<?php

namespace App\Http\Controllers\Ops\Clients;

use App\Http\Controllers\Controller;
use App\Models\ClientUser;
use App\Models\Company;
use App\Models\Order;
use App\Support\Audit;
use Illuminate\Support\Facades\View as ViewFactory;
use Illuminate\View\View;

/**
 * "View as client": renders the Client Portal for a company without
 * signing in as any client user. Nothing can be submitted from it.
 */
class ClientPreviewController extends Controller
{
    public function show(Company $company): View
    {
        $user = $company->users()->where('is_active', true)->role('Client Administrator', 'client')->first()
            ?? new ClientUser(['name' => 'Preview user', 'email' => 'preview@'.parse_url(config('app.url'), PHP_URL_HOST)]);
        $user->setRelation('company', $company);

        Audit::event('client_portal_previewed', $company);
        ViewFactory::share('portalPreview', ['company' => $company, 'user' => $user]);

        return view('portal.dashboard', [
            'user' => $user,
            'company' => $company,
            'teamSize' => $company->users()->where('is_active', true)->count(),
            'counts' => Order::forCompany($company)->selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status'),
            'recent' => Order::forCompany($company)->with('applicant')->latest('id')->limit(6)->get(),
        ]);
    }
}
