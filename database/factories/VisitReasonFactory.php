<?php

namespace Database\Factories;

use App\Models\VisitReason;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<VisitReason>
 */
class VisitReasonFactory extends Factory
{
    public function definition(): array
    {
        return [
            'name' => 'RAZON '.fake()->unique()->numberBetween(1, 99999),
            'sort_order' => fake()->numberBetween(1, 50),
            'is_active' => true,
        ];
    }

    public function inactive(): static
    {
        return $this->state(['is_active' => false]);
    }
}
