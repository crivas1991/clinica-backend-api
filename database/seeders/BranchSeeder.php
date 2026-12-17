<?php

namespace Database\Seeders;

use App\Models\Branch;
use App\Models\District;
use Illuminate\Database\Seeder;

/**
 * Example branch for development only. Real branches are created by an admin from the
 * catalogs screen (phase 1). Idempotent.
 */
class BranchSeeder extends Seeder
{
    public function run(): void
    {
        if (app()->isProduction()) {
            return;
        }

        $districtId = District::query()
            ->where('name', 'San Salvador')
            ->whereHas('department', fn ($query) => $query->where('code', '06'))
            ->value('id');

        if (! $districtId) {
            $this->command?->warn('District "San Salvador" not found: run DistrictSeeder first.');

            return;
        }

        Branch::query()->updateOrCreate(
            ['code' => 'CEN'],
            [
                'name' => 'Sucursal Central (ejemplo)',
                'address' => 'Dirección de ejemplo',
                'district_id' => $districtId,
                'is_active' => true,
            ],
        );
    }
}
