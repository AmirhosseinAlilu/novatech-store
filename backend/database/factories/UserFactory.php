<?php

namespace Database\Factories;

use App\Enums\UserRole;
use App\Models\User;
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
            'email_verified_at' => now(),
            'password' => static::$password ??= Hash::make('password'),
            'remember_token' => Str::random(10),
            'role' => UserRole::Customer,
            'is_active' => true,
            'verified_phone' => null,
            'phone_verified_at' => null,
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
     * An administrator. Registration can never produce one — this is the only
     * way a test gets an admin, mirroring how production does it: by hand.
     */
    public function admin(): static
    {
        return $this->state(fn (array $attributes) => [
            'role' => UserRole::Admin,
        ]);
    }

    /**
     * A support agent.
     */
    public function support(): static
    {
        return $this->state(fn (array $attributes) => [
            'role' => UserRole::Support,
        ]);
    }

    /**
     * An account with verified phone number.
     */
    public function withPhone(?string $phone = null): static
    {
        return $this->state(fn (array $attributes) => [
            'verified_phone' => $phone ?? '+1555' . str_pad((string) fake()->numberBetween(1000000, 9999999), 7, '0', STR_PAD_LEFT),
            'phone_verified_at' => now(),
        ]);
    }

    /**
     * An OTP-registered user without email or password.
     */
    public function otpOnly(?string $phone = null): static
    {
        return $this->state(fn (array $attributes) => [
            'name' => null,
            'email' => null,
            'email_verified_at' => null,
            'password' => null,
            'verified_phone' => $phone ?? '+1555' . str_pad((string) fake()->numberBetween(1000000, 9999999), 7, '0', STR_PAD_LEFT),
            'phone_verified_at' => now(),
            'role' => UserRole::Customer,
            'is_active' => true,
        ]);
    }
}
