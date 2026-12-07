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
            'role' => UserRole::Student->value,
            'school_name' => 'Riverside High School',
            'grade_level' => fake()->randomElement(['9', '10', '11', '12']),
            'section' => strtoupper(fake()->randomElement(['A', 'B', 'C'])),
            'subject' => null,
            'guardian_email' => fake()->safeEmail(),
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
     * A student account, which is the only role that can chat.
     */
    public function students(): static
    {
        return $this->state(fn (array $attributes) => [
            'role' => UserRole::Student->value,
            'subject' => null,
        ]);
    }

    /**
     * A teacher account, which is the only role that can review chats.
     */
    public function teachers(): static
    {
        return $this->state(fn (array $attributes) => [
            'role' => UserRole::Teacher->value,
            'grade_level' => null,
            'section' => null,
            'subject' => fake()->randomElement(['English', 'Biology', 'Pastoral Care', 'History']),
        ]);
    }

    /**
     * An admin account, seeded only — never self-registered.
     */
    public function admins(): static
    {
        return $this->state(fn (array $attributes) => [
            'role' => UserRole::Admin->value,
            'grade_level' => null,
            'section' => null,
            'subject' => null,
            'guardian_email' => null,
        ]);
    }
}
