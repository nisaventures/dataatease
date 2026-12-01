<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\ClientUser;
use App\Models\StaffUser;
use App\Services\TwoFactorService;
use App\Support\Audit;
use App\Support\AuthArea;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Two-step login: the code challenge for enrolled users, and first-time
 * enrolment (mandatory for staff, optional or client-enforced for clients).
 */
class TwoFactorController extends Controller
{
    private const SETUP_SECRET_KEY = 'auth.two_factor_setup_secret';

    public function __construct(protected TwoFactorService $twoFactor) {}

    public function challenge(Request $request): View|RedirectResponse
    {
        [$area, $user] = $this->pending($request);

        if (! $user || ! $user->hasEnabledTwoFactor()) {
            return redirect($area->route('login'));
        }

        return view('auth.two-factor-challenge', ['area' => $area]);
    }

    public function verify(Request $request): RedirectResponse
    {
        [$area, $user] = $this->pending($request);

        if (! $user || ! $user->hasEnabledTwoFactor()) {
            return redirect($area->route('login'));
        }

        $request->validate([
            'code' => ['nullable', 'string', 'max:20'],
            'recovery_code' => ['nullable', 'string', 'max:40'],
        ]);

        $valid = $request->filled('recovery_code')
            ? $user->consumeRecoveryCode($request->string('recovery_code'))
            : $this->twoFactor->verify($user->two_factor_secret, (string) $request->input('code'));

        if (! $valid) {
            Audit::event('two_factor_failed', $user, ['guard' => $area->guard], actor: $user);

            throw ValidationException::withMessages(['code' => 'That code is not valid. Please try again.']);
        }

        if ($request->filled('recovery_code')) {
            Audit::event('recovery_code_used', $user, ['remaining' => count($user->recoveryCodes())], actor: $user);
        }

        return $this->completeLogin($request, $area, $user);
    }

    public function setup(Request $request): View|RedirectResponse
    {
        [$area, $user] = $this->pending($request);

        if (! $user) {
            return redirect($area->route('login'));
        }

        if ($user->hasEnabledTwoFactor()) {
            return redirect($area->route('two-factor.challenge'));
        }

        $secret = $request->session()->get(self::SETUP_SECRET_KEY) ?? $this->twoFactor->generateSecret();
        $request->session()->put(self::SETUP_SECRET_KEY, $secret);

        return view('auth.two-factor-setup', [
            'area' => $area,
            'qrSvg' => $this->twoFactor->qrCodeSvg($user, $secret),
            'secret' => trim(chunk_split($secret, 4, ' ')),
            'mandatory' => $user->requiresTwoFactor(),
        ]);
    }

    public function confirm(Request $request): RedirectResponse
    {
        [$area, $user] = $this->pending($request);
        $secret = $request->session()->get(self::SETUP_SECRET_KEY);

        if (! $user || ! $secret) {
            return redirect($area->route('login'));
        }

        $request->validate(['code' => ['required', 'string', 'max:20']]);

        if (! $this->twoFactor->verify($secret, $request->string('code'))) {
            throw ValidationException::withMessages(['code' => 'That code is not valid. Check the time on your phone and try again.']);
        }

        $codes = $this->twoFactor->generateRecoveryCodes();

        $user->forceFill([
            'two_factor_secret' => $secret,
            'two_factor_recovery_codes' => json_encode($codes),
            'two_factor_confirmed_at' => now(),
        ])->save();

        Audit::event('two_factor_enabled', $user, ['guard' => $area->guard], actor: $user);

        $request->session()->forget(self::SETUP_SECRET_KEY);
        $request->session()->flash('recovery_codes', $codes);

        return $this->completeLogin($request, $area, $user, $area->route('two-factor.recovery-codes'));
    }

    public function recoveryCodes(Request $request): View|RedirectResponse
    {
        $area = AuthArea::make($request->route('area'));
        $codes = $request->session()->get('recovery_codes');

        if (! $codes) {
            return redirect($area->home());
        }

        return view('auth.two-factor-recovery-codes', ['area' => $area, 'codes' => $codes]);
    }

    /** @return array{0: AuthArea, 1: (Authenticatable&StaffUser)|(Authenticatable&ClientUser)|null} */
    protected function pending(Request $request): array
    {
        $area = AuthArea::make($request->route('area'));
        $pending = $request->session()->get(LoginController::PENDING_KEY);

        if (! $pending || $pending['area'] !== $area->key || $pending['expires'] < now()->getTimestamp()) {
            $request->session()->forget(LoginController::PENDING_KEY);

            return [$area, null];
        }

        $user = $area->auth()->getProvider()->retrieveById($pending['id']);

        return [$area, $area->accountIsUsable($user) ? $user : null];
    }

    protected function completeLogin(Request $request, AuthArea $area, Authenticatable $user, ?string $to = null): RedirectResponse
    {
        $remember = (bool) ($request->session()->get(LoginController::PENDING_KEY)['remember'] ?? false);
        $request->session()->forget(LoginController::PENDING_KEY);

        $area->auth()->login($user, $remember);
        $request->session()->regenerate();

        return $to ? redirect($to) : redirect()->intended($area->home());
    }
}
