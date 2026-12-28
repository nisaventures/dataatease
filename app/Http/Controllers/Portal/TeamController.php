<?php

namespace App\Http\Controllers\Portal;

use App\Http\Controllers\Controller;
use App\Models\ClientUser;
use App\Services\AccountInvitations;
use App\Support\Audit;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Client Administrators manage their own company's users, within the user
 * limit set by Data At Ease. Every query is scoped to the signed-in company.
 */
class TeamController extends Controller
{
    private function member(Request $request, int $id): ClientUser
    {
        return $request->user('client')->company->users()->findOrFail($id);
    }

    private function roles(): array
    {
        return array_keys(config('roles.client.roles'));
    }

    public function index(Request $request): View
    {
        $company = $request->user('client')->company;

        return view('portal.team.index', [
            'company' => $company,
            'members' => $company->users()->with('roles')->orderByDesc('is_active')->orderBy('name')->get(),
            'roles' => $this->roles(),
        ]);
    }

    public function store(Request $request, AccountInvitations $invitations): RedirectResponse
    {
        $company = $request->user('client')->company;
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', Rule::unique('client_users', 'email')],
            'phone' => ['nullable', 'string', 'max:40'],
            'role' => ['required', Rule::in($this->roles())],
        ], ['email.unique' => 'This email address already has a Data At Ease account.']);

        if (! $company->hasRoomForUser()) {
            return back()->withInput()->withErrors(['email' => "Your company can have up to {$company->max_users} active users. Deactivate a user or ask Data At Ease to raise the limit."]);
        }

        $user = $company->users()->create([
            'name' => $data['name'], 'email' => mb_strtolower($data['email']), 'phone' => $data['phone'] ?? null,
            'password' => Str::password(40), 'is_active' => true,
        ]);
        $user->assignRole($data['role']);
        Audit::event('user_invited', $user, ['role' => $data['role']]);
        $result = $invitations->invite($user);

        return to_route('portal.team.index')->with($result['sent'] ? 'status' : 'warning', $result['sent'] ? $result['message'] : "{$user->name} was added. ".$result['message']);
    }

    public function update(Request $request, int $member): RedirectResponse
    {
        $user = $this->member($request, $member);
        $me = $request->user('client');
        $company = $me->company;
        $data = $request->validate([
            'role' => ['required', Rule::in($this->roles())],
            'is_active' => ['required', 'boolean'],
        ]);

        if ($user->is($me) && (! $data['is_active'] || $data['role'] !== 'Client Administrator')) {
            return back()->with('warning', 'You cannot deactivate yourself or remove your own administrator role.');
        }
        if ($data['is_active'] && ! $user->is_active && ! $company->hasRoomForUser()) {
            return back()->with('warning', "Your company is at its limit of {$company->max_users} active users.");
        }

        $user->update(['is_active' => $data['is_active']]);
        if (! $user->hasRole($data['role'])) {
            $old = $user->getRoleNames()->all();
            $user->syncRoles([$data['role']]);
            Audit::event('role_changed', $user, ['from' => $old, 'to' => [$data['role']]]);
        }

        return to_route('portal.team.index')->with('status', "{$user->name} updated.");
    }

    /** Deactivate (cannot sign in) or reactivate a team member. */
    public function access(Request $request, int $member): RedirectResponse
    {
        $user = $this->member($request, $member);
        $company = $request->user('client')->company;
        abort_if($user->is($request->user('client')), 403, 'You cannot deactivate yourself.');
        $activate = ! $user->is_active;
        if ($activate && ! $company->hasRoomForUser()) {
            return back()->with('warning', "Your company is at its limit of {$company->max_users} active users.");
        }
        $user->update(['is_active' => $activate]);

        return to_route('portal.team.index')->with('status', $activate ? "{$user->name} can sign in again." : "{$user->name} is deactivated and can no longer sign in.");
    }

    /** Remove a team member. Their past orders stay, with their name. */
    public function destroy(Request $request, int $member): RedirectResponse
    {
        $user = $this->member($request, $member);
        abort_if($user->is($request->user('client')), 403, 'You cannot delete yourself.');
        $user->update(['is_active' => false]);
        $user->delete();

        return to_route('portal.team.index')->with('status', "{$user->name} was deleted. Orders they placed are kept.");
    }

    public function resend(Request $request, int $member, AccountInvitations $invitations): RedirectResponse
    {
        $result = $invitations->resend($this->member($request, $member));

        return to_route('portal.team.index')->with($result['sent'] ? 'status' : 'warning', $result['message']);
    }
}
