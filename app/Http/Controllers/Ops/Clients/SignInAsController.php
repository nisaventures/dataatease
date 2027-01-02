<?php

namespace App\Http\Controllers\Ops\Clients;

use App\Http\Controllers\Controller;
use App\Models\ClientUser;
use App\Models\Company;
use App\Support\Audit;
use App\Support\Impersonation;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Super Admin signs in to the Client Portal as one of the client's users, to
 * do work the client asked Data At Ease to handle. No password is needed or
 * revealed. A reason is required and the start and end are recorded; every
 * change made meanwhile is recorded as made by the staff member.
 */
class SignInAsController extends Controller
{
    public function store(Request $request, Company $company, ClientUser $user): RedirectResponse
    {
        abort_unless($user->company_id === $company->id, 404);
        $data = $request->validateWithBag('signInAs'.$user->id, [
            'reason' => ['required', 'string', 'min:5', 'max:500'],
        ], ['reason.required' => 'Give a reason (at least 5 characters).']);

        if (! $user->is_active || ! $company->isActive()) {
            return back()->with('warning', "{$user->name} cannot be used: the user or the client account is inactive.");
        }

        if (Impersonation::active()) {
            Impersonation::end($request, 'replaced');
        }

        Audit::withReason($data['reason'], fn () => Audit::event('impersonation_started', $user, ['minutes' => Impersonation::MINUTES]));
        Impersonation::start($request, $request->user('staff'), $user, $data['reason'], $request->input('return'));

        return redirect()->route('portal.dashboard')
            ->with('status', "You are signed in as {$user->name}. Everything you do is recorded under your name.");
    }

    /** From the client header ("Sign in as client"): the user is chosen in the form. */
    public function storeForCompany(Request $request, Company $company): RedirectResponse
    {
        $data = $request->validateWithBag('signInAs', [
            'user_id' => ['required', 'integer'],
            'reason' => ['required', 'string', 'min:5', 'max:500'],
        ], ['reason.required' => 'Give a reason (at least 5 characters).', 'user_id.required' => 'Choose a user.']);
        $user = $company->users()->whereKey($data['user_id'])->firstOrFail();

        return $this->store($request->merge(['reason' => $data['reason']]), $company, $user);
    }

    public function end(Request $request): RedirectResponse
    {
        $current = Impersonation::end($request, 'returned');

        // Back to the page the sign-in was started from (round 27), else the client's Users tab.
        $back = Impersonation::safeReturn($current['return_to'] ?? null) ?? route('ops.clients.show', [$current['company_id'] ?? 0, 'tab' => 'users']);

        return $current && auth('staff')->check()
            ? redirect()->to($back)->with('status', "You are no longer signed in as {$current['user_name']}.")
            : redirect()->route(auth('staff')->check() ? 'ops.dashboard' : 'ops.login');
    }
}
