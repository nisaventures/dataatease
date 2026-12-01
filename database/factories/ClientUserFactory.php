<?php

namespace Database\Factories;

use App\Models\ClientUser;
use App\Models\Company;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Hash;

/** @extends Factory<ClientUser> */
class ClientUserFactory extends Factory
{
    protected static ?string $password;

    public function definition(): array
    {
        return [
            'company_id' => Company::factory(),
            'name' => fake()->name(),
            'email' => fake()->unique()->safeEmail(),
            'password' => static::$password ??= Hash::make('Password-123!'),
            'is_active' => true,
        ];
    }

    /** Client user who has already set up two-step login with the given secret. */
    public function withTwoFactor(string $secret, array $recoveryCodes = ['AAAAA-BBBBB']): static
    {
        return $this->state([
            'two_factor_secret' => $secret,
            'two_factor_recovery_codes' => json_encode($recoveryCodes),
            'two_factor_confirmed_at' => now(),
        ]);
    }

    public function inactive(): static
    {
        return $this->state(['is_active' => false]);
    }
}
