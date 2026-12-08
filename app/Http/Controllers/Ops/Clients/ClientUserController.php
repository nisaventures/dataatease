<?php

namespace App\Http\Controllers\Ops\Clients;

use App\Http\Controllers\Controller;
use App\Models\ClientUser;
use App\Models\Company;
use App\Services\AccountInvitations;
use App\Support\Audit;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password as PasswordRule;

/** Client users managed by Data At Ease staff from the Client Settings workspace. */
class ClientUserController extends Controller
{
    public function store(Request $request, Company $company): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', Rule::unique('client_users', 'email')],
            'phone' => ['nullable', 'string', 'max:40'],
            'role' => ['required', Rule::in(array_keys(config('roles.client.roles')))],
            'password_setup' => ['nullable', Rule::in(['invite', 'manual'])],
            'initial_password' => ['nullable', 'string', PasswordRule::defaults()],
        ]);
        $manual = ($data['password_setup'] ?? 'invite') === 'manual';

        if (! $company->hasRoomForUser()) {
            return back()->withErrors(['email' => "{$company->name} already has {$company->max_users} active users, the limit set in Settings."])->withInput();
        }

        $password = $manual ? (($data['initial_password'] ?? '') !== '' ? $data['initial_password'] : self::generatePassword()) : null;
        $user = $company->users()->create([
            'name' => $data['name'],
            'email' => mb_strtolower($data['email']),
            'phone' => $data['phone'] ?? null,
            'password' => $password ?? Str::password(40), // with an invitation: unusable until the user sets their own
            'is_active' => true,
        ]);
        $user->assignRole($data['role']);

        if ($manual) {
            // The password is shown once to the staff member; it never reaches the audit history or an email.
            $user->forceFill(['password_changed_at' => now()])->save();
            Audit::event('user_created_with_password', $user, ['role' => $data['role']]);

            return to_route('ops.clients.show', [$company, 'tab' => 'users'])
                ->with('status', "{$user->name} was added. No email was sent.")
                ->with('new_password', ['user' => $user->name, 'email' => $user->email, 'password' => $password]);
        }

        Audit::event('user_invited', $user, ['role' => $data['role']]);
        $result = app(AccountInvitations::class)->invite($user, $request->user('staff'));

        return to_route('ops.clients.show', [$company, 'tab' => 'users'])
            ->with($result['sent'] ? 'status' : 'warning', $result['sent'] ? $result['message'] : "{$user->name} was added. ".$result['message']);
    }

    public function update(Request $request, Company $company, ClientUser $user): RedirectResponse
    {
        $data = $request->validate([
            'role' => ['required', Rule::in(array_keys(config('roles.client.roles')))],
            'is_active' => ['required', 'boolean'],
        ]);

        if ($data['is_active'] && ! $user->is_active && ! $company->hasRoomForUser()) {
            return back()->with('status', "Cannot reactivate: {$company->name} is at its limit of {$company->max_users} users.");
        }

        $user->update(['is_active' => $data['is_active']]);

        if (! $user->hasRole($data['role'])) {
            $old = $user->getRoleNames()->all();
            $user->syncRoles([$data['role']]);
            Audit::event('role_changed', $user, ['from' => $old, 'to' => [$data['role']]]);
        }

        return to_route('ops.clients.show', [$company, 'tab' => 'users'])->with('status', "{$user->name} updated.");
    }

    public function sendReset(Request $request, Company $company, ClientUser $user): RedirectResponse
    {
        $result = app(AccountInvitations::class)->resend($user, $request->user('staff'));

        return to_route('ops.clients.show', [$company, 'tab' => 'users'])->with($result['sent'] ? 'status' : 'warning', $result['message']);
    }

    /**
     * Super Admin sets a new password for a client user (typed, or generated
     * when left empty) and sees it once to pass on. Stored passwords are
     * one-way hashes, so an existing password can never be shown; setting a
     * new one is the way to get into an account. Recorded with a reason; the
     * password itself never reaches the audit history.
     */
    public function setPassword(Request $request, Company $company, ClientUser $user): RedirectResponse
    {
        $data = $request->validateWithBag('password'.$user->id, [
            'new_password' => ['nullable', 'string', PasswordRule::defaults()],
            'reason' => ['required', 'string', 'min:5', 'max:500'],
        ], ['reason.required' => 'Give a reason (at least 5 characters).']);
        $password = ($data['new_password'] ?? '') !== '' ? $data['new_password'] : self::generatePassword();

        Audit::withReason($data['reason'], function () use ($user, $password) {
            $user->forceFill(['password' => Hash::make($password), 'password_changed_at' => now(), 'remember_token' => Str::random(60)])->save();
            Audit::event('password_set_by_staff', $user);
        });

        return to_route('ops.clients.show', [$company, 'tab' => 'users'])
            ->with('status', "New password set for {$user->name}.")
            ->with('new_password', ['user' => $user->name, 'email' => $user->email, 'password' => $password]);
    }

    /** A strong password that meets the password rules: 16 characters with upper, lower, digits and symbols. */
    public static function generatePassword(): string
    {
        $sets = ['ABCDEFGHJKLMNPQRSTUVWXYZ', 'abcdefghijkmnpqrstuvwxyz', '23456789', '!@#$%*?-+'];
        $chars = array_map(fn ($set) => $set[random_int(0, strlen($set) - 1)], $sets);
        $all = implode('', $sets);
        while (count($chars) < 16) {
            $chars[] = $all[random_int(0, strlen($all) - 1)];
        }
        for ($i = count($chars) - 1; $i > 0; $i--) {
            $j = random_int(0, $i);
            [$chars[$i], $chars[$j]] = [$chars[$j], $chars[$i]];
        }

        return implode('', $chars);
    }

    public function resetTwoFactor(Request $request, Company $company, ClientUser $user): RedirectResponse
    {
        $reason = $request->validate(['reason' => ['required', 'string', 'min:5', 'max:500']])['reason'];

        Audit::withReason($reason, function () use ($user) {
            $user->forceFill([
                'two_factor_secret' => null,
                'two_factor_recovery_codes' => null,
                'two_factor_confirmed_at' => null,
            ])->save();
            Audit::event('two_factor_reset', $user);
        });

        return to_route('ops.clients.show', [$company, 'tab' => 'users'])->with('status', "Two-step login reset for {$user->name}. They will set it up again the next time they sign in.");
    }
}
