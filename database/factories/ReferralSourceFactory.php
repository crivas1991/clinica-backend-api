<?php

namespace Database\Factories;

use App\Models\ReferralSource;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ReferralSource>
 */
class ReferralSourceFactory extends Factory
{
    public function definition(): array
    {
        return [
            'name' => 'Medio '.fake()->unique()->numberBetween(1, 99999),
            'sort_order' => fake()->numberBetween(1, 50),
            'is_default' => false,
            'requires_detail' => false,
            'is_active' => true,
        ];
    }

    public function inactive(): static
    {
        return $this->state(['is_active' => false]);
    }
}
