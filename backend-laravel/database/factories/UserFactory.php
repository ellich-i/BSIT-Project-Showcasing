<?php

namespace Database\Factories;

use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Hash;

/** @extends Factory<User> */
class UserFactory extends Factory
{
    protected static ?string $password;

    public function definition(): array
    {
        return [
            'full_name' => fake()->name(),
            'email' => fake()->unique()->safeEmail(),
            'password' => static::$password ??= Hash::make('password123'),
            'student_id' => strtoupper(fake()->unique()->bothify('??-####')),
            'year_level' => 3,
            'section' => 'BSIT 3-1',
        ];
    }

    // role and status are not mass assignable, so a state sets them after create.
    public function role(string $role): static
    {
        return $this->afterMaking(fn (User $user) => $user->role = $role);
    }

    public function suspended(): static
    {
        return $this->afterMaking(fn (User $user) => $user->status = 'suspended');
    }
}
