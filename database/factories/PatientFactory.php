<?php

namespace Database\Factories;

use App\Enums\Sex;
use App\Models\Branch;
use App\Models\Patient;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Patient>
 */
class PatientFactory extends Factory
{
    /**
     * Adult patient without document (tests add one when they need it).
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $user = User::factory();

        return [
            'first_name' => fake()->firstName(),
            'last_name' => fake()->lastName(),
            'birth_date' => fake()->dateTimeBetween('-70 years', '-20 years')->format('Y-m-d'),
            'sex' => fake()->randomElement(Sex::cases()),
            'mobile_phone' => fake()->numerify('7###-####'),
            'registered_branch_id' => Branch::factory(),
            'created_by' => $user,
            'updated_by' => $user,
        ];
    }

    public function minor(): static
    {
        return $this->state(fn () => ['birth_date' => now()->subYears(8)->format('Y-m-d')]);
    }
}
