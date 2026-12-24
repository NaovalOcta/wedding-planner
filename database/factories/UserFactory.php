<?php

namespace Database\Factories;

use App\Enums\AccountStatus;
use App\Models\User;
use App\Models\UserAuthenticationIdentity;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * @extends Factory<User>
 */
class UserFactory extends Factory
{
    /**
     * The current password being used by the factory.
     */
    protected static ?string $password;

    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => fake()->name(),
            'email' => fake()->unique()->safeEmail(),
            'phone_number' => fake()->phoneNumber(),
            'email_verified_at' => now(),
            'password' => static::$password ??= Hash::make('password'),
            'account_status' => AccountStatus::Active,
            'deactivated_at' => null,
            'remember_token' => Str::random(10),
        ];
    }

    /**
     * Indicate that the model's email address should be unverified.
     */
    public function unverified(): static
    {
        return $this->state(fn (array $attributes) => [
            'email_verified_at' => null,
        ]);
    }

    /**
     * Indicate that the user can authenticate only through Google.
     */
    public function googleOnly(): static
    {
        return $this
            ->state(fn (array $attributes): array => [
                'password' => null,
                'phone_number' => null,
            ])
            ->afterCreating(function (User $user): void {
                UserAuthenticationIdentity::factory()->create(['user_id' => $user->id]);
            });
    }

    /**
     * Indicate that the user can authenticate through a password and Google.
     */
    public function withGoogleIdentity(): static
    {
        return $this->afterCreating(function (User $user): void {
            UserAuthenticationIdentity::factory()->create(['user_id' => $user->id]);
        });
    }

    /**
     * Indicate that the account is deactivated at the given time.
     */
    public function deactivatedAt(?\DateTimeInterface $deactivatedAt = null): static
    {
        return $this->state(fn (array $attributes): array => [
            'account_status' => AccountStatus::Deactivated,
            'deactivated_at' => $deactivatedAt ?? now(),
        ]);
    }

    /**
     * Indicate that the model has two-factor authentication configured.
     */
    public function withTwoFactor(): static
    {
        return $this->state(fn (array $attributes): array => [
            'two_factor_secret' => encrypt('two-factor-secret'),
            'two_factor_recovery_codes' => encrypt(json_encode(['recovery-code'])),
            'two_factor_confirmed_at' => now(),
        ]);
    }
}
