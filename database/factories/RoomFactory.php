<?php

namespace Database\Factories;

use App\Enums\RoomIcon;
use App\Models\Branch;
use App\Models\Room;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Room>
 */
class RoomFactory extends Factory
{
    public function definition(): array
    {
        return [
            'branch_id' => Branch::factory(),
            'name' => 'Sala '.fake()->unique()->numberBetween(1, 9999),
            'specialty_id' => null,
            'icon' => RoomIcon::Stethoscope,
            'sort_order' => fake()->numberBetween(1, 50),
            'is_active' => true,
        ];
    }

    public function inactive(): static
    {
        return $this->state(['is_active' => false]);
    }
}
