<?php

namespace Database\Factories;

use App\Enums\DoctorType;
use App\Models\Doctor;
use App\Models\Specialty;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Doctor>
 */
class DoctorFactory extends Factory
{
    public function definition(): array
    {
        return [
            'first_name' => fake()->firstName(),
            'last_name' => fake()->lastName(),
            'type' => DoctorType::Internal,
            'specialty_id' => Specialty::factory(),
            'license_number' => fake()->unique()->numerify('JVPM-#####'),
            'phone' => fake()->numerify('7###-####'),
            'email' => fake()->unique()->safeEmail(),
            'is_active' => true,
        ];
    }

    public function external(): static
    {
        return $this->state([
            'type' => DoctorType::External,
            'specialty_id' => null,
            'license_number' => null,
            'email' => null,
        ]);
    }

    public function inactive(): static
    {
        return $this->state(['is_active' => false]);
    }
}
