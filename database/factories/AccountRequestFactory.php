<?php

namespace Database\Factories;

use App\Enums\AccountRequestStatus;
use App\Enums\UserRole;
use App\Models\AccountRequest;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<AccountRequest>
 */
class AccountRequestFactory extends Factory
{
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
            'requested_role' => UserRole::Gudang,
            'phone' => fake()->numerify('08##########'),
            'notes' => fake()->sentence(),
            'status' => AccountRequestStatus::Diajukan,
        ];
    }
}
