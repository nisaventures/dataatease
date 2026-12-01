<?php

namespace App\Http\Controllers\Ops;

use App\Http\Controllers\Controller;
use App\Models\Company;
use App\Models\Order;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Global search across cases and clients (OP-08). Invoices arrive with billing (Part 8). */
class SearchController extends Controller
{
    public function index(Request $request): View
    {
        $q = trim((string) $request->query('q'));
        $orders = collect();
        $clients = collect();

        if (mb_strlen($q) >= 2) {
            $orders = Order::with(['applicant', 'company'])
                ->where(fn ($w) => $w->where('reference', 'like', "%{$q}%")->orWhere('client_reference', 'like', "%{$q}%")
                    ->orWhereHas('applicant', fn ($a) => $a->where('first_name', 'like', "%{$q}%")->orWhere('last_name', 'like', "%{$q}%")
                        ->orWhere('email', 'like', "%{$q}%")
                        ->when(str_contains($q, ' '), fn ($x) => $x->orWhere(fn ($n) => $n->where('first_name', 'like', strtok($q, ' ').'%')->where('last_name', 'like', trim(strstr($q, ' ')).'%')))
                        ->when(preg_match('/^\d{4}$/', $q), fn ($x) => $x->orWhere('national_id_last4', $q))))
                ->latest('id')->limit(50)->get();
            if ($request->user('staff')->can('clients.view')) {
                $clients = Company::where('name', 'like', "%{$q}%")->orWhere('email', 'like', "%{$q}%")->orderBy('name')->limit(20)->get();
            }
        }

        return view('ops.search', compact('q', 'orders', 'clients'));
    }
}
