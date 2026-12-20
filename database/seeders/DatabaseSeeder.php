<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    /**
     * Catalogs and the initial administrator. Safe to run in every environment and more than once.
     */
    public function run(): void
    {
        $this->call([
            RoleSeeder::class,
            AdminSeeder::class,
            DepartmentSeeder::class,
            DistrictSeeder::class,
            SpecialtySeeder::class,
            VisitReasonSeeder::class,
            ServiceSeeder::class,
            DocumentTypeSeeder::class,
            InsurerSeeder::class,
            ReferralSourceSeeder::class,
            BranchSeeder::class, // development only
            RoomSeeder::class, // development only
        ]);
    }
}
