<?php

namespace App\Models\Concerns;

/**
 * Shared two-factor (TOTP) state for staff and client accounts.
 *
 * The secret and recovery codes are stored encrypted (see the model casts).
 */
trait HasTwoFactorAuthentication
{
    /** Whether sign-in asks for a one-time code: when required, or when the person turned it on. */
    public function asksForTwoFactor(): bool
    {
        return $this->hasEnabledTwoFactor() || $this->requiresTwoFactor();
    }

    public function hasEnabledTwoFactor(): bool
    {
        return ! is_null($this->two_factor_secret) && ! is_null($this->two_factor_confirmed_at);
    }

    /** @return list<string> */
    public function recoveryCodes(): array
    {
        return $this->two_factor_recovery_codes
            ? (array) json_decode($this->two_factor_recovery_codes, true)
            : [];
    }

    /** Use (and burn) a recovery code. Returns true when the code was valid. */
    public function consumeRecoveryCode(string $code): bool
    {
        $code = strtoupper(trim($code));
        $codes = $this->recoveryCodes();

        if (! in_array($code, $codes, true)) {
            return false;
        }

        $this->forceFill([
            'two_factor_recovery_codes' => json_encode(array_values(array_diff($codes, [$code]))),
        ])->save();

        return true;
    }

    public function disableTwoFactor(): void
    {
        $this->forceFill([
            'two_factor_secret' => null,
            'two_factor_recovery_codes' => null,
            'two_factor_confirmed_at' => null,
        ])->save();
    }
}
