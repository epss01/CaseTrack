<?php

namespace Database\Factories;

use App\Models\Role;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<User>
 */
class UserFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'username' => fake()->unique()->userName(),
            'password' => Str::password(20),
            'first_name' => fake()->firstName(),
            'last_name' => fake()->lastName(),
            'office_region' => 'CHR Region VIII',
            'performance_rating' => 1.0,
            'role_id' => fn () => Role::default()->id,
            'remember_token' => Str::random(10),
            'registration_status' => User::REGISTRATION_APPROVED,
            'is_active' => true,
        ];
    }

    public function investigator(): static
    {
        return $this->withRole(Role::INVESTIGATOR);
    }

    public function supervisor(): static
    {
        return $this->withRole(Role::SUPERVISOR);
    }

    public function admin(): static
    {
        return $this->withRole(Role::ADMIN);
    }

    public function withRole(string $roleName): static
    {
        return $this->state(fn (array $attributes) => [
            'role_id' => Role::firstOrCreate(['role_name' => $roleName])->id,
        ]);
    }
}
