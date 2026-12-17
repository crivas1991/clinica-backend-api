<?php

namespace Database\Factories;

use App\Models\Branch;
use App\Models\Department;
use App\Models\District;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Branch>
 */
class BranchFactory extends Factory
{
    public function definition(): array
    {
        return [
            'code' => strtoupper(fake()->unique()->lexify('???')),
            'name' => 'Sucursal '.fake()->unique()->city(),
            'address' => fake()->streetAddress(),
            'district_id' => fn () => District::query()->value('id') ?? $this->makeDistrict(),
            'phone' => fake()->numerify('2###-####'),
            'is_active' => true,
        ];
    }

    public function inactive(): static
    {
        return $this->state(['is_active' => false]);
    }

    /** Tests run on an empty database: create the minimum location data when needed. */
    private function makeDistrict(): int
    {
        $department = Department::query()->firstOrCreate(['code' => '06'], ['name' => 'San Salvador']);

        return District::query()->firstOrCreate(
            ['department_id' => $department->id, 'name' => 'San Salvador'],
            ['municipality' => 'San Salvador Centro'],
        )->id;
    }
}
