<?php

namespace Database\Factories;

use App\Models\Company;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

class UserFactory extends Factory
{
    protected static ?string $password;

    public function definition(): array
    {
        return ['company_id' => Company::query()->value('id'), 'name' => fake()->name(), 'email' => fake()->unique()->safeEmail(), 'email_verified_at' => now(), 'password' => static::$password ??= Hash::make('password'), 'remember_token' => Str::random(10), 'role' => 'customer_service', 'department' => 'customer_service', 'status' => 'active'];
    }

    public function admin(): static
    {
        return $this->state(fn () => ['role' => 'admin', 'department' => 'management']);
    }
}
